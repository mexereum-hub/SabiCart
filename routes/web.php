<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivationController;
use App\Http\Controllers\AdController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ResetController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\WebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    return redirect(Auth::user()->role === 'superadmin' ? '/admin' : '/merchant');
});
Route::get('/privacy', fn () => view('policies.privacy'));

foreach (['terms' => 'terms', 'data-deletion' => 'data-deletion', 'payouts' => 'payouts'] as $path => $page) {
    Route::get('/'.$path, function () use ($page) {
        abort_unless(config('policies.preview'), 404);

        return view('policies.'.$page);
    });
}
Route::get('/setup', [SetupController::class, 'form']);
Route::post('/setup', [SetupController::class, 'save'])->middleware('throttle:5,1');
Route::get('/login', fn () => view('login'))->name('login')->middleware('guest');
Route::post('/login', function (Request $r) {
    $v = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
    if (! Auth::attempt(['email' => strtolower($v['email']), 'password' => $v['password'], 'enabled' => true])) {
        return back()->withErrors(['email' => 'Invalid credentials.'])->onlyInput('email');
    }$r->session()->regenerate();

    return redirect($r->user()->role === 'superadmin' ? '/admin' : '/merchant');
})->middleware(['guest', 'throttle:5,1']);
Route::get('/forgot', [ResetController::class, 'forgotForm'])->middleware('guest');
Route::post('/forgot', [ResetController::class, 'forgot'])->middleware(['guest', 'throttle:5,1']);
Route::get('/reset', [ResetController::class, 'resetForm'])->middleware('guest');
Route::post('/reset', [ResetController::class, 'reset'])->middleware(['guest', 'throttle:10,1']);
Route::post('/logout', function (Request $r) {
    Auth::logout();
    $r->session()->invalidate();
    $r->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth');
Route::middleware('auth')->group(function () {
    Route::get('/mfa', [MfaController::class, 'challenge'])->name('mfa');
    Route::post('/mfa', [MfaController::class, 'verify'])->middleware('throttle:10,1');
    Route::middleware('mfa')->group(function () {
        Route::get('/account', [AccountController::class, 'form']);
        Route::post('/account', [AccountController::class, 'change'])->middleware('throttle:5,1');
        Route::get('/account/mfa/setup', [AccountController::class, 'mfaSetup']);
        Route::post('/account/mfa/confirm', [AccountController::class, 'mfaConfirm'])->middleware('throttle:10,1');
        Route::post('/account/mfa/disable', [AccountController::class, 'mfaDisable'])->middleware('throttle:10,1');
        Route::post('/account/deletion-request', [AccountController::class, 'requestDeletion'])->middleware('throttle:5,60');
        Route::get('/admin', [DashboardController::class, 'adminHome']);
        Route::get('/admin/stores', [DashboardController::class, 'adminStores']);
        Route::get('/admin/plans', [DashboardController::class, 'adminPlans']);
        Route::get('/admin/pins', [DashboardController::class, 'adminPins']);
        Route::post('/admin/pins', [DashboardController::class, 'pinCreate']);
        Route::post('/admin/pins/{id}/status', [DashboardController::class, 'pinStatus']);
        Route::get('/admin/verification', [DashboardController::class, 'adminVerification']);
        Route::get('/admin/audit', [DashboardController::class, 'adminAudit']);
        Route::post('/admin/stores', [DashboardController::class, 'onboard']);
        Route::post('/admin/stores/{id}', [DashboardController::class, 'storeUpdate']);
        Route::post('/admin/stores/{id}/status', [DashboardController::class, 'storeStatus']);
        Route::post('/admin/stores/{id}/activation', [DashboardController::class, 'sendActivation']);
        Route::post('/admin/stores/{id}/subscription/cancel', [DashboardController::class, 'subscriptionForceCancel']);
        Route::post('/admin/stores/{id}/subscription/sync', [DashboardController::class, 'subscriptionSync']);
        Route::post('/admin/stores/{id}/subscription/comp', [DashboardController::class, 'subscriptionComp']);
        Route::post('/admin/stores/{id}/verification/approve', [DashboardController::class, 'storeApproveVerification']);
        Route::post('/admin/settings/korapay', [DashboardController::class, 'saveKorapay']);
        Route::get('/admin/ads', [AdController::class, 'adminIndex']);
        Route::post('/admin/ads/{id}/approve', [AdController::class, 'approve']);
        Route::post('/admin/ads/{id}/reject', [AdController::class, 'reject']);
        Route::post('/admin/ads/{id}/mark-paid', [AdController::class, 'markPaid']);
        Route::post('/admin/billing/{id}/verify', [DashboardController::class, 'billingVerify']);
        Route::post('/admin/billing/{id}/fail', [DashboardController::class, 'billingFail']);
        Route::post('/admin/plans', [DashboardController::class, 'planCreate']);
        Route::post('/admin/plans/{id}', [DashboardController::class, 'planUpdate']);
        Route::post('/admin/plans/{id}/status', [DashboardController::class, 'planStatus']);
        Route::post('/admin/events/{id}/retry', [DashboardController::class, 'retryEvent']);
        Route::post('/admin/messages/{id}/retry', [DashboardController::class, 'messageRetry']);
        Route::get('/admin/orders', [DashboardController::class, 'adminOrders']);
        Route::get('/admin/settlements', [DashboardController::class, 'adminSettlements']);
        Route::get('/admin/deletion-requests', [DashboardController::class, 'adminDeletionRequests']);
        Route::post('/admin/deletion-requests/{id}', [DashboardController::class, 'deletionRequestUpdate']);
        Route::get('/admin/support', [DashboardController::class, 'adminSupport']);
        Route::post('/admin/support/{id}', [DashboardController::class, 'adminSupportUpdate']);
        Route::post('/admin/support/{id}/notes', [DashboardController::class, 'adminSupportNote']);
        Route::post('/admin/settlements', [DashboardController::class, 'settlementPayout']);
        Route::post('/admin/settlements/adjustment', [DashboardController::class, 'settlementAdjust']);
        Route::post('/admin/settlements/{id}/void', [DashboardController::class, 'settlementVoid']);
        Route::post('/admin/withdrawals/{id}/pay', [DashboardController::class, 'adminWithdrawalPay']);
        Route::post('/admin/withdrawals/{id}/reject', [DashboardController::class, 'adminWithdrawalReject']);
        Route::get('/admin/orders/export', [DashboardController::class, 'adminOrderExport']);
        Route::get('/admin/orders/{id}', [DashboardController::class, 'adminOrderShow']);
        Route::get('/admin/health', [DashboardController::class, 'adminHealth']);
        Route::post('/admin/orders/{id}/cancel', [DashboardController::class, 'orderCancel']);
        Route::post('/admin/orders/{id}/retry-checkout', [DashboardController::class, 'orderRetryCheckout']);
        Route::post('/admin/orders/{id}/refund', [DashboardController::class, 'orderRefund']);
        Route::post('/admin/orders/{id}/honor', [DashboardController::class, 'orderHonorLatePayment']);
        Route::post('/admin/orders/{id}/receipt', [DashboardController::class, 'orderReceiptSend']);
        Route::post('/admin/orders/{id}/links', [DashboardController::class, 'orderLinksSend']);
        Route::get('/activate', [ActivationController::class, 'form'])->name('activate');
        Route::post('/activate', [ActivationController::class, 'verify'])->middleware('throttle:5,1');
        Route::post('/activate/resend', [ActivationController::class, 'resend'])->middleware('throttle:5,60');
        Route::middleware('activated')->group(function () {
            Route::get('/merchant/onboarding', [OnboardingController::class, 'form'])->name('onboarding');
            Route::post('/merchant/onboarding', [OnboardingController::class, 'save'])->middleware('throttle:20,1');
            Route::post('/merchant/onboarding/verification', [OnboardingController::class, 'retry'])->middleware('throttle:10,1');
            Route::middleware('onboarded')->group(function () {
                Route::get('/merchant/ads', [AdController::class, 'index'])->name('merchant.ads');
                Route::post('/merchant/ads', [AdController::class, 'create'])->middleware('throttle:10,1');
                Route::post('/merchant/ads/{id}/toggle', [AdController::class, 'toggle'])->middleware('throttle:10,1');
                Route::post('/merchant/ads/{id}/pay', [AdController::class, 'pay'])->middleware('throttle:10,1');
                Route::get('/merchant/ads/pay/callback', [AdController::class, 'payCallback'])->name('merchant.ads.pay.callback');
                Route::post('/merchant/ads/visibility', [AdController::class, 'visibility'])->middleware('throttle:10,1');
                Route::get('/merchant/ads/{id}/click', [AdController::class, 'click'])->middleware('throttle:60,1');
                Route::post('/merchant/ads/impression', [AdController::class, 'impression'])->middleware('throttle:60,1');
                Route::post('/merchant/ads/{id}/dismiss', [AdController::class, 'dismiss'])->middleware('throttle:30,1');
                Route::get('/merchant/subscription', [BillingController::class, 'show'])->name('subscription');
                Route::post('/merchant/subscription', [BillingController::class, 'start']);
                Route::post('/merchant/subscription/commission', [BillingController::class, 'commission']);
                Route::post('/merchant/subscription/pin', [BillingController::class, 'redeemPin'])->middleware('throttle:10,1');
                Route::post('/merchant/payouts/request', [DashboardController::class, 'merchantPayoutRequest'])->middleware('throttle:10,1');
                Route::post('/merchant/payouts/{id}/cancel', [DashboardController::class, 'merchantPayoutCancel'])->middleware('throttle:10,1');
                Route::get('/merchant/subscription/callback', [BillingController::class, 'callback'])->name('subscription.callback');
                Route::middleware('subscribed')->group(function () {
                    Route::get('/merchant', [DashboardController::class, 'merchantHome']);
                    Route::get('/merchant/orders', [DashboardController::class, 'merchantOrders']);
                    Route::get('/merchant/products', [DashboardController::class, 'merchantProducts']);
                    Route::get('/merchant/coupons', [DashboardController::class, 'merchantCoupons']);
                    Route::get('/merchant/analytics', [DashboardController::class, 'merchantAnalytics']);
                    Route::get('/merchant/billing', [DashboardController::class, 'merchantBilling']);
                    Route::get('/merchant/settings', [DashboardController::class, 'merchantSettings']);
                    Route::post('/merchant/products', [DashboardController::class, 'productCreate']);
                    Route::post('/merchant/products/import', [DashboardController::class, 'productImport']);
                    Route::get('/merchant/products/template', [DashboardController::class, 'productTemplate']);
                    Route::post('/merchant/coupons', [DashboardController::class, 'couponCreate']);
                    Route::post('/merchant/coupons/{id}/toggle', [DashboardController::class, 'couponToggle']);
                    Route::post('/merchant/coupons/{id}/delete', [DashboardController::class, 'couponDelete']);
                    Route::post('/merchant/products/{id}', [DashboardController::class, 'productUpdate']);
                    Route::post('/merchant/products/{id}/variants', [DashboardController::class, 'variantCreate']);
                    Route::post('/merchant/products/{id}/duplicate', [DashboardController::class, 'productDuplicate']);
                    Route::post('/merchant/products/{id}/delete', [DashboardController::class, 'productDelete']);
                    Route::post('/merchant/settings', [DashboardController::class, 'settings']);
                    Route::get('/merchant/orders/export', [DashboardController::class, 'orderExport']);
                    Route::get('/merchant/orders/{id}', [DashboardController::class, 'orderShow']);
                    Route::post('/merchant/orders/{id}/status', [DashboardController::class, 'orderStatus']);
                    Route::post('/merchant/orders/{id}/code', [DashboardController::class, 'resendCode']);
                    Route::post('/merchant/orders/{id}/notify', [DashboardController::class, 'orderNotify']);
                    Route::post('/merchant/orders/{id}/tracking', [DashboardController::class, 'orderTracking']);
                    Route::post('/merchant/orders/{id}/proof', [DashboardController::class, 'orderProof']);
                    Route::post('/merchant/orders/{id}/payment-link', [DashboardController::class, 'orderPaymentLink']);
                    Route::get('/merchant/support', [DashboardController::class, 'merchantSupport']);
                    Route::post('/merchant/support', [DashboardController::class, 'merchantSupportCreate']);
                    Route::post('/merchant/support/{id}/notes', [DashboardController::class, 'merchantSupportNote']);
                    Route::post('/merchant/subscription/cancel', [BillingController::class, 'cancel']);
                    Route::post('/merchant/subscription/cancel-status', [BillingController::class, 'cancelStatus'])->middleware('throttle:10,1');
                });
            });
        });
    });
});
Route::get('/webhooks/whatsapp', [WebhookController::class, 'verifyMeta']);
Route::post('/webhooks/whatsapp', [WebhookController::class, 'meta']);
Route::post('/webhooks/platform', [WebhookController::class, 'platform']);
Route::get('/checkout/return', [WebhookController::class, 'checkoutReturn'])->middleware('throttle:20,1');
Route::get('/track', [TrackingController::class, 'show'])->middleware('throttle:30,1');
Route::get('/track-proof/{reference}', [TrackingController::class, 'proof'])->middleware('throttle:30,1');
Route::get('/media/{path}', [WebhookController::class, 'media'])->where('path', '.*');

// Public mobile storefront. Shoppers browse and build a cart here, then hand
// off to WhatsApp for pickup/delivery, email and Paystack payment.
Route::prefix('s/{store}')->name('storefront.')->group(function () {
    Route::get('/manifest.webmanifest', [StorefrontController::class, 'manifest'])->name('manifest');
    Route::get('/sw.js', [StorefrontController::class, 'serviceWorker'])->name('sw');
    Route::get('/', [StorefrontController::class, 'index'])->name('index');
    Route::get('/p/{product}', [StorefrontController::class, 'product'])->whereNumber('product')->name('product');
    Route::get('/cart', [StorefrontController::class, 'cart'])->name('cart');
    Route::post('/cart/add', [StorefrontController::class, 'add'])->middleware('throttle:60,1')->name('cart.add');
    Route::post('/cart/update', [StorefrontController::class, 'update'])->middleware('throttle:60,1')->name('cart.update');
    Route::post('/cart/remove', [StorefrontController::class, 'remove'])->middleware('throttle:60,1')->name('cart.remove');
    Route::post('/checkout', [StorefrontController::class, 'checkout'])->middleware('throttle:20,1')->name('checkout');
});

Route::get('/download/{token}', [WebhookController::class, 'downloadForm'])->middleware('throttle:30,1');
Route::post('/download/{token}', [WebhookController::class, 'downloadVerify'])->middleware('throttle:10,1');
