<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class RenewalReminder
{
    public function run(int $days = 7): int
    {
        $milestones = [7, 3, 1];
        $sent = 0;
        $subs = DB::table('subscriptions')
            ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->join('stores', 'stores.id', '=', 'subscriptions.store_id')
            ->where('subscriptions.status', 'active')
            ->whereNotNull('subscriptions.paid_until')
            ->where('subscriptions.paid_until', '>', now())
            ->where('subscriptions.paid_until', '<=', now()->addDays($days))
            ->where('stores.status', '!=', 'suspended')
            ->select('subscriptions.id', 'subscriptions.store_id', 'subscriptions.paid_until', 'subscriptions.reminder_sent_for', 'subscriptions.reminder_stage', 'plans.name as plan_name', 'stores.name as store_name')
            ->get();
        foreach ($subs as $sub) {
            $paidUntil = Carbon::parse($sub->paid_until);
            $stage = (int) $sub->reminder_stage;
            if (! $sub->reminder_sent_for || ! Carbon::parse($sub->reminder_sent_for)->equalTo($paidUntil)) {
                $stage = 0;
            }
            if ($stage >= count($milestones)) {
                continue;
            }
            $daysLeft = (int) ceil(now()->diffInDays($paidUntil, false));
            if ($daysLeft > $milestones[$stage]) {
                continue;
            }
            $owner = DB::table('users')->where('store_id', $sub->store_id)->where('role', 'merchant')->orderBy('id')->first();
            if (! $owner) {
                continue;
            }
            $when = $paidUntil->toFormattedDateString();
            $body = "Hello {$owner->name},\n\nThis is a reminder that the SabiCart subscription for {$sub->store_name} ({$sub->plan_name}) renews on {$when} ({$daysLeft} day(s) away).\n\nTo keep your store active, sign in and choose a plan before it expires:\n".url('/merchant/subscription')."\n\nIf automatic renewal is already enabled on your Paystack subscription, no action is needed.\n\n— SabiCart";
            try {
                Mail::raw($body, fn ($m) => $m->to($owner->email)->subject('Your SabiCart subscription renews on '.$when));
            } catch (\Throwable $e) {
                Log::warning('renewal_reminder_email_failed', ['store_id' => $sub->store_id, 'error' => get_class($e)]);

                continue;
            }
            DB::table('subscriptions')->where('id', $sub->id)->update(['reminder_sent_for' => $sub->paid_until, 'reminder_stage' => $stage + 1, 'updated_at' => now()]);
            $sent++;
        }

        return $sent;
    }
}
