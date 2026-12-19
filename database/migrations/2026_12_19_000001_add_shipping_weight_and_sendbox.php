<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Product weight in grams — used to calculate real delivery rates via
        // the Sendbox rate API. Nullable so existing products keep working.
        Schema::table('products', function (Blueprint $t) {
            $t->unsignedInteger('weight')->nullable()->after('stock');
        });

        // Sendbox (cheapest-carrier aggregator) settings per store. When
        // enabled, delivery is quoted per-order instead of using the flat
        // delivery_fee.
        Schema::table('stores', function (Blueprint $t) {
            $t->string('sendbox_key', 255)->nullable()->after('storefront_color');
            $t->boolean('sendbox_enabled')->default(false)->after('sendbox_key');
        });

        // Snapshot of the quoted delivery rate and carrier on each order so
        // the amount paid matches what was quoted at checkout.
        Schema::table('store_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('shipping_rate')->nullable()->after('delivery_state');
            $t->string('shipping_carrier', 60)->nullable()->after('shipping_rate');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['weight']);
        });
        Schema::table('stores', function (Blueprint $t) {
            $t->dropColumn(['sendbox_key', 'sendbox_enabled']);
        });
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn(['shipping_rate', 'shipping_carrier']);
        });
    }
};
