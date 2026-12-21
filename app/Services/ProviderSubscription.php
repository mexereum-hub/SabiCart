<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Reconciles the local subscription-cancellation intent with Paystack. The
// disable call and the local flag are deliberately separate: intent is
// recorded first, the provider call second, and syncCancel() closes the gap
// whenever the HTTP outcome was uncertain (timeout) or never attempted
// (admin force-cancel, provider code added later).
class ProviderSubscription
{
    // Paystack subscription statuses that mean renewals are already stopped.
    private const STOPPED = ['non-renewing', 'disabled', 'completed', 'cancelled'];

    // Remote subscription status string, or null when it cannot be determined
    // (no code, API unreachable, unknown payload).
    public static function remoteStatus(object $sub): ?string
    {
        $code = $sub->provider_subscription ?? null;
        if (! $code) {
            return null;
        }
        try {
            $key = Paystack::key(config('services.paystack.platform_key'));
            $remote = Paystack::request($key, 'GET', '/subscription/'.rawurlencode($code));

            return isset($remote['status']) && is_string($remote['status']) ? $remote['status'] : null;
        } catch (\Throwable $e) {
            Log::warning('subscription_status_check_failed', ['subscription_id' => $sub->id ?? null, 'error' => get_class($e)]);

            return null;
        }
    }

    // Ask Paystack to stop renewals. Returns:
    //   confirmed — provider accepted the disable
    //   unknown   — request may or may not have landed (timeout/connection)
    //   failed    — provider rejected it
    //   no_code   — no provider subscription is linked; nothing to call
    public static function disable(object $sub): string
    {
        $code = $sub->provider_subscription ?? null;
        if (! $code) {
            return 'no_code';
        }
        try {
            $key = Paystack::key(config('services.paystack.platform_key'));
            $remote = Paystack::request($key, 'GET', '/subscription/'.rawurlencode($code));
            $token = $remote['email_token'] ?? null;
            if (! $token) {
                // Already non-renewing subscriptions may not return a token;
                // treat a stopped remote status as confirmed instead.
                $status = $remote['status'] ?? null;

                return in_array($status, self::STOPPED, true) ? 'confirmed' : 'failed';
            }
            Paystack::request($key, 'POST', '/subscription/disable', ['code' => $code, 'token' => $token]);

            return 'confirmed';
        } catch (ConnectionException $e) {
            return 'unknown';
        } catch (\Throwable $e) {
            Log::warning('subscription_disable_failed', ['subscription_id' => $sub->id ?? null, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);

            return 'failed';
        }
    }

    // Compare the recorded cancel intent with provider truth and persist the
    // outcome. Safe to call repeatedly — it only writes when state changes.
    // Returns the resulting provider_cancel_state.
    public static function syncCancel(object $sub): string
    {
        $state = $sub->provider_cancel_state ?? null;
        if (! in_array($state, ['pending', 'unknown', 'failed'], true)) {
            return (string) $state;
        }
        $remote = self::remoteStatus($sub);
        if ($remote === null) {
            // Unreachable — keep the intent open so a later sync retries.
            return 'unknown';
        }
        if (in_array($remote, self::STOPPED, true)) {
            $update = ['provider_cancel_state' => 'confirmed', 'updated_at' => now()];
            if (! $sub->cancel_at_period_end && ($sub->status ?? '') === 'active') {
                $update['cancel_at_period_end'] = 1;
            }
            DB::table('subscriptions')->where('id', $sub->id)->update($update);

            return 'confirmed';
        }
        // Provider still reports the subscription as billing.
        if ($state !== 'pending') {
            DB::table('subscriptions')->where('id', $sub->id)->update(['provider_cancel_state' => 'pending', 'updated_at' => now()]);
        }

        return 'pending';
    }
}
