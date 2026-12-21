<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fair reconciliation of pending orders: each attempt is stamped so the
// hourly reconcile processes the longest-unchecked orders first instead of
// re-checking the newest ones every run.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->timestamp('last_verify_at')->nullable()->index()->after('payment_status');
            $t->string('last_verify_status', 20)->nullable()->after('last_verify_at');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn(['last_verify_at', 'last_verify_status']);
        });
    }
};
