<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            // 'subscription' = merchant pays a plan; 'commission' = SabiCart
            // keeps 3% of each paid order. Existing stores stay on subscription.
            $t->string('billing_model', 20)->default('subscription')->after('status');
            $t->timestamp('commission_agreed_at')->nullable()->after('billing_model');
            // Delivery coverage: the merchant's home state and any extra
            // states they ship to (JSON array). A blank state means the
            // legacy behaviour: delivery orders accepted from every state.
            $t->string('state', 60)->nullable()->after('pickup_instructions');
            $t->json('ship_states')->nullable()->after('state');
        });

        Schema::table('store_orders', function (Blueprint $t) {
            // Commission snapshot taken when the order is created under the
            // commission plan. 0 for subscription-plan orders.
            $t->unsignedSmallInteger('commission_bps')->default(0)->after('amount');
            $t->unsignedBigInteger('commission_amount')->default(0)->after('commission_bps');
            // State the shopper confirmed for delivery (null for pickup/digital).
            $t->string('delivery_state', 60)->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn(['commission_bps', 'commission_amount', 'delivery_state']);
        });

        Schema::table('stores', function (Blueprint $t) {
            $t->dropColumn(['billing_model', 'commission_agreed_at', 'state', 'ship_states']);
        });
    }
};
