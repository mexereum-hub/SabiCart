<?php

namespace App\Http\Controllers;

use App\Services\Ad;
use App\Services\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Merchant advertising platform. Merchants prepay a fee (min ₦2500/week) to
// run ads. Ads appear on other merchants' dashboards and, for opted-in
// WhatsApp shoppers, as sponsored chat messages. Shoppers earn a % of the ad
// fee as shipping credit after tapping "View offer" and completing a paid
// order; the credit redeems automatically against delivery on their next
// order.
class AdController extends Controller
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
        DB::table('audit_logs')->insert([
            'actor_id' => $r->user()->id, 'store_id' => $store, 'action' => $action,
            'target' => $target, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Merchant ad dashboard: list own ads and create new ones.
    public function index(Request $r)
    {
        $s = $this->merchant($r);
        $ads = DB::table('ads')->where('merchant_id', $r->user()->id)->orderByDesc('id')->get();

        return view('merchant.ads', [
            'store' => $s,
            'ads' => $ads,
            'adsEnabled' => (bool) ($s->ads_enabled ?? false),
            'minFee' => Ad::formatNaira(Ad::MIN_FEE_KOBO),
        ]);
    }

    // Create a new ad campaign (draft, pending admin approval).
    public function create(Request $r)
    {
        $s = $this->merchant($r);
        $v = $r->validate([
            'title' => 'required|string|max:120',
            'body' => 'nullable|string|max:500',
            'destination_url' => 'required|url|max:500',
            'image_url' => 'nullable|url|max:500',
            'fee' => 'required|integer|min:'.(Ad::MIN_FEE_KOBO / 100),
            'duration_days' => 'nullable|integer|min:1|max:365',
            'reward_per_click' => 'nullable|integer|min:0|max:1000000',
            'reward_budget' => 'nullable|integer|min:0|max:100000000',
        ]);
        // The form collects naira; the campaign stores kobo.
        $v['fee_kobo'] = $v['fee'] * 100;
        // Fixed NGN reward per qualified tap; blank keeps the legacy
        // percent-of-fee rule for backwards compatibility.
        if (($v['reward_per_click'] ?? null) !== null) {
            $v['reward_per_click_kobo'] = (int) $v['reward_per_click'] * 100;
        }
        if (($v['reward_budget'] ?? null) !== null && (int) $v['reward_budget'] > 0) {
            $v['reward_budget_kobo'] = (int) $v['reward_budget'] * 100;
        }
        unset($v['reward_per_click'], $v['reward_budget']);

        try {
            $result = Ad::create($v, $r->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['ad' => $e->getMessage()])->withInput();
        }

        $this->audit($r, 'ad.created', $s->id, (string) $result['id']);

        return back()->with('message', 'Ad campaign created as draft (₦'.number_format($result['fee_kobo'] / 100, 2).'). Pay the prepaid fee to submit it for platform review.');
    }

    // Start (or resume) Paystack checkout for the campaign fee.
    public function pay(Request $r, int $id)
    {
        $this->merchant($r);
        try {
            $url = Ad::pay($id, $r->user()->id, (string) $r->user()->email);
        } catch (RuntimeException $e) {
            return back()->withErrors(['ad' => $e->getMessage()]);
        } catch (\Throwable $e) {
            if ($e instanceof HttpExceptionInterface) {
                throw $e;
            }
            logger()->warning('ad_checkout_initialization_failed', ['ad_id' => $id, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['ad' => 'Checkout could not be started. Please try again or contact the platform administrator.']);
        }

        return redirect()->away($url);
    }

    // Paystack return URL. Verification runs through the same platform event
    // path as the real webhook, so amount/currency/reference are checked
    // server-side before the campaign is marked paid.
    public function payCallback(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $ref = (string) $r->query('reference', $r->query('trxref', ''));
        if ($ref && DB::table('ads')->where('merchant_id', $u->id)->where('payment_reference', $ref)->exists()) {
            try {
                (new Worker)->event((object) ['kind' => 'platform', 'payload' => json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]], JSON_THROW_ON_ERROR)]);
            } catch (\Throwable $e) {
                logger()->warning('ad_payment_callback_verification_failed', ['reference' => $ref, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }

        return redirect('/merchant/ads')->with('message', 'Payment received — your campaign will be submitted for review once Paystack confirms the charge.');
    }

    // Admin: record a manually verified payment (bank transfer, etc).
    public function markPaid(Request $r, int $id)
    {
        $this->admin($r);
        $v = $r->validate(['receipt' => 'required|string|max:120']);
        Ad::markPaidManual($id, $v['receipt']);
        $this->audit($r, 'ad.marked_paid', null, (string) $id.':'.$v['receipt']);

        return back()->with('message', 'Manual payment recorded — the campaign can now be approved.');
    }

    // Pause / resume own campaign.
    public function toggle(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $pause = $r->boolean('pause');
        Ad::toggle($id, $r->user()->id, $pause);
        $this->audit($r, 'ad.toggle', $s->id, (string) $id.':'.($pause ? 'paused' : 'resumed'));

        return back()->with('message', 'Ad campaign '.($pause ? 'paused' : 'resumed').'.');
    }

    // Admin: list all ads for moderation.
    public function adminIndex(Request $r)
    {
        $this->admin($r);
        $ads = DB::table('ads')->join('users', 'ads.merchant_id', '=', 'users.id')
            ->select('ads.*', 'users.name as merchant_name', 'users.email as merchant_email')
            ->orderByDesc('ads.id')->get();

        return view('admin.ads', ['ads' => $ads]);
    }

    // Admin: approve an ad.
    public function approve(Request $r, int $id)
    {
        $this->admin($r);
        try {
            Ad::moderate($id, 'approve');
        } catch (RuntimeException $e) {
            return back()->withErrors(['ad' => $e->getMessage()]);
        }
        $this->audit($r, 'ad.approved', null, (string) $id);

        return back()->with('message', 'Ad approved and is now live.');
    }

    // Admin: reject an ad.
    public function reject(Request $r, int $id)
    {
        $this->admin($r);
        $v = $r->validate(['reason' => 'nullable|string|max:255']);
        Ad::moderate($id, 'reject', $v['reason']);
        $this->audit($r, 'ad.rejected', null, (string) $id.':'.($v['reason'] ?? ''));

        return back()->with('message', 'Ad rejected.');
    }

    // Merchant: record a dashboard click and send the viewer to the offer.
    // The click row is written before the redirect so stats stay accurate
    // even when the destination is slow or blocks the request.
    public function click(Request $r, int $id)
    {
        $this->merchant($r);
        $ad = DB::table('ads')->where('id', $id)->where('status', 'active')->first();
        abort_unless($ad, 404);
        Ad::recordDashboardClick($id, (int) $r->user()->id);

        return redirect()->away($ad->destination_url);
    }

    // Merchant: view-based impression beacon — fired by the card's
    // IntersectionObserver once it is actually scrolled into view.
    public function impression(Request $r)
    {
        $s = $this->merchant($r);
        // Only merchants who actually allow ads on their dashboard can beacon.
        abort_unless($s->ads_enabled ?? false, 403);
        $v = $r->validate(['ad_id' => 'required|integer|min:1']);
        Ad::recordImpression((int) $v['ad_id'], 'merchant', (int) $r->user()->id);

        return response()->noContent();
    }

    // Merchant: hide the sponsored card for this ad for 24 hours.
    public function dismiss(Request $r, int $id)
    {
        $this->merchant($r);
        $dismissed = (array) $r->session()->get('dismissed_ads', []);
        $dismissed[(string) $id] = now()->getTimestamp();
        $r->session()->put('dismissed_ads', $dismissed);

        return back();
    }

    // Merchant: choose whether sponsored ads may appear on their dashboard.
    public function visibility(Request $r)
    {
        $s = $this->merchant($r);
        $v = $r->validate(['enabled' => 'required|boolean']);
        Ad::setMerchantAdsEnabled($s->id, $v['enabled']);
        $this->audit($r, 'ad.visibility', $s->id, $v['enabled'] ? 'on' : 'off');

        return back()->with('message', $v['enabled'] ? 'Sponsored ads will now appear on your dashboard.' : 'Sponsored ads are now hidden from your dashboard.');
    }
}
