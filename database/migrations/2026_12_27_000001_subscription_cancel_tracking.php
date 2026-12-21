<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tracks the provider-side half of subscription cancellation. A cancel intent
// is recorded locally BEFORE calling Paystack, so a timeout can never leave
// an ambiguous "did the remote disable happen?" state: the row carries
// provider_cancel_state (pending/confirmed/unknown/failed/manual) which the
// worker and a manual sync reconcile against Paystack's subscription status.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->timestamp('cancel_requested_at')->nullable()->after('cancel_at_period_end');
            $t->string('provider_cancel_state', 20)->nullable()->after('cancel_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->dropColumn(['cancel_requested_at', 'provider_cancel_state']);
        });
    }
};
