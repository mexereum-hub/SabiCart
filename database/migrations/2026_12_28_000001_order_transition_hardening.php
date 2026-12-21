<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Order-hardening fields:
// - checkout_last_error records why Paystack checkout initialization failed,
//   so merchants/admins see the reason once the 5-attempt budget is exhausted
//   instead of a silently stuck pending order.
// - shipping_quoted distinguishes a live Sendbox courier quote (1) from a
//   fallback to the flat/zone fee after a quote failure (0); null means the
//   fee was never quote-based (pickup, zone fee, flat fee, free shipping).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->string('checkout_last_error', 300)->nullable()->after('checkout_last_attempt');
            $t->unsignedTinyInteger('shipping_quoted')->nullable()->after('shipping_carrier');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn(['checkout_last_error', 'shipping_quoted']);
        });
    }
};
