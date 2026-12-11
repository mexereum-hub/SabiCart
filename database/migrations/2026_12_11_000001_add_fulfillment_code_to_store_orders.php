<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The shopper gets a six-digit code with the payment receipt. The store can only
// mark an order fulfilled after the customer reads that code back, which proves
// the goods (or the pickup) actually changed hands.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->string('fulfillment_code', 6)->nullable()->after('fulfillment_status');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn('fulfillment_code');
        });
    }
};
