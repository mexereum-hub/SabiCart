<?php

namespace App\Http\Controllers;

use App\Services\AccessPins;
use App\Services\Billing;
use App\Services\Paystack;
use App\Services\ProviderSubscription;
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

        return view('subscription', ['store' => $s, 'subscription' => $sub, 'subActive' => $subActive, 'plans' => DB::table('plans')->where('active', 1)->where('currency', $s->currency)->get(), 'billingPending' => DB::table('billing_attempts')->where('store_id', $s->id)->where('status', 'pending')->orderByDesc('id')->first(), 'pinUntil' => Billing::pinAccessUntil($s)]);
    }

    // Merchant redeems an admin-issued access PIN for free, commission-free
    // selling access. Access stacks on top of whatever the store already has.
    public function redeemPin(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $s = DB::table('stores')->where('id', $u->store_id)->first() ?? abort(403);
        if ($s->status === 'suspended') {
            return back()->withErrors(['pin' => 'Your store is suspended — contact the platform administrator.']);
        }
        $v = $r->validate(['pin' => 'required|string|max:40']);
        $result = AccessPins::redeem($s, $u, $v['pin']);
        if (! $result['ok']) {
            return back()->withErrors(['pin' => $result['message']]);
        }
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $s->id, 'action' => 'pin.redeemed', 'target' => 'access_pin:'.$result['pin_id'].' until '.$result['access_until'], 'created_at' => now(), 'updated_at' => now()]);

        return redirect('/merchant')->with('message', 'PIN accepted — free access until '.date('j M Y', strtotime($result['access_until'])).'. No subscription or commission while it lasts.');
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
        }
        // Record the cancel intent BEFORE calling Paystack: if the request
        // times out, the row still shows an open provider_cancel_state that the
        // worker and the status-refresh action reconcile against Paystack.
        $hasCode = ! empty($sub->provider_subscription);
        DB::table('subscriptions')->where('id', $sub->id)->update([
            'cancel_requested_at' => now(),
            'provider_cancel_state' => $hasCode ? 'pending' : 'manual',
            'updated_at' => now(),
        ]);
        if (! $hasCode) {
            DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $s->id, 'action' => 'subscription.cancel_requested', 'target' => (string) $sub->id.':no provider code', 'created_at' => now(), 'updated_at' => now()]);

            return back()->with('message', 'Cancellation recorded locally, but no provider subscription is linked yet — ask the platform administrator to stop billing in Paystack.');
        }
        $state = ProviderSubscription::disable($sub);
        if ($state === 'confirmed') {
            DB::table('subscriptions')->where('id', $sub->id)->update(['provider_cancel_state' => 'confirmed', 'cancel_at_period_end' => 1, 'updated_at' => now()]);
            DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $s->id, 'action' => 'subscription.cancel_requested', 'target' => (string) $sub->id, 'created_at' => now(), 'updated_at' => now()]);

            return back()->with('message', 'Subscription will end on '.date('j M Y', strtotime($sub->paid_until)).'. You keep full access until then and will not be charged again. To continue past that date, choose a plan before it ends.');
        }
        DB::table('subscriptions')->where('id', $sub->id)->update(['provider_cancel_state' => $state === 'unknown' ? 'unknown' : 'failed', 'updated_at' => now()]);
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $s->id, 'action' => 'subscription.cancel_uncertain', 'target' => (string) $sub->id.':'.$state, 'created_at' => now(), 'updated_at' => now()]);
        logger()->warning('subscription_cancel_uncertain', ['subscription_id' => $sub->id, 'state' => $state]);

        return back()->with('message', 'Cancellation was recorded, but Paystack '.($state === 'unknown' ? 'could not be reached — the disable may still have gone through' : 'rejected the request').'. We will keep checking; use "Check cancellation status" to refresh, or contact the administrator.');
    }

    // Merchant-triggered refresh of an uncertain provider cancellation.
    public function cancelStatus(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $s = DB::table('stores')->where('id', $u->store_id)->first() ?? abort(403);
        $sub = DB::table('subscriptions')->where('store_id', $s->id)->first();
        abort_unless($sub, 404);
        if (! in_array($sub->provider_cancel_state, ['pending', 'unknown', 'failed'], true)) {
            return back()->with('message', 'There is no open cancellation to check.');
        }
        $state = ProviderSubscription::syncCancel($sub);
        if ($state === 'confirmed') {
            return back()->with('message', 'Paystack confirms renewals are stopped — your subscription ends on '.($sub->paid_until ? date('j M Y', strtotime($sub->paid_until)) : 'the paid-through date').'.');
        }

        return back()->with('message', 'Paystack still reports the subscription as billing. We will keep retrying — if it does not resolve, contact the platform administrator.');
    }

    public function callback(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $ref = (string) $r->query('reference', $r->query('trxref', ''));
        $attempt = null;
        if ($ref) {
            $attempt = DB::table('billing_attempts')->where('store_id', $u->store_id)->where('reference', $ref)->first();
            if ($attempt && $attempt->status === 'pending') {
                try {
                    (new Worker)->event((object) ['kind' => 'platform', 'payload' => json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]], JSON_THROW_ON_ERROR)]);
                } catch (\Throwable $e) {
                    logger()->warning('subscription_callback_verification_failed', ['reference' => $ref, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
                }
                $attempt = DB::table('billing_attempts')->where('id', $attempt->id)->first();
            }
        }if (DB::table('subscriptions')->where('store_id', $u->store_id)->where('status', 'active')->where('paid_until', '>', now())->exists()) {
            return redirect('/merchant');
        }
        // Honest pending state: the charge was submitted but Paystack has not
        // confirmed it yet — show the reference and a way to re-check instead
        // of claiming the payment was received.
        if ($attempt) {
            if ($attempt->status === 'failed') {
                return redirect('/merchant/subscription')->withErrors(['subscription' => 'Paystack reported this checkout (reference '.$ref.') as failed or abandoned. You can start a new checkout below.']);
            }

            return redirect('/merchant/subscription')->with('message', 'Payment submitted — reference '.$ref.' is awaiting confirmation from Paystack. This usually takes a few seconds; use "Check payment status" on this page to refresh.');
        }

        return redirect('/merchant/subscription')->with('message', 'If you completed a payment, access is enabled once Paystack confirms the charge; please refresh shortly.');
    }
}
