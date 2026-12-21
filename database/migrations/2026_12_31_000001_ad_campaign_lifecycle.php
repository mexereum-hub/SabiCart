<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $t) {
            // Campaign duration is scheduled at approval, not at draft creation —
            // payment and review can take days and must not eat the run window.
            if (! Schema::hasColumn('ads', 'duration_days')) {
                $t->unsignedSmallInteger('duration_days')->default(7)->after('expires_at');
            }
            // Fixed NGN reward per qualifying "View offer" tap. Null falls back
            // to the legacy percent-of-fee calculation for older campaigns.
            if (! Schema::hasColumn('ads', 'reward_per_click_kobo')) {
                $t->unsignedBigInteger('reward_per_click_kobo')->nullable()->after('reward_percent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $t) {
            if (Schema::hasColumn('ads', 'reward_per_click_kobo')) {
                $t->dropColumn('reward_per_click_kobo');
            }
            if (Schema::hasColumn('ads', 'duration_days')) {
                $t->dropColumn('duration_days');
            }
        });
    }
};
