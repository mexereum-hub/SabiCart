<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccessPins;
use App\Services\Activation;
use App\Services\Ad;
use App\Services\Billing;
use App\Services\Commerce;
use App\Services\EnvFile;
use App\Services\Health;
use App\Services\Korapay;
use App\Services\MalwareScanner;
use App\Services\Money;
use App\Services\OrderCancel;
use App\Services\OrderCode;
use App\Services\OrderItems;
use App\Services\OrderTransitions;
use App\Services\Paystack;
use App\Services\ProviderSubscription;
use App\Services\Reporting;
use App\Services\Sendbox;
use App\Services\Settlement;
use App\Services\SetupProgress;
use App\Services\Shipping;
use App\Services\Storefront;
use App\Services\StorefrontTheme;
use App\Services\Withdrawal;
use App\Services\Worker;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class DashboardController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless($r->user()?->enabled && $r->user()->role === 'superadmin', 403);
    }

    private function merchant(Request $r): object
    {
        abort_unless($r->user()?->enabled && $r->user()->role === 'merchant' && $r->user()->store_id, 403);

        return DB::table('stores')->where('id', $r->user()->store_id)->first() ?? abort(403);
    }

    private function audit(Request $r, string $action, ?int $store = null, ?string $target = null): void
    {
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'store_id' => $store, 'action' => $action, 'target' => $target, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function adminHome(Request $r)
    {
        $this->admin($r);

        return view('admin.overview', [
            'storeCount' => DB::table('stores')->count(),
            'orders' => DB::table('store_orders')->count(),
            'paid' => DB::table('store_orders')->where('payment_status', 'paid')->count(),
            'recentOrders' => DB::table('store_orders')->join('stores', 'stores.id', '=', 'store_orders.store_id')->select('store_orders.id', 'store_orders.reference', 'store_orders.payment_status', 'store_orders.fulfillment_status', 'store_orders.amount', 'store_orders.currency', 'store_orders.created_at', 'stores.name as store_name')->orderByDesc('store_orders.id')->paginate(5, ['*'], 'orders_page'),
            'pendingEvents' => DB::table('webhook_events')->where('status', 'pending')->count(),
            'failedEvents' => DB::table('webhook_events')->where('status', 'failed')->count(),
            'pendingCheckouts' => $this->pendingCheckoutsQuery(),
            'failedList' => DB::table('webhook_events')->where('status', 'failed')->select('id', 'kind', 'store_id', 'attempts', 'updated_at')->orderByDesc('id')->paginate(5, ['*'], 'failed_page'),
            'failedMessages' => DB::table('outbound_messages')->join('stores', 'stores.id', '=', 'outbound_messages.store_id')->where('outbound_messages.status', 'failed')->select('outbound_messages.*', 'stores.name as store_name')->orderByDesc('outbound_messages.id')->paginate(5, ['*'], 'messages_page'),
        ] + $this->revenueTotals());
    }

    public function adminStores(Request $r)
    {
        $this->admin($r);

        return view('admin.stores', ['stores' => $this->storesQuery()]);
    }

    public function adminPlans(Request $r)
    {
        $this->admin($r);

        return view('admin.plans', ['plans' => DB::table('plans')->orderBy('name')->get()]);
    }

    public function adminVerification(Request $r)
    {
        $this->admin($r);
        $pending = DB::table('stores')->whereIn('verification_status', ['pending', 'failed'])->orderBy('name')
            ->get(['id', 'name', 'verification_status', 'verification_type', 'business_type', 'business_name', 'business_registration_number', 'verification_message', 'verification_checked_at']);

        return view('admin.verification', ['pendingVerifications' => $pending]);
    }

    public function adminAudit(Request $r)
    {
        $this->admin($r);

        return view('admin.audit', ['audit' => DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')->select('audit_logs.*', 'users.name as actor')->orderByDesc('audit_logs.id')->paginate(10, ['*'], 'audit_page')]);
    }

    public function adminSettlements(Request $r)
    {
        $this->admin($r);
        $settlements = DB::table('settlements')
            ->join('stores', 'stores.id', '=', 'settlements.store_id')
            ->leftJoin('users', 'users.id', '=', 'settlements.settled_by')
            ->select('settlements.*', 'stores.name as store_name', 'stores.currency as store_currency', 'users.name as operator')
            ->orderByDesc('settlements.id')
            ->paginate(15, ['*'], 'settlements_page');
        // Flag batches containing orders refunded/disputed after payout.
        $flags = DB::table('store_orders')->whereIn('settlement_id', $settlements->pluck('id'))
            ->whereIn('payment_status', ['refunded', 'disputed'])
            ->select('settlement_id', DB::raw('count(*) as n'))->groupBy('settlement_id')->pluck('n', 'settlement_id');
        foreach ($settlements as $s) {
            $s->post_refund_count = (int) ($flags[$s->id] ?? 0);
        }

        return view('admin.settlements', [
            'outstanding' => Settlement::outstandingForStores(),
            'settlements' => $settlements,
            'stores' => DB::table('stores')->orderBy('name')->get(['id', 'name', 'currency']),
            'withdrawalRequests' => Withdrawal::adminQueue(),
        ]);
    }

    // Merchant requests a payout of their eligible (past-clearing) balance.
    public function merchantPayoutRequest(Request $r)
    {
        $s = $this->merchant($r);
        try {
            $req = Withdrawal::request($s, $r->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }
        $this->audit($r, 'withdrawal.requested', $s->id, '#'.$req->id.':'.$req->net_kobo.' '.$req->currency);

        return back()->with('message', 'Payout request #'.$req->id.' submitted — '.Money::format((int) $req->net_kobo, $req->currency).' across '.$req->order_count.' order(s). An operator will process the transfer shortly.');
    }

    public function merchantPayoutCancel(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $req = DB::table('withdrawal_requests')->where('id', $id)->where('store_id', $s->id)->first();
        abort_unless($req, 404);
        try {
            Withdrawal::cancel($req);
        } catch (RuntimeException $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }
        $this->audit($r, 'withdrawal.cancelled', $s->id, '#'.$id);

        return back()->with('message', 'Payout request #'.$id.' cancelled — its orders are withdrawable again.');
    }

    // Operator marks a withdrawal request paid with the bank transfer receipt.
    public function adminWithdrawalPay(Request $r, int $id)
    {
        $this->admin($r);
        $req = DB::table('withdrawal_requests')->where('id', $id)->first();
        abort_unless($req, 404);
        $v = $r->validate(['external_reference' => 'required|string|max:120', 'note' => 'nullable|string|max:1000']);
        try {
            $batch = Withdrawal::pay($req, $r->user()->id, $v['external_reference'], $v['note'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['withdrawal' => $e->getMessage()]);
        }
        $this->audit($r, 'withdrawal.paid', $req->store_id, '#'.$id.' → '.$batch->reference.':'.$batch->net_kobo);

        return back()->with('message', 'Withdrawal #'.$id.' paid — settlement '.$batch->reference.' recorded for '.Money::format((int) $batch->net_kobo, $batch->currency).'.');
    }

    public function adminWithdrawalReject(Request $r, int $id)
    {
        $this->admin($r);
        $req = DB::table('withdrawal_requests')->where('id', $id)->first();
        abort_unless($req, 404);
        $v = $r->validate(['reason' => 'required|string|max:1000']);
        try {
            Withdrawal::reject($req, $r->user()->id, $v['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['withdrawal' => $e->getMessage()]);
        }
        $this->audit($r, 'withdrawal.rejected', $req->store_id, '#'.$id.': '.$v['reason']);

        return back()->with('message', 'Withdrawal #'.$id.' rejected — its orders returned to the merchant\'s withdrawable balance.');
    }

    public function settlementPayout(Request $r)
    {
        $this->admin($r);
        $v = $r->validate([
            'store_id' => 'required|integer',
            'external_reference' => 'required|string|max:120',
            'note' => 'nullable|string|max:1000',
        ]);
        $s = DB::table('stores')->where('id', $v['store_id'])->first();
        abort_unless($s, 404);
        try {
            $batch = Settlement::createPayout($s, $r->user()->id, $v['external_reference'], $v['note'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }
        $this->audit($r, 'settlement.payout', $s->id, $batch->reference.':'.$batch->net_kobo.' '.$batch->currency);

        return back()->with('message', 'Settlement '.$batch->reference.' recorded — '.Money::format((int) $batch->net_kobo, $batch->currency).' across '.$batch->order_count.' order(s).');
    }

    public function settlementAdjust(Request $r)
    {
        $this->admin($r);
        $v = $r->validate([
            'store_id' => 'required|integer',
            'amount' => 'required|numeric|min:-1000000000|max:1000000000',
            'external_reference' => 'required|string|max:120',
            'note' => 'required|string|max:1000',
        ]);
        $s = DB::table('stores')->where('id', $v['store_id'])->first();
        abort_unless($s, 404);
        $netKobo = (int) round(((float) $v['amount']) * 100);
        try {
            $adj = Settlement::createAdjustment($s, $r->user()->id, $netKobo, $v['external_reference'], $v['note']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }
        $this->audit($r, 'settlement.adjustment', $s->id, $adj->reference.':'.$netKobo);

        return back()->with('message', 'Adjustment '.$adj->reference.' recorded ('.Money::format($netKobo, $s->currency).').');
    }

    public function settlementVoid(Request $r, int $id)
    {
        $this->admin($r);
        try {
            Settlement::void($id, $r->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }
        $this->audit($r, 'settlement.voided', null, (string) $id);

        return back()->with('message', 'Settlement batch voided — its orders are outstanding again.');
    }

    // Account-deletion requests submitted from /account. Fulfilment stays
    // manual; this queue records ownership and completion status.
    public function adminDeletionRequests(Request $r)
    {
        $this->admin($r);
        $requests = DB::table('deletion_requests')
            ->leftJoin('users', 'users.id', '=', 'deletion_requests.user_id')
            ->leftJoin('stores', 'stores.id', '=', 'deletion_requests.store_id')
            ->leftJoin('users as handlers', 'handlers.id', '=', 'deletion_requests.handled_by')
            ->select('deletion_requests.*', 'users.name as user_name', 'stores.name as store_name', 'handlers.name as handler_name')
            ->orderByRaw("case when deletion_requests.status = 'pending' then 0 else 1 end")
            ->orderByDesc('deletion_requests.id')
            ->paginate(20, ['*'], 'deletions_page');

        return view('admin.deletion-requests', ['requests' => $requests]);
    }

    public function deletionRequestUpdate(Request $r, int $id)
    {
        $this->admin($r);
        $req = DB::table('deletion_requests')->where('id', $id)->first();
        abort_unless($req, 404);
        $v = $r->validate([
            'status' => 'required|in:pending,completed,cancelled',
            'note' => 'nullable|string|max:1000',
        ]);
        if ($req->status === 'completed' && $v['status'] !== 'completed') {
            return back()->withErrors(['deletion' => 'A completed request cannot be reopened — file a new request if needed.']);
        }
        DB::table('deletion_requests')->where('id', $id)->update([
            'status' => $v['status'],
            'note' => $v['note'] ?? $req->note,
            'handled_by' => $v['status'] === 'pending' ? null : $r->user()->id,
            'handled_at' => $v['status'] === 'pending' ? null : now(),
            'updated_at' => now(),
        ]);
        $this->audit($r, 'deletion_request.'.$v['status'], $req->store_id, (string) $id);

        return back()->with('message', 'Deletion request #'.$id.' marked '.$v['status'].'.');
    }

    // ---- support cases -------------------------------------------------
    // Merchants open cases against an order reference; the platform team
    // owns, statuses and notes them. Cases never move money or order state.

    public function merchantSupport(Request $r)
    {
        $s = $this->merchant($r);
        $case = null;
        $notes = collect();
        if ($cid = (int) $r->query('case')) {
            $case = DB::table('support_cases')->where('store_id', $s->id)->where('id', $cid)->first();
            abort_unless($case, 404);
            $notes = DB::table('support_case_notes')->where('case_id', $case->id)->orderBy('id')->get();
        }

        return view('merchant.support', [
            'store' => $s,
            'cases' => DB::table('support_cases')->where('store_id', $s->id)->orderByDesc('id')->limit(50)->get(),
            'case' => $case,
            'notes' => $notes,
            'prefillRef' => mb_substr((string) $r->query('order_ref', ''), 0, 60),
            'shippingConfigured' => Shipping::configured($s),
        ]);
    }

    public function merchantSupportCreate(Request $r)
    {
        $s = $this->merchant($r);
        $v = $r->validate([
            'order_reference' => 'nullable|string|max:60',
            'subject' => 'required|string|max:140',
            'body' => 'required|string|max:4000',
        ]);
        $order = null;
        $ref = trim((string) ($v['order_reference'] ?? ''));
        if ($ref !== '') {
            $order = DB::table('store_orders')->where('store_id', $s->id)->where('reference', $ref)->first();
            if (! $order) {
                return back()->withErrors(['order_reference' => 'No order with that reference belongs to your store.'])->withInput();
            }
        }
        $id = DB::table('support_cases')->insertGetId([
            'store_id' => $s->id,
            'store_order_id' => $order->id ?? null,
            'order_reference' => $order->reference ?? null,
            'subject' => trim($v['subject']),
            'status' => 'open',
            'created_by' => $r->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('support_case_notes')->insert(['case_id' => $id, 'author_id' => $r->user()->id, 'is_staff' => 0, 'body' => trim($v['body']), 'created_at' => now()]);
        $this->audit($r, 'support.case_opened', $s->id, (string) $id.($order ? ': '.$order->reference : ''));

        return redirect('/merchant/support?case='.$id)->with('message', 'Support case opened — the platform team will reply here.');
    }

    public function merchantSupportNote(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $case = DB::table('support_cases')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($case, 404);
        $v = $r->validate(['body' => 'required|string|max:4000']);
        DB::table('support_case_notes')->insert(['case_id' => $case->id, 'author_id' => $r->user()->id, 'is_staff' => 0, 'body' => trim($v['body']), 'created_at' => now()]);
        if ($case->status === 'resolved') {
            DB::table('support_cases')->where('id', $case->id)->update(['status' => 'open', 'updated_at' => now()]);
        }

        return back()->with('message', 'Reply added.');
    }

    public function adminSupport(Request $r)
    {
        $this->admin($r);
        $status = (string) $r->query('status', '');
        $q = DB::table('support_cases')
            ->join('stores', 'stores.id', '=', 'support_cases.store_id')
            ->leftJoin('users as creator', 'creator.id', '=', 'support_cases.created_by')
            ->leftJoin('users as assignee', 'assignee.id', '=', 'support_cases.assigned_to')
            ->select('support_cases.*', 'stores.name as store_name', 'creator.name as creator_name', 'assignee.name as assignee_name', DB::raw('(select count(*) from support_case_notes n where n.case_id = support_cases.id) as note_count'));
        if (in_array($status, ['open', 'in_progress', 'resolved', 'closed'], true)) {
            $q->where('support_cases.status', $status);
        }
        $cases = $q->orderByRaw("case support_cases.status when 'open' then 0 when 'in_progress' then 1 when 'resolved' then 2 else 3 end")->orderByDesc('support_cases.id')->paginate(20, ['*'], 'cases_page')->withQueryString();

        $case = null;
        $notes = collect();
        if ($cid = (int) $r->query('case')) {
            $case = DB::table('support_cases')->where('id', $cid)->first();
            abort_unless($case, 404);
            $notes = DB::table('support_case_notes')->where('case_id', $case->id)->orderBy('id')->get();
        }
        $staff = DB::table('users')->where('role', 'superadmin')->where('enabled', 1)->orderBy('name')->get(['id', 'name', 'email']);

        return view('admin.support', ['cases' => $cases, 'case' => $case, 'notes' => $notes, 'staff' => $staff, 'status' => $status]);
    }

    public function adminSupportUpdate(Request $r, int $id)
    {
        $this->admin($r);
        $case = DB::table('support_cases')->where('id', $id)->first();
        abort_unless($case, 404);
        $v = $r->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
            'assigned_to' => 'nullable|integer|exists:users,id',
        ]);
        DB::table('support_cases')->where('id', $id)->update([
            'status' => $v['status'],
            'assigned_to' => $v['assigned_to'] ?? null,
            'updated_at' => now(),
        ]);
        $this->audit($r, 'support.case_'.$v['status'], $case->store_id, (string) $id);

        return back()->with('message', 'Case #'.$id.' updated.');
    }

    public function adminSupportNote(Request $r, int $id)
    {
        $this->admin($r);
        $case = DB::table('support_cases')->where('id', $id)->first();
        abort_unless($case, 404);
        $v = $r->validate(['body' => 'required|string|max:4000']);
        DB::table('support_case_notes')->insert(['case_id' => $case->id, 'author_id' => $r->user()->id, 'is_staff' => 1, 'body' => trim($v['body']), 'created_at' => now()]);
        if (in_array($case->status, ['resolved', 'closed'], true)) {
            DB::table('support_cases')->where('id', $case->id)->update(['status' => 'in_progress', 'updated_at' => now()]);
        }

        return back()->with('message', 'Reply added.');
    }

    private function storesQuery()
    {
        $owners = DB::table('users')->select('store_id', DB::raw('min(id) as owner_id'))->where('role', 'merchant')->groupBy('store_id');
        $balances = DB::table('store_orders')->select('store_id', DB::raw('coalesce(sum(amount),0) as gross_paid'), DB::raw('coalesce(sum(commission_amount),0) as commission_earned'), DB::raw('coalesce(sum(case when settlement_id is null then amount - commission_amount else 0 end),0) as balance_owed'))->where('payment_status', 'paid')->groupBy('store_id');
        $settled = DB::table('settlements')->select('store_id', DB::raw('coalesce(sum(net_kobo),0) as settled_net'))->where('status', 'settled')->groupBy('store_id');

        return DB::table('stores')->leftJoin('subscriptions', 'stores.id', '=', 'subscriptions.store_id')->leftJoin('plans', 'plans.id', '=', 'subscriptions.plan_id')->leftJoinSub($owners, 'owners', 'owners.store_id', '=', 'stores.id')->leftJoin('users', 'users.id', '=', 'owners.owner_id')->leftJoinSub($balances, 'balances', 'balances.store_id', '=', 'stores.id')->leftJoinSub($settled, 'settled', 'settled.store_id', '=', 'stores.id')->select('stores.*', 'subscriptions.id as subscription_id', 'subscriptions.status as subscription_status', 'subscriptions.cancel_at_period_end', 'subscriptions.provider_cancel_state', 'subscriptions.cancel_requested_at', 'subscriptions.paid_until', 'plans.name as plan_name', 'users.activated_at as owner_activated_at', 'users.email as owner_email', 'users.name as owner_name', 'users.phone as owner_phone', DB::raw('coalesce(balances.balance_owed,0) as balance_owed'), DB::raw('coalesce(balances.commission_earned,0) as commission_earned'), DB::raw('coalesce(balances.gross_paid,0) as gross_paid'), DB::raw('coalesce(settled.settled_net,0) as settled_net'))->orderByDesc('stores.id')->paginate(10, ['*'], 'stores_page');
    }

    private function pendingCheckoutsQuery()
    {
        return DB::table('billing_attempts')->join('stores', 'stores.id', '=', 'billing_attempts.store_id')->join('plans', 'plans.id', '=', 'billing_attempts.plan_id')->where('billing_attempts.status', 'pending')->select('billing_attempts.*', 'stores.name as store_name', 'plans.name as plan_name')->orderByDesc('billing_attempts.id')->paginate(10, ['*'], 'checkouts_page');
    }

    private function revenueTotals(): array
    {
        $subscriptionRevenue = DB::table('billing_attempts')->where('status', 'paid')->select('currency', DB::raw('sum(amount) as total'))->groupBy('currency')->get();
        $commissionRevenue = DB::table('store_orders')->where('payment_status', 'paid')->where('commission_amount', '>', 0)->select('currency', DB::raw('sum(commission_amount) as total'))->groupBy('currency')->get();
        $totals = [];
        foreach ([$subscriptionRevenue, $commissionRevenue] as $rows) {
            foreach ($rows as $row) {
                $totals[$row->currency] = ($totals[$row->currency] ?? 0) + (int) $row->total;
            }
        }
        $totalEarnings = [];
        foreach ($totals as $currency => $total) {
            $totalEarnings[] = (object) ['currency' => $currency, 'total' => $total];
        }

        return ['subscriptionRevenue' => $subscriptionRevenue, 'commissionRevenue' => $commissionRevenue, 'totalEarnings' => $totalEarnings];
    }

    public function onboard(Request $r)
    {
        $this->admin($r);
        $r->merge(['whatsapp_number' => Storefront::digits((string) $r->input('whatsapp_number')) ?: null]);
        $v = $r->validate(['name' => 'required|string|max:100', 'owner_name' => 'required|string|max:100', 'email' => 'required|email|max:190|unique:users,email', 'phone' => 'nullable|string|digits_between:6,20', 'password' => 'required|string|min:12|max:128', 'currency' => 'required|in:NGN,GHS,ZAR,KES,USD', 'phone_number_id' => 'nullable|digits_between:3,30|unique:stores,phone_number_id', 'whatsapp_token' => 'nullable|string|max:2000', 'whatsapp_number' => 'nullable|digits_between:6,20']);
        $ownerId = DB::transaction(function () use ($r, $v) {
            $store = ['name' => $v['name'], 'slug' => Storefront::uniqueSlug($v['name']), 'currency' => $v['currency'], 'status' => 'pending', 'phone_number_id' => $v['phone_number_id'] ?? null, 'whatsapp_number' => $v['whatsapp_number'] ?? null, 'storefront_color' => StorefrontTheme::DEFAULT, 'onboarding_required' => 1, 'created_at' => now(), 'updated_at' => now()];
            if (! empty($v['whatsapp_token'])) {
                $store['whatsapp_token'] = Crypt::encryptString($v['whatsapp_token']);
            }$id = DB::table('stores')->insertGetId($store);
            $ownerId = DB::table('users')->insertGetId(['name' => $v['owner_name'], 'email' => strtolower($v['email']), 'phone' => $v['phone'] ?? null, 'password' => Hash::make($v['password']), 'role' => 'merchant', 'store_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($r, 'store.onboarded', $id);

            return $ownerId;
        });
        $issued = (new Activation)->issue(User::find($ownerId));

        return back()->with('message', 'Store and owner created. Activation code '.$issued['code'].' was sent to '.$v['email'].'. Share it if email/WhatsApp delivery is not configured. After activating, the owner completes store setup (address, delivery regions, storefront colour and Korapay verification) before configuring a subscription.');
    }

    public function sendActivation(Request $r, int $id)
    {
        $this->admin($r);
        $owner = DB::table('users')->where('store_id', $id)->where('role', 'merchant')->first();
        abort_unless($owner, 404);
        $issued = (new Activation)->issue(User::find($owner->id));
        $this->audit($r, 'store.activation_sent', $id);

        return back()->with('message', 'New activation code for '.$owner->email.': '.$issued['code'].'.');
    }

    public function storeUpdate(Request $r, int $id)
    {
        $this->admin($r);
        abort_unless(DB::table('stores')->where('id', $id)->exists(), 404);
        $owner = DB::table('users')->where('store_id', $id)->where('role', 'merchant')->orderBy('id')->first();
        $r->merge(['whatsapp_number' => Storefront::digits((string) $r->input('whatsapp_number')) ?: null]);
        $v = $r->validate(['name' => 'required|string|max:100', 'currency' => 'required|in:NGN,GHS,ZAR,KES,USD', 'owner_name' => $owner ? 'required|string|max:100' : 'nullable', 'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($owner?->id)], 'phone' => 'nullable|string|digits_between:6,20', 'phone_number_id' => ['nullable', 'digits_between:3,30', Rule::unique('stores', 'phone_number_id')->ignore($id)], 'whatsapp_token' => 'nullable|string|max:2000', 'whatsapp_number' => 'nullable|digits_between:6,20']);
        $upd = ['name' => $v['name'], 'currency' => $v['currency'], 'whatsapp_number' => $v['whatsapp_number'] ?? null, 'updated_at' => now()];
        if (! empty($v['phone_number_id'])) {
            $upd['phone_number_id'] = $v['phone_number_id'];
        }if (! empty($v['whatsapp_token'])) {
            $upd['whatsapp_token'] = Crypt::encryptString($v['whatsapp_token']);
        }DB::table('stores')->where('id', $id)->update($upd);
        if ($owner) {
            DB::table('users')->where('id', $owner->id)->update(['name' => $v['owner_name'], 'email' => strtolower($v['email']), 'phone' => $v['phone'] ?? null, 'updated_at' => now()]);
        }$this->audit($r, 'store.updated', $id);

        return back()->with('message', 'Store details updated. New connection credentials take effect immediately.');
    }

    public function subscriptionForceCancel(Request $r, int $id)
    {
        $this->admin($r);
        abort_unless(DB::table('stores')->where('id', $id)->exists(), 404);
        $sub = DB::table('subscriptions')->where('store_id', $id)->first();
        abort_unless($sub, 404);
        // Local cancel is immediate; the provider-side disable is tracked as an
        // open task (provider_cancel_state) that the worker and the sync action
        // below reconcile against Paystack.
        $hasCode = ! empty($sub->provider_subscription);
        DB::table('subscriptions')->where('id', $sub->id)->update([
            'status' => 'cancelled',
            'cancel_at_period_end' => 0,
            'cancel_requested_at' => now(),
            'provider_cancel_state' => $hasCode ? 'pending' : 'manual',
            'updated_at' => now(),
        ]);
        // Best-effort immediate disable; whatever the outcome, the open state
        // is reconciled by the worker and the Sync provider action.
        if ($hasCode) {
            $remote = ProviderSubscription::disable($sub);
            if (in_array($remote, ['confirmed', 'failed', 'unknown'], true)) {
                DB::table('subscriptions')->where('id', $sub->id)->update(['provider_cancel_state' => $remote, 'updated_at' => now()]);
            }
        }
        $this->audit($r, 'subscription.force_cancelled', $id, $hasCode ? 'provider disable attempted' : 'no provider code — disable in Paystack dashboard');

        return back()->with('message', $hasCode
            ? 'Subscription marked cancelled — the merchant loses dashboard access immediately. Stopping renewals at Paystack is tracked as an open task; use Sync provider to check, or the worker reconciles it automatically.'
            : 'Subscription marked cancelled — the merchant loses dashboard access immediately. No provider subscription is linked: disable it in the Paystack dashboard manually.');
    }

    // Admin-triggered reconciliation of an open provider cancellation.
    public function subscriptionSync(Request $r, int $id)
    {
        $this->admin($r);
        abort_unless(DB::table('stores')->where('id', $id)->exists(), 404);
        $sub = DB::table('subscriptions')->where('store_id', $id)->first();
        abort_unless($sub, 404);
        $state = ProviderSubscription::syncCancel($sub);
        $this->audit($r, 'subscription.provider_synced', $id, $state);

        return back()->with('message', match ($state) {
            'confirmed' => 'Paystack confirms renewals are stopped for this subscription.',
            'pending' => 'Paystack still reports this subscription as billing — the disable has not taken effect yet. Try again later.',
            'manual', 'no_code' => 'No provider subscription is linked — disable it in the Paystack dashboard manually.',
            default => 'Could not reach Paystack to check — the task stays open and the worker will retry.',
        });
    }

    public function subscriptionComp(Request $r, int $id)
    {
        $this->admin($r);
        abort_unless(DB::table('stores')->where('id', $id)->exists(), 404);
        $sub = DB::table('subscriptions')->where('store_id', $id)->first();
        abort_unless($sub && $sub->plan_id, 404);
        $base = $sub->paid_until && strtotime($sub->paid_until) > time() ? strtotime($sub->paid_until) : time();
        DB::table('subscriptions')->where('id', $sub->id)->update(['status' => 'active', 'cancel_at_period_end' => 0, 'paid_until' => date('Y-m-d H:i:s', $base + 30 * 86400), 'updated_at' => now()]);
        $this->audit($r, 'subscription.comped', $id);

        return back()->with('message', 'Subscription extended by 30 days at no charge.');
    }

    public function billingVerify(Request $r, int $id)
    {
        $this->admin($r);
        $a = DB::table('billing_attempts')->where('id', $id)->first();
        abort_unless($a, 404);
        if ($a->status !== 'pending') {
            return back()->with('message', 'This checkout is already '.$a->status.'.');
        }try {
            $key = Paystack::key(config('services.paystack.platform_key'));
            $tx = Paystack::request($key, 'GET', '/transaction/verify/'.rawurlencode($a->reference));
            $status = $tx['status'] ?? 'unknown';
            if ($status === 'success') {
                (new Worker)->event((object) ['kind' => 'platform', 'payload' => json_encode(['event' => 'charge.success', 'data' => ['reference' => $a->reference]], JSON_THROW_ON_ERROR)]);
                $this->audit($r, 'billing.verified', $a->store_id, (string) $a->id);

                return back()->with('message', 'Paystack confirms this payment — the subscription is now active.');
            }if (in_array($status, ['failed', 'abandoned'], true)) {
                $n = DB::table('billing_attempts')->where('id', $a->id)->where('status', 'pending')->update(['status' => 'failed', 'updated_at' => now()]);
                if ($n) {
                    $this->audit($r, 'billing.marked_failed', $a->store_id, (string) $a->id);

                    return back()->with('message', 'Paystack reports "'.$status.'" — marked failed. The merchant can start a new checkout.');
                }

                return back()->with('message', 'Checkout status changed while verifying — refresh to see it.');
            }

            return back()->with('message', 'Paystack still reports "'.$status.'" — left pending. Check again later or mark it failed if the customer abandoned checkout.');
        } catch (RequestException $e) {
            if ($e->response->status() === 404) {
                DB::table('billing_attempts')->where('id', $a->id)->where('status', 'pending')->update(['status' => 'failed', 'updated_at' => now()]);
                $this->audit($r, 'billing.marked_failed', $a->store_id, (string) $a->id);

                return back()->with('message', 'Paystack has no record of this reference — marked failed.');
            }logger()->warning('billing_verify_failed', ['attempt_id' => $a->id, 'status' => $e->response->status()]);

            return back()->withErrors(['billing' => 'Paystack verification failed (HTTP '.$e->response->status().'). Try again.']);
        } catch (\Throwable $e) {
            logger()->warning('billing_verify_failed', ['attempt_id' => $a->id, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['billing' => 'Verification failed: '.mb_substr($e->getMessage(), 0, 200)]);
        }
    }

    public function billingFail(Request $r, int $id)
    {
        $this->admin($r);
        $a = DB::table('billing_attempts')->where('id', $id)->first();
        abort_unless($a && $a->status === 'pending', 404);
        DB::table('billing_attempts')->where('id', $a->id)->update(['status' => 'failed', 'updated_at' => now()]);
        $this->audit($r, 'billing.marked_failed', $a->store_id, (string) $a->id);

        return back()->with('message', 'Checkout marked failed — the merchant can start a new subscription checkout. If the customer actually paid, use Verify instead.');
    }

    public function storeStatus(Request $r, int $id)
    {
        $this->admin($r);
        $store = DB::table('stores')->where('id', $id)->first();
        abort_unless($store, 404);
        $v = $r->validate(['status' => 'required|in:active,suspended', 'reason' => 'nullable|string|max:500']);
        $reason = $v['status'] === 'suspended' ? trim((string) $v['reason']) : null;
        if ($v['status'] === 'suspended' && ! $reason) {
            return back()->withErrors(['reason' => 'Give the merchant a reason for suspension — it is stored and emailed to them.'])->withInput();
        }DB::table('stores')->where('id', $id)->update(['status' => $v['status'], 'suspension_reason' => $reason, 'updated_at' => now()]);
        $this->audit($r, 'store.'.$v['status'], $id, $reason);
        if ($store->status !== $v['status']) {
            $owner = DB::table('users')->where('store_id', $id)->where('role', 'merchant')->orderBy('id')->first();
            if ($owner) {
                $suspended = $v['status'] === 'suspended';
                $subject = $suspended ? 'Your SabiCart store has been suspended' : 'Your SabiCart store has been reactivated';
                $body = "Hello {$owner->name},\n\nYour store {$store->name} has been ".($suspended ? 'suspended' : 'reactivated').'.';
                if ($reason) {
                    $body .= "\n\nReason: $reason";
                }$body .= $suspended ? "\n\nWhile suspended your WhatsApp store stops responding to customers and you cannot start a new subscription. If you believe this is a mistake, reply to this email or contact the platform administrator." : "\n\nYour store is active again — your WhatsApp assistant can resume selling and the dashboard is fully available.";
                $body .= "\n\n— SabiCart";
                try {
                    Mail::raw($body, fn ($m) => $m->to($owner->email)->subject($subject));
                } catch (\Throwable $e) {
                    logger()->warning('store_status_email_failed', ['store_id' => $id, 'error' => get_class($e)]);
                }
            }
        }

        return back()->with('message', 'Store status updated.');
    }

    public function planCreate(Request $r)
    {
        $this->admin($r);
        $v = $r->validate(['name' => 'required|string|max:80', 'amount' => 'required|integer|min:1|max:1000000000', 'currency' => 'required|in:NGN,GHS,ZAR,KES,USD', 'duration' => 'required|integer|in:1,3,6,12', 'paystack_plan' => ['required', 'string', 'regex:/^PLN_[a-zA-Z0-9]+$/', Rule::unique('plans')]]);
        $labels = [1 => 'monthly', 3 => 'quarterly', 6 => 'semiannual', 12 => 'annual'];
        DB::table('plans')->insert(['name' => $v['name'], 'amount' => $v['amount'], 'currency' => $v['currency'], 'duration_months' => $v['duration'], 'interval' => $labels[$v['duration']], 'paystack_plan' => $v['paystack_plan'], 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'plan.created', null, $v['name']);

        return back()->with('message', 'Plan created. Match its amount, currency and billing interval to the Paystack test plan.');
    }

    public function planUpdate(Request $r, int $id)
    {
        $this->admin($r);
        abort_unless(DB::table('plans')->where('id', $id)->exists(), 404);
        $v = $r->validate(['name' => 'required|string|max:80', 'amount' => 'required|integer|min:1|max:1000000000', 'currency' => 'required|in:NGN,GHS,ZAR,KES,USD', 'duration' => 'required|integer|in:1,3,6,12', 'paystack_plan' => ['required', 'string', 'regex:/^PLN_[a-zA-Z0-9]+$/', Rule::unique('plans', 'paystack_plan')->ignore($id)]]);
        $labels = [1 => 'monthly', 3 => 'quarterly', 6 => 'semiannual', 12 => 'annual'];
        DB::table('plans')->where('id', $id)->update(['name' => $v['name'], 'amount' => $v['amount'], 'currency' => $v['currency'], 'duration_months' => $v['duration'], 'interval' => $labels[$v['duration']], 'paystack_plan' => $v['paystack_plan'], 'updated_at' => now()]);
        $this->audit($r, 'plan.updated', null, (string) $id);

        return back()->with('message', 'Plan updated. Match its amount, currency and billing interval to the Paystack test plan. Existing subscriptions keep their current access until renewal.');
    }

    public function planStatus(Request $r, int $id)
    {
        $this->admin($r);
        $v = $r->validate(['active' => 'required|boolean']);
        abort_unless(DB::table('plans')->where('id', $id)->exists(), 404);
        DB::table('plans')->where('id', $id)->update(['active' => $v['active'], 'updated_at' => now()]);
        $this->audit($r, 'plan.visibility', null, (string) $id);

        return back()->with('message', 'Plan availability updated. Existing subscriptions are unchanged.');
    }

    public function adminPins(Request $r)
    {
        $this->admin($r);
        $pins = DB::table('access_pins')
            ->leftJoin('users', 'users.id', '=', 'access_pins.created_by')
            ->select('access_pins.*', 'users.name as creator')
            ->orderByDesc('access_pins.id')
            ->get()
            ->map(function ($p) {
                $p->redemptions = DB::table('pin_redemptions')->where('access_pin_id', $p->id)->count();
                $p->duration_label = AccessPins::durationLabel((int) $p->duration_hours);

                return $p;
            });

        return view('admin.pins', ['pins' => $pins]);
    }

    // Generates an access PIN and optionally emails it in one step. The
    // plaintext code is flashed once for copying — only its HMAC is stored.
    public function pinCreate(Request $r)
    {
        $this->admin($r);
        $v = $r->validate([
            'label' => 'nullable|string|max:80',
            'duration' => 'required|integer|min:1|max:8760',
            'unit' => 'required|in:hours,days,weeks',
            'max_uses' => 'nullable|integer|min:1|max:1000000',
            'expires_at' => 'nullable|date|after:today',
            'email' => 'nullable|email|max:190',
        ]);
        $hours = (int) $v['duration'] * ['hours' => 1, 'days' => 24, 'weeks' => 168][$v['unit']];
        $expiresAt = ! empty($v['expires_at']) ? date('Y-m-d 23:59:59', strtotime($v['expires_at'])) : null;
        $generated = AccessPins::generate();
        $id = DB::table('access_pins')->insertGetId(['code_lookup' => $generated['lookup'], 'code_prefix' => $generated['prefix'], 'label' => $v['label'] ?? null, 'duration_hours' => $hours, 'max_uses' => $v['max_uses'] ?? null, 'expires_at' => $expiresAt, 'active' => 1, 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'pin.created', null, $generated['prefix'].' '.$id.' '.$v['unit'].'='.$hours.'h');
        $emailed = null;
        if (! empty($v['email'])) {
            $emailed = AccessPins::emailPin($v['email'], $generated['code'], $hours, $expiresAt, $v['label'] ?? null);
            $this->audit($r, $emailed ? 'pin.emailed' : 'pin.email_failed', null, $v['email']);
        }

        return back()->with('message', 'Access PIN created — '.AccessPins::durationLabel($hours)." of free access.".($v['email'] ?? null ? ($emailed ? ' Emailed to '.$v['email'].'.' : ' Email to '.$v['email'].' failed — copy the code below and send it manually.') : ''))->with('pin_code', $generated['code'])->with('pin_id', $id);
    }

    public function pinStatus(Request $r, int $id)
    {
        $this->admin($r);
        abort_unless(DB::table('access_pins')->where('id', $id)->exists(), 404);
        $pin = DB::table('access_pins')->where('id', $id)->first();
        DB::table('access_pins')->where('id', $id)->update(['active' => $pin->active ? 0 : 1, 'updated_at' => now()]);
        $this->audit($r, 'pin.visibility', null, (string) $id.':'.($pin->active ? 'disabled' : 'enabled'));

        return back()->with('message', $pin->active ? 'PIN disabled — it can no longer be redeemed. Access already granted still runs to its end date.' : 'PIN enabled.');
    }

    public function messageRetry(Request $r, int $id)
    {
        $this->admin($r);
        $m = DB::table('outbound_messages')->where('id', $id)->first();
        abort_unless($m && $m->status === 'failed', 404);
        DB::table('outbound_messages')->where('id', $m->id)->update(['status' => 'pending', 'attempts' => 0, 'updated_at' => now()]);
        $this->audit($r, 'message.requeued', $m->store_id, (string) $m->id);

        return back()->with('message', 'Message requeued — the worker will retry it on the next run. If the customer is outside the 24-hour window it will expire instead of sending.');
    }

    public function retryEvent(Request $r, int $id)
    {
        $this->admin($r);
        $changed = DB::table('webhook_events')->where('id', $id)->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0, 'last_error' => null, 'updated_at' => now()]);
        abort_unless($changed, 404);
        $this->audit($r, 'webhook.requeued', null, (string) $id);

        return back()->with('message', 'Event requeued for the next worker run.');
    }

    public function merchantHome(Request $r)
    {
        $s = $this->merchant($r);
        $t = $this->paidTotals($s);
        // Sponsored card is resolved once per request by the merchant.* view
        // composer (view-based impressions are beaconed from the card itself).

        // Orders needing the merchant's attention, grouped by what's blocking.
        $base = fn () => DB::table('store_orders')->where('store_id', $s->id);
        $attention = [
            'awaiting_payment' => (clone $base())->where('payment_status', 'pending')->count(),
            'awaiting_fulfillment' => (clone $base())->where('payment_status', 'paid')->where('fulfillment_status', 'new')->count(),
            'checkout_failed' => (clone $base())->where('payment_status', 'pending')->where('checkout_attempts', '>=', 5)->count(),
            'payment_issues' => (clone $base())->whereIn('payment_status', ['disputed', 'refund_due'])->count(),
        ];

        // Advertising rollup for the overview card.
        $ads = DB::table('ads')->where('merchant_id', $r->user()->id);
        $adsSummary = (clone $ads)->selectRaw(
            "SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) AS active_count, ".
            "SUM(CASE WHEN status IN ('draft','active','paused') THEN 1 ELSE 0 END) AS live_count, ".
            'COALESCE(SUM(impressions),0) AS impressions, COALESCE(SUM(clicks),0) AS clicks, '.
            'COALESCE(SUM(CASE WHEN status=\'active\' THEN reward_budget_kobo - reward_spent_kobo ELSE 0 END),0) AS reward_left_kobo'
        )->first();

        return view('merchant.overview', [
            'store' => $s,
            'orders' => DB::table('store_orders')->where('store_id', $s->id)->orderByDesc('id')->limit(8)->get(),
            'productTotal' => DB::table('products')->where('store_id', $s->id)->whereNull('parent_id')->count(),
            'shippingConfigured' => Shipping::configured($s),
            'steps' => SetupProgress::steps($r->user(), $s),
            'attention' => $attention,
            'adsSummary' => $adsSummary,
        ] + $t);
    }

    public function merchantOrders(Request $r)
    {
        $s = $this->merchant($r);

        return view('merchant.orders', [
            'store' => $s,
            'orders' => DB::table('store_orders')->where('store_id', $s->id)->orderByDesc('id')->paginate(20, ['*'], 'orders_page')->withQueryString(),
            'shippingConfigured' => Shipping::configured($s),
        ]);
    }

    public function merchantProducts(Request $r)
    {
        $s = $this->merchant($r);

        return view('merchant.products', $this->productData($r, $s) + [
            'store' => $s,
            'shippingConfigured' => Shipping::configured($s),
        ]);
    }

    public function merchantCoupons(Request $r)
    {
        $s = $this->merchant($r);

        return view('merchant.coupons', [
            'store' => $s,
            'coupons' => DB::table('coupons')->where('store_id', $s->id)->orderByDesc('id')->get(),
            'shippingConfigured' => Shipping::configured($s),
        ]);
    }

    public function merchantAnalytics(Request $r)
    {
        $s = $this->merchant($r);
        // Reporting period for top products and the money breakdown:
        // 7/30/90 days, or 0 for all time.
        $days = (int) $r->query('days', 30);
        $days = in_array($days, [7, 30, 90, 0], true) ? $days : 30;

        return view('merchant.analytics', [
            'store' => $s,
            'analytics' => $this->analyticsData($s, $days > 0 ? $days : null),
            'periodDays' => $days,
            'shippingConfigured' => Shipping::configured($s),
        ]);
    }

    public function merchantBilling(Request $r)
    {
        $s = $this->merchant($r);

        return view('merchant.billing', [
            'store' => $s,
            'subscription' => DB::table('subscriptions')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->where('subscriptions.store_id', $s->id)->select('subscriptions.*', 'plans.name as plan_name')->first(),
            'plans' => DB::table('plans')->where('active', 1)->where('currency', $s->currency)->get(),
            'billingPending' => DB::table('billing_attempts')->where('store_id', $s->id)->where('status', 'pending')->orderByDesc('id')->first(),
            'pinAccess' => DB::table('pin_redemptions')
                ->join('access_pins', 'access_pins.id', '=', 'pin_redemptions.access_pin_id')
                ->where('pin_redemptions.store_id', $s->id)
                ->select('pin_redemptions.*', 'access_pins.label as pin_label', 'access_pins.code_prefix', 'access_pins.duration_hours')
                ->orderByDesc('pin_redemptions.id')
                ->limit(20)
                ->get(),
            'pinUntil' => Billing::pinAccessUntil($s),
            'withdrawal' => [
                'eligible' => Withdrawal::eligible($s),
                'open' => Withdrawal::openRequest($s),
                'history' => Withdrawal::history($s),
            ],
            'payouts' => DB::table('settlements')->where('store_id', $s->id)->orderByDesc('id')->limit(10)->get(),
            'report' => Reporting::forStore($s),
            'shippingConfigured' => Shipping::configured($s),
        ] + $this->paidTotals($s));
    }

    public function merchantSettings(Request $r)
    {
        $s = $this->merchant($r);
        $settingsColor = StorefrontTheme::normalize(old('storefront_color')) ?? StorefrontTheme::color($s);

        return view('merchant.settings', [
            'store' => $s,
            'deliveryStates' => Shipping::allowed($s),
            'shippingConfigured' => Shipping::configured($s),
            'statesList' => Shipping::STATES,
            'zoneFees' => json_decode((string) ($s->delivery_fees ?? ''), true) ?: [],
            'settingsColor' => $settingsColor,
            'settingsPalette' => StorefrontTheme::palette($settingsColor),
        ]);
    }

    private function paidTotals(object $s): array
    {
        // Definitions live in Reporting so screens and exports agree.
        $r = Reporting::forStore($s);

        return ['paidCount' => $r['orders'], 'paidTotal' => $r['gross'], 'commissionTotal' => $r['commission'], 'netTotal' => $r['net'], 'outstandingNet' => $r['outstanding'], 'settledNet' => $r['settled']];
    }

    private function analyticsData(object $s, ?int $days = null): array
    {
        $daily = DB::table('store_orders')->where('store_id', $s->id)->where('payment_status', 'paid')->where('created_at', '>=', now()->subDays(13)->startOfDay())->select(DB::raw('date(created_at) as d'), DB::raw('sum(amount) as t'))->groupBy('d')->pluck('t', 'd');
        $dailyMax = max(1, (int) $daily->max());
        $bars = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $t = (int) ($daily[$d->toDateString()] ?? 0);
            $bars[] = ['day' => $d, 'total' => $t, 'pct' => max(2, $t / $dailyMax * 100)];
        }

        return [
            'daily' => $daily,
            'bars' => $bars,
            'top' => $this->topProducts($s->id, $days),
            'periodDays' => $days,
            'breakdown' => Reporting::forStore($s, $days),
            'fulfillment' => DB::table('store_orders')->where('store_id', $s->id)->where('payment_status', 'paid')->select('fulfillment_status', DB::raw('count(*) as c'))->groupBy('fulfillment_status')->pluck('c', 'fulfillment_status'),
            'staleFulfillment' => DB::table('store_orders')->where('store_id', $s->id)->where('payment_status', 'paid')->where('fulfillment_status', '!=', 'fulfilled')->min('created_at'),
            'storefront7d' => (int) DB::table('storefront_stats')->where('store_id', $s->id)->where('day', '>=', now()->subDays(6)->toDateString())->sum('views'),
            'unpaidOrders' => DB::table('store_orders')->where('store_id', $s->id)->where('payment_status', 'pending')->count(),
        ];
    }

    private function productData(Request $r, object $s): array
    {
        $allProducts = DB::table('products')->where('store_id', $s->id)->orderByDesc('id')->get();
        $categories = $allProducts->whereNull('parent_id')->pluck('category')->filter()->unique()->sort()->values();
        $activeCat = trim((string) $r->query('cat', ''));
        $productQuery = DB::table('products')->where('store_id', $s->id)->whereNull('parent_id');
        if ($activeCat !== '' && $categories->contains($activeCat)) {
            $productQuery->where('category', $activeCat);
        }
        $products = $productQuery->orderByDesc('id')->paginate(10, ['*'], 'products_page')->withQueryString();
        $variants = DB::table('products')->where('store_id', $s->id)->whereIn('parent_id', $products->getCollection()->pluck('id')->all())->orderByDesc('id')->get();
        $products->setCollection($products->getCollection()->concat($variants)->values());

        return [
            'products' => $products,
            'productTotal' => $allProducts->whereNull('parent_id')->count(),
            'lowStock' => $allProducts->where('type', 'physical')->filter(fn ($p) => $p->stock !== null && $p->stock <= 5)->count(),
            'categories' => $categories,
            'activeCat' => $activeCat,
            'variantsByParent' => $products->getCollection()->whereNotNull('parent_id')->groupBy('parent_id'),
            'galleryCounts' => $products->getCollection()->mapWithKeys(fn ($p) => [$p->id => is_array(json_decode((string) ($p->gallery ?? ''), true)) ? count(json_decode((string) $p->gallery, true)) : 0]),
        ];
    }

    private function topProducts(int $storeId, ?int $days = null): array
    {
        $rows = [];
        $q = DB::table('store_orders')->where('store_id', $storeId)->where('payment_status', 'paid');
        if ($days !== null && $days > 0) {
            $q->where('created_at', '>=', now()->subDays($days)->startOfDay());
        }
        foreach ($q->orderByDesc('id')->limit(200)->get(['items']) as $o) {
            foreach (json_decode((string) $o->items, true) ?: [] as $item) {
                if (! is_array($item)) {
                    continue;
                }$id = (int) ($item['id'] ?? $item['product_id'] ?? 0);
                $qty = max(1, (int) ($item['quantity'] ?? $item['qty'] ?? 1));
                $key = $id > 0 ? 'id'.$id : 'name'.mb_strtolower((string) ($item['name'] ?? ''));
                $rows[$key] = ($rows[$key] ?? ['name' => (string) ($item['name'] ?? 'Item'), 'qty' => 0, 'revenue' => 0]);
                $rows[$key]['qty'] += $qty;
                $rows[$key]['revenue'] += (int) ($item['price'] ?? 0) * $qty;
            }
        }uasort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);

        return array_slice($rows, 0, 5);
    }

    public function productCreate(Request $r)
    {
        $s = $this->merchant($r);
        if (DB::table('products')->where('store_id', $s->id)->whereNull('parent_id')->count() >= 20) {
            return back()->withErrors(['name' => 'You have reached the 20-product limit. Delete a product before adding another.'])->withInput();
        }$v = $r->validate(['name' => 'required|string|min:2|max:24', 'description' => 'nullable|string|max:200', 'category' => 'nullable|string|max:30', 'type' => 'required|in:physical,digital', 'price' => 'required|regex:/^\d{1,7}(\.\d{1,2})?$/', 'stock' => 'nullable|integer|min:0|max:1000000', 'weight' => 'nullable|integer|min:0|max:10000000', 'file' => 'nullable|file|max:10240', 'photos' => 'nullable|array|max:4', 'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120', 'featured' => 'nullable|boolean']);
        $cents = (int) round(((float) $v['price']) * 100);
        if ($cents < 1) {
            return back()->withErrors(['price' => 'Enter a price above zero.'])->withInput();
        }if ($v['type'] === 'digital' && ! $r->hasFile('file')) {
            return back()->withErrors(['file' => 'A digital file is required.'])->withInput();
        }if ($v['type'] === 'physical' && ! isset($v['stock'])) {
            return back()->withErrors(['stock' => 'Enter physical stock.'])->withInput();
        }$path = $r->hasFile('file') ? $r->file('file')->store('digital/'.$s->id, 'local') : null;
        if ($path !== null) {
            $scanner = new MalwareScanner;
            $scan = $scanner->scan(Storage::disk('local')->path($path), $r->file('file')->getClientOriginalName());
            if ($scan['status'] === 'infected' || ($scan['status'] === 'unavailable' && $scanner->mode() === 'strict')) {
                Storage::disk('local')->delete($path);

                return back()->withErrors(['file' => $scan['status'] === 'infected' ? 'Upload rejected by malware scanning: '.$scan['detail'].'.' : 'File upload is unavailable: malware scanning is required but no scanner is configured. Contact the platform administrator.'])->withInput();
            }
        }[$image, $gallery] = $this->storePhotos($r, $s->id);
        DB::table('products')->insert(['store_id' => $s->id, 'name' => $v['name'], 'description' => $v['description'] ?? null, 'category' => $v['category'] ?? null, 'type' => $v['type'], 'price' => $cents, 'stock' => $v['type'] === 'physical' ? $v['stock'] : null, 'weight' => $v['type'] === 'physical' ? ($v['weight'] ?? null) : null, 'file_path' => $path, 'image_path' => $image, 'gallery' => $gallery, 'featured' => $r->boolean('featured') ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'product.created', $s->id);

        return back()->with('message', 'Product added.');
    }

    public function couponCreate(Request $r)
    {
        $s = $this->merchant($r);
        $v = $r->validate(['code' => 'required|string|min:3|max:40|regex:/^[A-Za-z0-9_-]+$/', 'kind' => 'required|in:percent,fixed', 'value' => 'required|integer|min:1|max:1000000000', 'max_uses' => 'nullable|integer|min:1|max:1000000', 'expires_at' => 'nullable|date|after:now', 'scope' => 'nullable|in:all,product,category', 'scope_value' => 'nullable|string|max:60']);
        if ($v['kind'] === 'percent' && $v['value'] > 100) {
            return back()->withErrors(['value' => 'Percent discounts must be between 1 and 100.'])->withInput();
        }$scope = $v['scope'] ?? 'all';
        $scopeValue = trim((string) ($v['scope_value'] ?? ''));
        if ($scope === 'all') {
            $scopeValue = null;
        } elseif ($scope === 'product') {
            if (! ctype_digit($scopeValue) || ! DB::table('products')->where('store_id', $s->id)->where('id', (int) $scopeValue)->exists()) {
                return back()->withErrors(['scope_value' => 'Pick a valid product ID from your catalogue.'])->withInput();
            }
            $scopeValue = (string) (int) $scopeValue;
        } elseif ($scopeValue === '') {
            return back()->withErrors(['scope_value' => 'Enter the category name this coupon applies to.'])->withInput();
        }$code = strtoupper($v['code']);
        if (DB::table('coupons')->where('store_id', $s->id)->where('code', $code)->exists()) {
            return back()->withErrors(['code' => 'That code already exists for this store.'])->withInput();
        }DB::table('coupons')->insert(['store_id' => $s->id, 'code' => $code, 'kind' => $v['kind'], 'value' => $v['value'], 'scope' => $scope, 'scope_value' => $scopeValue, 'max_uses' => $v['max_uses'] ?? null, 'expires_at' => $v['expires_at'] ? date('Y-m-d H:i:s', strtotime($v['expires_at'])) : null, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'coupon.created', $s->id, $code);

        return back()->with('message', 'Coupon '.$code.' created. Share it with customers — they redeem it by sending COUPON '.$code.' on WhatsApp.');
    }

    public function couponToggle(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $c = DB::table('coupons')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($c, 404);
        DB::table('coupons')->where('id', $id)->update(['active' => $c->active ? 0 : 1, 'updated_at' => now()]);
        $this->audit($r, 'coupon.toggled', $s->id, $c->code);

        return back()->with('message', 'Coupon '.$c->code.' '.($c->active ? 'deactivated' : 'activated').'.');
    }

    public function couponDelete(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $c = DB::table('coupons')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($c, 404);
        DB::table('coupons')->where('id', $id)->delete();
        $this->audit($r, 'coupon.deleted', $s->id, $c->code);

        return back()->with('message', 'Coupon '.$c->code.' deleted. Existing orders keep their discount.');
    }

    public function productImport(Request $r)
    {
        $s = $this->merchant($r);
        $v = $r->validate(['csv' => 'required|file|mimes:csv,txt|max:1024', 'update' => 'nullable|boolean']);
        $fh = fopen($r->file('csv')->getRealPath(), 'r');
        if (! $fh) {
            return back()->withErrors(['csv' => 'Could not read the file.']);
        }$added = 0;
        $updated = 0;
        $digital = 0;
        $line = 0;
        $slots = 20 - DB::table('products')->where('store_id', $s->id)->whereNull('parent_id')->count();
        $updateMode = $r->boolean('update');
        $existing = $updateMode ? DB::table('products')->where('store_id', $s->id)->whereNull('parent_id')->get(['id', 'name', 'type'])->keyBy(fn ($p) => mb_strtolower($p->name)) : collect();
        $skipped = [];
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            $cells = array_map(fn ($c) => trim((string) $c), $row);
            if ($line === 1 && mb_strtolower(str_replace("\xEF\xBB\xBF", '', (string) ($cells[0] ?? ''))) === 'name') {
                continue;
            }if (implode('', $cells) === '') {
                continue;
            }if ($line > 101) {
                $skipped[] = 'File exceeds 100 product rows';
                break;
            }$name = str_replace("\xEF\xBB\xBF", '', (string) ($cells[0] ?? ''));
            $type = strtolower($cells[1] ?? '') ?: 'physical';
            $priceRaw = $cells[2] ?? '';
            $stockRaw = $cells[3] ?? '';
            $desc = mb_substr(trim((string) ($cells[4] ?? '')), 0, 200);
            $cat = mb_substr(trim((string) ($cells[5] ?? '')), 0, 30);
            $weightRaw = $cells[6] ?? '';
            $weight = null;
            $err = null;
            $cents = null;
            $stock = null;
            if (mb_strlen($name) < 2 || mb_strlen($name) > 24) {
                $err = 'name must be 2-24 characters';
            } elseif (! in_array($type, ['physical', 'digital'], true)) {
                $err = 'type must be physical or digital';
            } else {
                $price = preg_match('/^\d{1,7}(\.\d{1,4})?$/', str_replace([',', ' '], '', $priceRaw)) ? (float) str_replace([',', ' '], '', $priceRaw) : null;
                if ($price === null || $price <= 0) {
                    $err = 'price must be a positive amount (e.g. 25.00)';
                } else {
                    $cents = (int) round($price * 100);
                    if ($cents < 1 || $cents > 1000000000) {
                        $err = 'price out of range';
                        $cents = null;
                    }
                }
                if ($err === null && $type === 'physical') {
                    if (! preg_match('/^\d+$/', $stockRaw)) {
                        $err = 'physical rows need a whole-number stock';
                    } else {
                        $stock = (int) $stockRaw;
                        if ($stock > 1000000) {
                            $err = 'stock too large';
                            $stock = null;
                        }
                    }
                }
            }
            if ($err === null && $weightRaw !== '') {
                if (! preg_match('/^\d+$/', $weightRaw)) {
                    $err = 'weight must be a whole number (grams)';
                } elseif ((int) $weightRaw > 10000000) {
                    $err = 'weight too large';
                } else {
                    $weight = (int) $weightRaw;
                }
            }
            if ($err !== null) {
                $skipped[] = 'Line '.$line.': '.$err;

                continue;
            }
            $match = $updateMode ? $existing->get(mb_strtolower($name)) : null;
            if ($match) {
                $upd = ['price' => $cents, 'updated_at' => now()];
                if ($match->type === 'physical' && $type === 'physical') {
                    $upd['stock'] = $stock;
                    $upd['weight'] = $weight;
                }
                if ($desc !== '') {
                    $upd['description'] = $desc;
                }
                if ($cat !== '') {
                    $upd['category'] = $cat;
                }
                DB::table('products')->where('id', $match->id)->update($upd);
                $updated++;

                continue;
            }
            if ($added >= $slots) {
                $skipped[] = 'Line '.$line.': skipped — 20-product limit reached';

                continue;
            }
            DB::table('products')->insert(['store_id' => $s->id, 'name' => $name, 'description' => $desc !== '' ? $desc : null, 'category' => $cat !== '' ? $cat : null, 'type' => $type, 'price' => $cents, 'stock' => $type === 'physical' ? $stock : null, 'weight' => $type === 'physical' ? $weight : null, 'file_path' => null, 'active' => $type === 'physical' ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
            $added++;
            if ($type === 'digital') {
                $digital++;
            }
        }fclose($fh);
        $this->audit($r, 'product.imported', $s->id);
        $msg = $added.' product(s) imported'.($updated ? ', '.$updated.' existing product(s) updated' : '').($digital ? ' — '.$digital.' digital item(s) imported hidden; upload their files via Edit before making them visible' : '').'.';
        if ($skipped) {
            $msg .= ' Skipped: '.implode('; ', array_slice($skipped, 0, 8)).(count($skipped) > 8 ? ' …and '.(count($skipped) - 8).' more' : '');
        }

        return back()->with('message', $msg);
    }

    public function productTemplate(Request $r)
    {
        $this->merchant($r);

        return response("name,type,price,stock,description,category,weight\nSample mug,physical,25.00,10,Ceramic mug 350ml,Kitchen,350\nE-guide,digital,9.99,,Step-by-step ebook (PDF),Guides,\n", 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="products-template.csv"']);
    }

    public function productUpdate(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $p = DB::table('products')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($p, 404);
        $v = $r->validate(['name' => 'required|string|min:2|max:24', 'description' => 'nullable|string|max:200', 'category' => 'nullable|string|max:30', 'price' => 'required|regex:/^\d{1,7}(\.\d{1,2})?$/', 'stock' => 'nullable|integer|min:0|max:1000000', 'weight' => 'nullable|integer|min:0|max:10000000', 'photos' => 'nullable|array|max:4', 'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120', 'file' => 'nullable|file|max:10240', 'active' => 'required|boolean', 'remove_image' => 'nullable|boolean', 'remove_file' => 'nullable|boolean', 'featured' => 'nullable|boolean']);
        $cents = (int) round(((float) $v['price']) * 100);
        if ($cents < 1) {
            return back()->withErrors(['price' => 'Enter a price above zero.'])->withInput();
        }$removingFile = $p->type === 'digital' && $r->boolean('remove_file') && ! $r->hasFile('file');
        if ($p->type === 'physical' && ! isset($v['stock'])) {
            return back()->withErrors(['stock' => 'Enter physical stock.']);
        }if ($p->type === 'digital' && $v['active'] && ! $r->hasFile('file') && ! $removingFile && ! $p->file_path) {
            return back()->withErrors(['active' => 'A visible digital product needs a file on record. Upload one or hide the product first.']);
        }$upd = ['name' => $v['name'], 'price' => $cents, 'stock' => $p->type === 'physical' ? $v['stock'] : null, 'weight' => $p->type === 'physical' ? ($v['weight'] ?? null) : null, 'active' => $removingFile ? 0 : $v['active'], 'updated_at' => now()];
        if ($r->has('description')) {
            $upd['description'] = $v['description'] ?? null;
        }if ($r->has('category')) {
            $upd['category'] = $v['category'] ?? null;
        }if ($r->has('featured')) {
            $upd['featured'] = $r->boolean('featured') ? 1 : 0;
        }
        if ($r->hasFile('photos')) {
            $this->deleteProductImages($p);
            [$upd['image_path'], $upd['gallery']] = $this->storePhotos($r, $s->id);
        } elseif ($r->boolean('remove_image')) {
            $this->deleteProductImages($p);
            $upd['image_path'] = null;
            $upd['gallery'] = null;
        }if ($p->type === 'digital' && $r->hasFile('file')) {
            $path = $r->file('file')->store('digital/'.$s->id, 'local');
            $scanner = new MalwareScanner;
            $scan = $scanner->scan(Storage::disk('local')->path($path), $r->file('file')->getClientOriginalName());
            if ($scan['status'] === 'infected' || ($scan['status'] === 'unavailable' && $scanner->mode() === 'strict')) {
                Storage::disk('local')->delete($path);

                return back()->withErrors(['file' => $scan['status'] === 'infected' ? 'Upload rejected by malware scanning: '.$scan['detail'].'.' : 'File upload is unavailable: malware scanning is required but no scanner is configured. Contact the platform administrator.'])->withInput();
            }$upd['file_path'] = $path;
        } elseif ($removingFile) {
            $upd['file_path'] = null;
        }DB::table('products')->where('store_id', $s->id)->where('id', $id)->update($upd);
        $this->audit($r, 'product.updated', $s->id, (string) $id);

        return back()->with('message', 'Product updated.');
    }

    public function variantCreate(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $p = DB::table('products')->where('store_id', $s->id)->where('id', $id)->whereNull('parent_id')->first();
        abort_unless($p && $p->type === 'physical', 404);
        $v = $r->validate(['name' => 'required|string|min:2|max:24', 'description' => 'nullable|string|max:200', 'price' => 'nullable|regex:/^\d{1,7}(\.\d{1,2})?$/', 'stock' => 'required|integer|min:0|max:1000000', 'weight' => 'nullable|integer|min:0|max:10000000']);
        $cents = isset($v['price']) && $v['price'] !== '' ? (int) round(((float) $v['price']) * 100) : (int) $p->price;
        if ($cents < 1) {
            return back()->withErrors(['price' => 'Enter a price above zero, or leave it blank to use the base price.'])->withInput();
        }DB::table('products')->insert(['store_id' => $s->id, 'parent_id' => $p->id, 'name' => $v['name'], 'description' => $v['description'] ?? null, 'type' => 'physical', 'price' => $cents, 'stock' => $v['stock'], 'weight' => $v['weight'] ?? null, 'file_path' => null, 'image_path' => null, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'product.variant_created', $s->id, (string) $id);

        return back()->with('message', 'Variant "'.$v['name'].'" added to '.$p->name.'. Customers see it as '.$p->name.' — '.$v['name'].'.');
    }

    public function productDelete(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $p = DB::table('products')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($p, 404);
        DB::table('products')->where('store_id', $s->id)->where('id', $id)->delete();
        $this->audit($r, 'product.deleted', $s->id, (string) $id);

        return back()->with('message', 'Product deleted.');
    }

    public function productDuplicate(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $p = DB::table('products')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($p, 404);
        if ($p->parent_id === null && DB::table('products')->where('store_id', $s->id)->whereNull('parent_id')->count() >= 20) {
            return back()->withErrors(['name' => 'You have reached the 20-product limit. Delete a product before duplicating.']);
        }$copyName = mb_substr($p->name.' (copy)', 0, 24);
        $newId = DB::table('products')->insertGetId(['store_id' => $s->id, 'parent_id' => $p->parent_id, 'name' => $copyName, 'description' => $p->description, 'category' => $p->category, 'type' => $p->type, 'price' => $p->price, 'stock' => $p->stock, 'file_path' => null, 'image_path' => null, 'active' => $p->type === 'digital' ? 0 : $p->active, 'featured' => $p->featured, 'created_at' => now(), 'updated_at' => now()]);
        if ($p->parent_id === null) {
            foreach (DB::table('products')->where('store_id', $s->id)->where('parent_id', $p->id)->get() as $v) {
                DB::table('products')->insert(['store_id' => $s->id, 'parent_id' => $newId, 'name' => $v->name, 'description' => $v->description, 'type' => $v->type, 'price' => $v->price, 'stock' => $v->stock, 'file_path' => null, 'image_path' => null, 'active' => $v->active, 'featured' => $v->featured, 'created_at' => now(), 'updated_at' => now()]);
            }
        }$this->audit($r, 'product.duplicated', $s->id, (string) $id);

        return back()->with('message', 'Duplicated as "'.$copyName.'". Images and digital files are not copied — re-upload them via Edit.')->with('duplicate_id', $newId);
    }

    // Stores up to 4 product photos: first becomes the cover (image_path), the
    // rest go to the gallery JSON column. Returns [cover_path, gallery_json].
    private function storePhotos(Request $r, int $storeId): array
    {
        if (! $r->hasFile('photos')) {
            return [null, null];
        }$paths = [];
        foreach (array_slice($r->file('photos'), 0, 4) as $f) {
            $paths[] = $f->store('products/'.$storeId, 'public');
        }

        return [$paths[0] ?? null, count($paths) > 1 ? json_encode(array_slice($paths, 1), JSON_THROW_ON_ERROR) : null];
    }

    private function deleteProductImages(object $p): void
    {
        $paths = array_filter(array_merge([$p->image_path ?? null], json_decode((string) ($p->gallery ?? ''), true) ?: []));
        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }
    }

    public function settings(Request $r)
    {
        $s = $this->merchant($r);
        $r->merge(['whatsapp_number' => Storefront::digits((string) $r->input('whatsapp_number')) ?: null]);
        $v = $r->validate(['pickup_instructions' => 'nullable|string|max:500', 'delivery_fee' => 'required|integer|min:0|max:1000000000', 'free_shipping_over' => 'nullable|integer|min:0|max:1000000000', 'whatsapp_template' => 'nullable|string|max:80|regex:/^[a-z0-9_]+$/', 'whatsapp_number' => 'nullable|digits_between:6,20', 'state' => 'nullable|string|max:60', 'ship_states' => 'nullable|array', 'ship_states.*' => 'string|max:60', 'zone_fees' => 'nullable|array', 'zone_fees.*' => 'nullable|integer|min:0|max:1000000000', 'address' => 'nullable|string|max:500', 'storefront_color' => ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'], 'sendbox_enabled' => 'nullable|boolean', 'sendbox_key' => ['nullable', 'string', 'max:255'], 'ads_enabled' => 'nullable|boolean', 'festive_enabled' => 'sometimes|boolean'], ['storefront_color.regex' => 'Choose a valid storefront colour (for example #0f5a43).']);
        $stateRaw = trim((string) ($v['state'] ?? ''));
        $state = $stateRaw === '' ? null : Shipping::normalize($stateRaw);
        if ($stateRaw !== '' && $state === null) {
            return back()->withErrors(['state' => 'Choose your state from the list.'])->withInput();
        }
        $ship = [];
        foreach ((array) ($v['ship_states'] ?? []) as $shipRaw) {
            $normalized = Shipping::normalize((string) $shipRaw);
            if ($normalized === null) {
                return back()->withErrors(['ship_states' => 'Choose ship-to states from the list.'])->withInput();
            }
            if ($state !== null && $normalized !== $state) {
                $ship[] = $normalized;
            }
        }
        $ship = array_values(array_unique($ship));
        sort($ship);
        $zones = [];
        foreach ((array) ($v['zone_fees'] ?? []) as $zoneState => $zoneFee) {
            $zoneName = Shipping::normalize((string) $zoneState);
            if ($zoneName === null) {
                return back()->withErrors(['zone_fees' => 'Delivery fee states must come from the state list.'])->withInput();
            }
            if ($zoneFee !== null && $zoneFee !== '') {
                $zones[$zoneName] = (int) $zoneFee;
            }
        }
        $sendboxKey = trim((string) ($v['sendbox_key'] ?? ''));
        if ($sendboxKey !== '' && ! Sendbox::keyAllowed($sendboxKey)) {
            return back()->withErrors(['sendbox_key' => 'Enter your Sendbox access token from developers.sendbox.co. Sandbox-test it against the staging URL before enabling quotes.'])->withInput($r->except('sendbox_key'));
        }
        $upd = ['pickup_instructions' => $v['pickup_instructions'] ?? null, 'delivery_fee' => $v['delivery_fee'], 'free_shipping_over' => ($v['free_shipping_over'] ?? 0) > 0 ? (int) $v['free_shipping_over'] : null, 'whatsapp_template' => $v['whatsapp_template'] ?? null, 'whatsapp_number' => $v['whatsapp_number'] ?? null, 'state' => $state, 'ship_states' => $state !== null ? json_encode($ship, JSON_THROW_ON_ERROR) : null, 'sendbox_enabled' => (bool) ($v['sendbox_enabled'] ?? false), 'ads_enabled' => (bool) ($v['ads_enabled'] ?? false), 'delivery_fees' => $zones === [] ? null : json_encode($zones, JSON_THROW_ON_ERROR), 'updated_at' => now()];
        if ($r->exists('festive_enabled')) {
            $upd['festive_enabled'] = (bool) $v['festive_enabled'];
        }
        // Preserve address/colour for older clients that only post the
        // fulfilment fields above.
        if ($r->exists('address')) {
            $address = trim((string) ($v['address'] ?? ''));
            $upd['address'] = $address === '' ? null : $address;
        }
        if ($r->exists('storefront_color') && trim((string) ($v['storefront_color'] ?? '')) !== '') {
            $upd['storefront_color'] = StorefrontTheme::normalize((string) $v['storefront_color']) ?? StorefrontTheme::DEFAULT;
        }
        if ($r->exists('sendbox_key') && trim((string) ($v['sendbox_key'] ?? '')) !== '') {
            $upd['sendbox_key'] = $sendboxKey;
        }
        DB::table('stores')->where('id', $s->id)->update($upd);
        $this->audit($r, 'store.settings', $s->id);

        return back()->with('message', $state === null ? 'Settings saved. Delivery state not set — delivery orders are accepted from every state until you choose yours.' : 'Settings saved. Delivery orders are accepted from '.implode(', ', array_merge([$state], $ship)).'.');
    }

    // Superadmin can add or replace the Korapay key after first-run setup
    // without editing .env by hand (shared hosting friendly).
    public function saveKorapay(Request $r, EnvFile $env)
    {
        $this->admin($r);
        $key = trim((string) $r->input('korapay_key'));
        if ($key === '' || ! Korapay::keyAllowed($key)) {
            return back()->withErrors(['korapay_key' => 'A Korapay LIVE secret key must start with sk_live_ (sk_test_ keys only work when APP_ENV=local).'])->withInput($r->except('korapay_key'));
        }
        try {
            $env->set(['KORAPAY_SECRET_KEY' => $key]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['korapay_key' => 'Could not write the .env file ('.$e->getMessage().'). The Korapay key was not saved.'])->withInput($r->except('korapay_key'));
        }
        Artisan::call('config:clear');
        $this->audit($r, 'platform.korapay_key_updated');

        return back()->with('message', 'Korapay verification key saved. New KYB/KYC checks use it immediately.');
    }

    public function storeApproveVerification(Request $r, int $id)
    {
        $this->admin($r);
        $store = DB::table('stores')->where('id', $id)->first();
        abort_unless($store, 404);
        if (($store->verification_status ?? '') === 'verified') {
            return back()->with('message', 'Store verification is already approved.');
        }
        if (! $store->verification_type) {
            return back()->withErrors(['verification' => 'The merchant has not submitted business or identity details yet.']);
        }
        DB::table('stores')->where('id', $id)->update([
            'verification_status' => 'verified',
            'verification_message' => 'Approved manually by platform administrator '.now()->toDateTimeString().'.',
            'verification_checked_at' => now(),
            'onboarded_at' => $store->onboarded_at ?: now(),
            'updated_at' => now(),
        ]);
        $this->audit($r, 'store.verification_approved', $id);

        return back()->with('message', 'Store verification marked as verified.');
    }

    public function orderShow(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o, 404);
        $items = OrderItems::for($o);

        return view('order', ['o' => $o, 's' => $s, 'items' => $items, 'physical' => collect($items)->contains(fn ($i) => $i['type'] === 'physical'), 'isAdmin' => false]);
    }

    public function adminHealth(Request $r)
    {
        $this->admin($r);

        $h = Health::snapshot();

        return view('admin-health', ['h' => $h, 'issues' => Health::issues($h)]);
    }

    public function adminOrders(Request $r)
    {
        $this->admin($r);
        $q = DB::table('store_orders')->join('stores', 'stores.id', '=', 'store_orders.store_id')->select('store_orders.id', 'store_orders.reference', 'store_orders.phone', 'store_orders.payment_status', 'store_orders.fulfillment_status', 'store_orders.amount', 'store_orders.commission_amount', 'store_orders.commission_bps', 'store_orders.currency', 'store_orders.created_at', 'stores.name as store_name');
        $term = mb_substr(trim((string) $r->query('q', '')), 0, 80);
        if ($term !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
            $q->where(function ($w) use ($like) {
                $w->where('store_orders.reference', 'like', $like)->orWhere('store_orders.phone', 'like', $like)->orWhere('stores.name', 'like', $like);
            });
        }$payment = (string) $r->query('payment', '');
        if ($r->query('stale')) {
            $q->where('store_orders.payment_status', 'pending')->where('store_orders.created_at', '<', now()->subDay());
        }if (in_array($payment, ['pending', 'paid', 'disputed', 'refunded', 'cancelled', 'refund_due'], true)) {
            $q->where('store_orders.payment_status', $payment);
        }$fulfillment = (string) $r->query('fulfillment', '');
        if (in_array($fulfillment, ['new', 'packing', 'ready', 'dispatched', 'fulfilled'], true)) {
            $q->where('store_orders.fulfillment_status', $fulfillment);
        }

        return view('admin-orders', ['orders' => $q->orderByDesc('store_orders.id')->paginate(25)->withQueryString(), 'q' => $term, 'payment' => $payment, 'fulfillment' => $fulfillment, 'stale' => (bool) $r->query('stale'), 'staleCount' => DB::table('store_orders')->where('payment_status', 'pending')->where('created_at', '<', now()->subDay())->count()]);
    }

    // CSV export of orders for accounting. Merchant export is scoped to their
    // store; the admin export covers every store and adds a store column.
    public function orderExport(Request $r)
    {
        $s = $this->merchant($r);
        $orders = DB::table('store_orders')->where('store_id', $s->id)->orderBy('id')->get();

        return $this->ordersCsv($orders, 'orders-'.$s->id.'.csv', false);
    }

    public function adminOrderExport(Request $r)
    {
        $this->admin($r);
        $orders = DB::table('store_orders')->join('stores', 'stores.id', '=', 'store_orders.store_id')
            ->select('store_orders.*', 'stores.name as store_name')->orderBy('store_orders.id')->get();

        return $this->ordersCsv($orders, 'all-orders.csv', true);
    }

    private function ordersCsv($orders, string $filename, bool $withStore)
    {
        // Same money definitions as Reporting/screens: amount is gross,
        // discount/shipping_rate are the embedded components, commission is
        // the snapshotted platform fee and merchant_net = amount − commission.
        $headers = ['reference', 'created_at', 'customer_phone', 'email', 'method', 'address', 'delivery_state', 'items', 'item_subtotal', 'discount', 'coupon_code', 'shipping_rate', 'shipping_carrier', 'shipping_quoted', 'amount', 'currency', 'commission_bps', 'commission_amount', 'merchant_net', 'settlement_reference', 'payment_status', 'fulfillment_status'];
        if ($withStore) {
            array_unshift($headers, 'store');
        }
        $settlementRefs = DB::table('settlements')->whereIn('id', $orders->pluck('settlement_id')->filter()->all())->pluck('reference', 'id');

        return response()->streamDownload(function () use ($orders, $headers, $withStore, $settlementRefs) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($orders as $o) {
                $items = json_decode((string) $o->items, true) ?: [];
                $itemTotal = 0;
                $names = [];
                foreach ($items as $i) {
                    $qty = (int) ($i['quantity'] ?? 1);
                    $itemTotal += (int) ($i['price'] ?? 0) * $qty;
                    $names[] = ($i['name'] ?? 'Item').' x'.$qty;
                }
                $commission = (int) ($o->commission_amount ?? 0);
                $row = [$o->reference, $o->created_at, $o->phone, $o->email, $o->method, $o->address, $o->delivery_state, implode('; ', $names), number_format($itemTotal / 100, 2, '.', ''), number_format(((int) ($o->discount ?? 0)) / 100, 2, '.', ''), $o->coupon_code, $o->shipping_rate !== null ? number_format(((int) $o->shipping_rate) / 100, 2, '.', '') : '', $o->shipping_carrier, $o->shipping_quoted === null ? '' : ((int) $o->shipping_quoted === 1 ? 'quoted' : 'standard_rate'), number_format(((int) $o->amount) / 100, 2, '.', ''), $o->currency, $o->commission_bps ?? '', number_format($commission / 100, 2, '.', ''), number_format(((int) $o->amount - $commission) / 100, 2, '.', ''), $settlementRefs[$o->settlement_id ?? 0] ?? '', $o->payment_status, $o->fulfillment_status];
                if ($withStore) {
                    array_unshift($row, $o->store_name ?? '');
                }
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function orderCancel(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o, 404);
        if ($o->payment_status !== 'pending') {
            return back()->withErrors(['order' => 'Only unpaid pending orders can be cancelled — paid orders need a refund through Paystack.']);
        }
        $released = OrderCancel::pending($o, $r->user()->id, 'admin');
        if ($released === null) {
            return back()->withErrors(['order' => 'This order changed state while cancelling — refresh and try again.']);
        }

        return back()->with('message', 'Order '.$o->reference.' cancelled'.($released ? ' and stock for '.$released.' item(s) released' : '').'. If the customer pays the old checkout link later, contact support — the payment will not fulfill this order.');
    }

    // Recovery for orders whose Paystack checkout initialization exhausted its
    // 5-attempt budget: reset the counters so the worker picks the order up
    // again on the next run. Audit-logged because it re-opens a money path.
    public function orderRetryCheckout(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'pending' && ! $o->checkout_url, 404);
        DB::table('store_orders')->where('id', $o->id)->update(['checkout_attempts' => 0, 'checkout_last_attempt' => null, 'checkout_last_error' => null, 'updated_at' => now()]);
        $this->audit($r, 'order.checkout_retry', $o->store_id, (string) $o->id.': '.$o->reference);

        return back()->with('message', 'Checkout retry queued for '.$o->reference.' — the worker will try Paystack initialization again on its next run.');
    }

    public function adminOrderShow(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o, 404);
        $s = DB::table('stores')->where('id', $o->store_id)->first();
        abort_unless($s, 404);

        $items = OrderItems::for($o);

        return view('order', ['o' => $o, 's' => $s, 'items' => $items, 'physical' => collect($items)->contains(fn ($i) => $i['type'] === 'physical'), 'isAdmin' => true]);
    }

    public function orderRefund(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o, 404);
        if (! OrderTransitions::refundable($o->payment_status)) {
            return back()->withErrors(['order' => 'Only paid, disputed or late-paid orders can be marked refunded.']);
        }
        if (! OrderTransitions::refund($o, $r->user()->id, 'marked')) {
            return back()->withErrors(['order' => 'This order changed state while refunding — refresh and try again.']);
        }

        return back()->with('message', 'Order '.$o->reference.' marked refunded — downloads and WhatsApp updates are locked, and coupon usage was released. Issue the actual refund in Paystack; physical stock is not restocked automatically.');
    }

    // Honor a late payment: the charge verified after the order was cancelled
    // (refund_due). Restores it to paid so the merchant can fulfill; stock and
    // coupon usage released at cancellation are not automatically re-reserved.
    public function orderHonorLatePayment(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'refund_due' && OrderTransitions::allowed('refund_due', 'paid'), 404);
        DB::transaction(function () use ($o) {
            $cur = DB::table('store_orders')->where('id', $o->id)->lockForUpdate()->first();
            if (! $cur || ! OrderTransitions::allowed($cur->payment_status, 'paid')) {
                return;
            }$update = ['payment_status' => 'paid', 'paid_at' => $cur->paid_at ?: now(), 'updated_at' => now()];
            if (empty($cur->fulfillment_code)) {
                $cur->fulfillment_code = OrderCode::issue($cur);
                $update['fulfillment_code'] = $cur->fulfillment_code;
            }DB::table('store_orders')->where('id', $cur->id)->update($update);
            $cur->payment_status = 'paid';
            (new Commerce)->queueReceipt($cur);
            // The payment did complete — convert pending ad rewards too.
            Ad::creditRewardsForSession($cur->phone);
        });
        $this->audit($r, 'order.late_payment_honored', $o->store_id, (string) $o->id);

        return back()->with('message', 'Late payment honored — order '.$o->reference.' is paid again and a receipt was queued. Confirm stock manually: items released at cancellation are not re-reserved.');
    }

    public function orderReceiptSend(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'paid', 404);
        (new Commerce)->queueReceipt($o);
        $this->audit($r, 'order.receipt_resent', $o->store_id, (string) $o->id);

        return back()->with('message', 'Receipt queued to '.$o->phone.' — the worker sends it on the next run if the customer is inside the 24-hour window.');
    }

    public function orderLinksSend(Request $r, int $id)
    {
        $this->admin($r);
        $o = DB::table('store_orders')->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'paid', 404);
        try {
            (new Commerce)->queueLinks($o);
            $this->audit($r, 'order.links_resent', $o->store_id, (string) $o->id);

            return back()->with('message', 'Fresh download links queued to '.$o->phone.' — each link is valid for 24 hours once sent.');
        } catch (RuntimeException $e) {
            return back()->withErrors(['links' => $e->getMessage()]);
        }
    }

    public function orderStatus(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o, 404);
        $v = $r->validate(['status' => 'required|in:new,packing,ready,dispatched,fulfilled', 'code' => 'nullable|string|max:20']);
        abort_unless(OrderTransitions::fulfillable($o), 422, 'Only paid orders can be fulfilled.');
        $physical = collect(OrderItems::for($o))->contains(fn ($i) => $i['type'] === 'physical');
        if ($v['status'] === 'fulfilled' && $physical && ! OrderCode::matches($o, (string) ($v['code'] ?? ''))) {
            return back()->withErrors(['code' => 'The fulfillment code is incorrect. Ask the customer for the code emailed when the order was marked ready.'])->withInput();
        }$wasReady = $o->fulfillment_status === 'ready';
        DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->update(['fulfillment_status' => $v['status'], 'updated_at' => now()]);
        $this->audit($r, 'order.'.$v['status'], $s->id, (string) $id);
        if ($v['status'] === 'ready' && $physical && ! $wasReady) {
            OrderCode::sendReadyEmail($o);
        }
        // Automatic customer notification on customer-facing transitions:
        // WhatsApp template when the store has one configured (silently
        // skipped otherwise), and an email once the order is fulfilled.
        if (in_array($v['status'], ['ready', 'dispatched', 'fulfilled'], true)) {
            if (! empty($s->whatsapp_template)) {
                try {
                    (new Commerce)->sendTemplate($s, $o->phone, $o->reference, ucfirst($v['status']));
                } catch (\Throwable $e) {
                    logger()->warning('order_status_template_failed', ['order_id' => $o->id, 'status' => $v['status'], 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
                }
            }
            if ($v['status'] === 'fulfilled') {
                OrderCode::sendFulfilledEmail($o);
            }
        }

        return back()->with('message', 'Fulfillment status updated. Courier booking remains manual.');
    }

    public function orderTracking(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'paid', 404);
        $v = $r->validate(['tracking_url' => 'nullable|url|max:500']);
        if (isset($v['tracking_url']) && $v['tracking_url'] !== '' && ! preg_match('/^https:\/\//i', $v['tracking_url'])) {
            return back()->withErrors(['tracking_url' => 'Tracking links must start with https://'])->withInput();
        }DB::table('store_orders')->where('id', $o->id)->update(['tracking_url' => $v['tracking_url'] ?? null, 'updated_at' => now()]);
        $this->audit($r, 'order.tracking_updated', $s->id, (string) $o->id);

        return back()->with('message', 'Tracking link saved. Customers see it on the tracking page and in WhatsApp STATUS replies.');
    }

    public function orderProof(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'paid', 404);
        $v = $r->validate(['proof' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120']);
        if ($o->proof_path) {
            Storage::disk('local')->delete($o->proof_path);
        }$path = $r->file('proof')->store('order-proofs/'.$s->id.'/'.$o->id, 'local');
        DB::table('store_orders')->where('id', $o->id)->update(['proof_path' => $path, 'updated_at' => now()]);
        $this->audit($r, 'order.proof_uploaded', $s->id, (string) $o->id);

        return back()->with('message', 'Delivery proof photo uploaded. The customer can view it on the tracking page.');
    }

    public function orderNotify(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'paid', 404);
        try {
            (new Commerce)->sendTemplate($s, $o->phone, $o->reference, ucfirst($o->fulfillment_status));
            $this->audit($r, 'order.whatsapp_update', $s->id, (string) $o->id);

            return back()->with('message', 'WhatsApp update sent to '.$o->phone.'.');
        } catch (\Throwable $e) {
            logger()->warning('order_template_failed', ['order_id' => $o->id, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['notify' => 'WhatsApp update failed: '.mb_substr($e->getMessage(), 0, 200)]);
        }
    }

    public function resendCode(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o, 404);
        abort_unless($o->payment_status === 'paid', 422, 'Fulfillment codes are only sent for paid orders.');
        abort_unless(collect(OrderItems::for($o))->contains(fn ($i) => $i['type'] === 'physical'), 422, 'This order has no physical items.');
        OrderCode::sendReadyEmail($o);
        $this->audit($r, 'order.code_emailed', $s->id, (string) $id);

        return back()->with('message', 'Fulfillment code emailed to '.$o->email.'.');
    }

    // Merchant-triggered resend of the Paystack checkout link over WhatsApp.
    // If the worker hasn't initialized checkout yet, do it inline so the link
    // is guaranteed to exist before we message the customer.
    public function orderPaymentLink(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $o = DB::table('store_orders')->where('store_id', $s->id)->where('id', $id)->first();
        abort_unless($o && $o->payment_status === 'pending', 404);
        $url = $o->checkout_url;
        if (! $url) {
            try {
                $key = Paystack::key(config('services.paystack.platform_key'));
                $data = Paystack::request($key, 'POST', '/transaction/initialize', ['email' => $o->email, 'amount' => $o->amount, 'currency' => $o->currency, 'reference' => $o->reference, 'callback_url' => url('/checkout/return')]);
                $url = Paystack::checkoutUrl($data, $o->reference);
                DB::table('store_orders')->where('id', $o->id)->whereNull('checkout_url')->where('payment_status', 'pending')->update(['checkout_url' => $url, 'updated_at' => now()]);
            } catch (\Throwable $e) {
                $detail = $e instanceof RequestException && $e->response ? $e->response->status().' '.mb_substr((string) $e->response->body(), 0, 300) : mb_substr($e->getMessage(), 0, 300);
                logger()->warning('checkout_manual_init_failed', ['reference' => $o->reference, 'error' => get_class($e), 'detail' => $detail]);

                return back()->withErrors(['payment_link' => 'Could not create a Paystack checkout link: '.mb_substr($detail, 0, 200)]);
            }
        }DB::table('outbound_messages')->insert(['store_id' => $s->id, 'phone' => $o->phone, 'payload' => json_encode(['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => 'Pay via Paystack: '.$url."\nOrder ".$o->reference.'. Payment must be verified before fulfillment.'], 'action' => ['buttons' => [['type' => 'reply', 'reply' => ['id' => 'status', 'title' => 'Check status']]]]]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($r, 'order.payment_link_sent', $s->id, (string) $o->id);

        return back()->with('message', 'Payment link queued for '.$o->phone.' on WhatsApp.');
    }
}
