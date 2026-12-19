<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Free-delivery threshold in subunits. Null/0 = disabled; delivery
        // orders whose item subtotal meets it ship free (before coupons).
        Schema::table('stores', function (Blueprint $t) {
            $t->unsignedBigInteger('free_shipping_over')->nullable()->after('delivery_fee');
        });

        // Coupon scope: 'all' (default), 'product' (scope_value = product id,
        // variants of that product count) or 'category' (scope_value =
        // category name, matched case-insensitively incl. variant parents).
        Schema::table('coupons', function (Blueprint $t) {
            $t->string('scope', 20)->default('all')->after('kind');
            $t->string('scope_value', 60)->nullable()->after('scope');
        });

        // Daily storefront page-view counter per store, for merchant analytics.
        Schema::create('storefront_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('views')->default(0);
            $t->timestamps();
            $t->unique(['store_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_stats');
        Schema::table('coupons', function (Blueprint $t) {
            $t->dropColumn(['scope', 'scope_value']);
        });
        Schema::table('stores', function (Blueprint $t) {
            $t->dropColumn(['free_shipping_over']);
        });
    }
};
