<?php

namespace App\Services;

use App\Models\User;

// Merchant setup progress across activation, store profile, verification
// and billing. Each step carries its state, the next action and who owns it
// (the merchant or the platform team) so pending reviews read as "waiting on
// SabiCart", not as something the merchant must fix.
class SetupProgress
{
    // Returns steps in order: key, label, state, detail, owner, href.
    // state: done | current | waiting | attention | todo
    public static function steps(User $user, ?object $store): array
    {
        $steps = [];

        $activated = (bool) $user->activated_at;
        $steps[] = [
            'key' => 'activation',
            'label' => 'Activate account',
            'state' => $activated ? 'done' : 'current',
            'detail' => $activated
                ? 'Account activated'.($user->activated_at ? ' '.$user->activated_at : '').'.'
                : 'Enter the 6-digit code sent to your email'.($user->phone ? ' and WhatsApp' : '').' on the activation page.',
            'owner' => $activated ? null : 'you',
            'href' => $activated ? null : '/activate',
        ];

        if (! $store) {
            return $steps;
        }

        $profileDone = ! empty($store->address) && ! empty($store->state);
        $steps[] = [
            'key' => 'profile',
            'label' => 'Store profile',
            'state' => ! $activated ? 'todo' : ($profileDone ? 'done' : 'current'),
            'detail' => $profileDone
                ? 'Address, delivery regions and storefront colour saved.'
                : 'Add your store address, ship-to states and storefront colour.',
            'owner' => ! $activated || $profileDone ? null : 'you',
            'href' => ! $activated ? null : ($profileDone ? null : '/merchant/onboarding'),
        ];

        $vStatus = $store->verification_status ?: 'unverified';
        [$vState, $vDetail, $vOwner] = match ($vStatus) {
            'verified' => ['done', 'Business or identity verified with Korapay.', null],
            'pending' => ['waiting', 'Submitted — the platform team is reviewing it. You can keep selling; the Verified badge appears after approval.', 'platform'],
            'failed' => ['attention', 'Verification failed: '.($store->verification_message ?: 'please check your details and retry.'), 'you'],
            default => ['current', 'Verify your business (CAC/KYB) or identity (BVN/KYC) with Korapay.', 'you'],
        };
        $steps[] = [
            'key' => 'verification',
            'label' => 'Verification',
            'state' => ! $activated ? 'todo' : $vState,
            'detail' => $vDetail,
            'owner' => ! $activated ? null : $vOwner,
            'href' => ! $activated || $vState === 'done' || $vState === 'waiting' ? null : '/merchant/onboarding',
        ];

        $billingActive = Billing::active($store);
        $billingLabel = Billing::pinActive($store) ? 'free-access PIN' : (Billing::onCommission($store) ? '3% per-order plan' : 'Subscription plan');
        $steps[] = [
            'key' => 'billing',
            'label' => 'Billing',
            'state' => ! $activated ? 'todo' : ($billingActive ? 'done' : 'current'),
            'detail' => $billingActive
                ? 'Selling on the '.$billingLabel.'.'
                : 'Choose the 3% per-order commission plan (no upfront cost) or subscribe to a plan to unlock selling.',
            'owner' => ! $activated || $billingActive ? null : 'you',
            'href' => ! $activated || $billingActive ? null : '/merchant/subscription',
        ];

        return $steps;
    }

    // True while any step is not done — used to decide whether to show the
    // tracker at all.
    public static function incomplete(array $steps): bool
    {
        foreach ($steps as $s) {
            if ($s['state'] !== 'done') {
                return true;
            }
        }

        return false;
    }
}
