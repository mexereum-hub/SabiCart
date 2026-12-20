<?php

namespace App\Http\Controllers;

use App\Services\Billing;
use App\Services\Paystack;
use App\Services\Worker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class BillingController extends Controller
{
    public function show(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $s = DB::table('stores')->where('id', $u->store_id)->first() ?? abort(403);
        $sub = DB::table('subscriptions')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->where('subscriptions.store_id', $s->id)->select('subscriptions.*', 'plans.name as plan_name')->first();
        if ($sub && $sub->status === 'active' && $sub->paid_until && strtotime($sub->paid_until) > time() && ! $sub->cancel_at_period_end) {
            return redirect('/merchant');
        }

        $subActive = $sub && $sub->status === 'active' && $sub->paid_until && strtotime($sub->paid_until) > time();

        return view('subscription', ['store' => $s, 'subscription' => $sub, 'subActive' => $subActive, 'plans' => DB::table('plans')->where('active', 1)->where('currency', $s->currency)->get(), 'billingPending' => DB::table('billing_attempts')->where('store_id', $s->id)->where('status', 'pending')->orderByDesc('id')->first()]);
    }

    // Merchant agrees to the 3% per-order commission plan during onboarding
    // (or after a subscription ends). Activates a pending store immediately.
    public function commission(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $r->validate(['agree' => 'accepted'], ['agree.accepted' => 'Tick the box to agree to SabiCart taking 3% on every order.']);
        $s = DB::table('stores')->where('id', $u->store_id)->first() ?? abort(403);
        if ($s->status === 'suspended') {
            return back()->withErrors(['commission' => 'Your store is suspended — contact the platform administrator.']);
        }
        $activeSub = DB::table('subscriptions')->where('store_id', $s->id)->where('status', 'active')->where('paid_until', '>', now())->first();
        if ($activeSub) {
            return back()->withErrors(['commission' => 'Your subscription is active until '.date('j M Y', strtotime($activeSub->paid_until)).'. The 3% commission plan is available once it ends.']);
        }
        $already = Billing::onCommission($s);
        if (! $already) {
            DB::transaction(function () use ($s, $u) {
                $cur = DB::table('stores')->where('id', $s->id)->lockForUpdate()->first();
                if (! $cur || Billing::onCommission($cur)) {
                    return;
                }
                $update = ['billing_model' => 'commission', 'commission_agreed_at' => now(), 'updated_at' => now()];
                if ($cur->status === 'pending') {
                    $update['status'] = 'active';
                }
                DB::table('stores')->where('id', $s->id)->update($update);
                DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $s->id, 'action' => 'store.commission_agreed', 'target' => '3% per order', 'created_at' => now(), 'updated_at' => now()]);
            });
        }

        return redirect('/merchant')->with('message', $already ? 'You are already on the 3% per-order plan.' : 'You are live on the 3% per-order plan. SabiCart takes 3% of each paid order — nothing upfront.');
    }

    public function start(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $v = $r->validate(['plan_id' => 'required|integer']);
        $s = DB::table('stores')->where('id', $u->store_id)->first();
        abort_unless($s && $s->status !== 'suspended', 403);
        $plan = DB::table('plans')->where('id', $v['plan_id'])->where('active', 1)->where('currency', $s->currency)->first();
        abort_unless($plan && $plan->paystack_plan, 404);
        try {
            $key = Paystack::key(config('services.paystack.platform_key'));
        } catch (RuntimeException) {
            return back()->withErrors(['plan_id' => 'The platform Paystack test key is not configured.']);
        }
        $ref = 'sub'.Str::lower(Str::random(32));
        $created = DB::transaction(function () use ($s, $plan, $u, $ref) {
            DB::table('stores')->where('id', $s->id)->lockForUpdate()->first();
            if (DB::table('subscriptions')->where('store_id', $s->id)->whereIn('status', ['active', 'past_due'])->where('cancel_at_period_end', 0)->exists() || DB::table('billing_attempts')->where('store_id', $s->id)->where('status', 'pending')->exists()) {
                return false;
            }DB::table('billing_attempts')->insert(['store_id' => $s->id, 'plan_id' => $plan->id, 'reference' => $ref, 'email' => $u->email, 'amount' => $plan->amount, 'currency' => $plan->currency, 'created_at' => now(), 'updated_at' => now()]);

            return true;
        });
        if (! $created) {
            return back()->withErrors(['plan_id' => 'A subscription or earlier checkout exists. Ask the platform administrator to reconcile it before retrying.']);
        }
        try {
            $response = Paystack::request($key, 'POST', '/transaction/initialize', ['email' => $u->email, 'amount' => $plan->amount, 'currency' => $plan->currency, 'reference' => $ref, 'plan' => $plan->paystack_plan, 'callback_url' => route('subscription.callback')]);
            $url = Paystack::checkoutUrl($response, $ref);
            DB::table('billing_attempts')->where('reference', $ref)->update(['checkout_url' => $url, 'updated_at' => now()]);

            return redirect()->away($url);
        } catch (\Throwable $e) {
            $rejected = ! ($e instanceof ConnectionException);
            if ($rejected) {
                DB::table('billing_attempts')->where('reference', $ref)->where('status', 'pending')->whereNull('checkout_url')->update(['status' => 'failed', 'updated_at' => now()]);
            }$status = $e instanceof RequestException ? $e->response->status() : null;
            $detail = $e instanceof RequestException ? ($e->response->json('message') ?? '') : $e->getMessage();
            logger()->warning('subscription_checkout_initialization_failed', ['reference' => $ref, 'error' => get_class($e), 'status' => $status, 'detail' => mb_substr((string) $detail, 0, 300)]);

            return back()->withErrors(['plan_id' => $rejected ? ('Paystack rejected this checkout'.($detail ? ': '.$detail : '').'. Ask the platform administrator to verify the plan and test key before retrying.') : 'Checkout could not be confirmed. Ask the platform administrator to reconcile the pending reference before retrying.']);
        }
    }

    public function cancel(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $s = DB::table('stores')->where('id', $u->store_id)->first() ?? abort(403);
        $sub = DB::table('subscriptions')->where('store_id', $s->id)->first();
        abort_unless($sub && $sub->status === 'active' && $sub->paid_until && strtotime($sub->paid_until) > time(), 404);
        if ($sub->cancel_at_period_end) {
            return back()->with('message', 'Your subscription is already set to end on '.date('j M Y', strtotime($sub->paid_until)).'.');
        }$code = $sub->provider_subscription;
        if (! $code) {
            return back()->withErrors(['subscription' => 'No provider subscription is linked yet — ask the platform administrator to cancel it.']);
        }try {
            $key = Paystack::key(config('services.paystack.platform_key'));
            $remote = Paystack::request($key, 'GET', '/subscription/'.rawurlencode($code));
            $token = $remote['email_token'] ?? null;
            if (! $token) {
                throw new RuntimeException('Paystack did not return an email token for this subscription');
            }Paystack::request($key, 'POST', '/subscription/disable', ['code' => $code, 'token' => $token]);
        } catch (\Throwable $e) {
            logger()->warning('subscription_cancel_failed', ['store_id' => $s->id, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['subscription' => 'Could not reach Paystack to stop renewals — nothing was changed. Try again or contact the administrator.']);
        }
        DB::table('subscriptions')->where('id', $sub->id)->update(['cancel_at_period_end' => 1, 'updated_at' => now()]);
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $s->id, 'action' => 'subscription.cancel_requested', 'target' => (string) $sub->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('message', 'Subscription will end on '.date('j M Y', strtotime($sub->paid_until)).'. You keep full access until then and will not be charged again. To continue past that date, choose a plan before it ends.');
    }

    public function callback(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $ref = (string) $r->query('reference', $r->query('trxref', ''));
        if ($ref && DB::table('billing_attempts')->where('store_id', $u->store_id)->where('reference', $ref)->exists()) {
            try {
                (new Worker)->event((object) ['kind' => 'platform', 'payload' => json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]], JSON_THROW_ON_ERROR)]);
            } catch (\Throwable $e) {
                logger()->warning('subscription_callback_verification_failed', ['reference' => $ref, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }if (DB::table('subscriptions')->where('store_id', $u->store_id)->where('status', 'active')->where('paid_until', '>', now())->exists()) {
            return redirect('/merchant');
        }

        return redirect('/merchant/subscription')->with('message', 'Your payment was received. Access is enabled once Paystack confirms the charge; please refresh shortly.');
    }
}
