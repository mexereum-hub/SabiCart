<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('merchant_id')->index();
            $t->string('title', 120);
            $t->text('body')->nullable();
            $t->string('destination_url', 500);
            $t->string('image_url', 500)->nullable();
            $t->unsignedBigInteger('fee_kobo'); // prepaid, NGN kobo
            $t->unsignedBigInteger('reward_budget_kobo')->default(0); // portion of fee allocated to shopper rewards
            $t->unsignedBigInteger('reward_spent_kobo')->default(0);
            $t->unsignedTinyInteger('reward_percent')->default(30); // % of fee per qualifying view
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->enum('status', ['draft', 'active', 'paused', 'rejected', 'expired'])->default('draft');
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('impressions')->default(0);
            $t->unsignedBigInteger('clicks')->default(0);
            $t->timestamps();

            $t->foreign('merchant_id')->references('id')->on('users')->onDelete('cascade');
        });

        Schema::create('ad_impressions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ad_id')->index();
            $t->enum('viewer_type', ['merchant', 'shopper']);
            $t->unsignedBigInteger('viewer_id')->nullable()->index();
            $t->timestamp('shown_at');
            $t->timestamps();

            $t->foreign('ad_id')->references('id')->on('ads')->onDelete('cascade');
        });

        Schema::create('ad_clicks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ad_id')->index();
            $t->unsignedBigInteger('shopper_id')->index(); // users table (role=shopper or any user clicking)
            $t->timestamp('clicked_at');
            $t->unsignedSmallInteger('dwell_seconds')->default(0);
            $t->boolean('qualified')->default(false); // 20s+ dwell
            $t->unsignedBigInteger('reward_kobo')->default(0);
            $t->boolean('reward_credited')->default(false);
            $t->timestamps();

            $t->foreign('ad_id')->references('id')->on('ads')->onDelete('cascade');
        });

        Schema::create('shopper_ad_prefs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique()->index(); // users who shop
            $t->unsignedBigInteger('store_id')->nullable()->index(); // store they opted in at
            $t->boolean('opted_in')->default(false);
            $t->timestamp('opted_at')->nullable();
            $t->unsignedBigInteger('reward_balance_kobo')->default(0); // redeemable toward shipping
            $t->unsignedBigInteger('reward_pending_kobo')->default(0); // earned, awaiting session completion
            $t->timestamps();

            $t->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });

        Schema::create('shipping_credits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shopper_id')->index();
            $t->unsignedBigInteger('order_id')->index();
            $t->unsignedBigInteger('amount_kobo');
            $t->timestamp('redeemed_at');

            $t->foreign('shopper_id')->references('id')->on('users')->onDelete('cascade');
            $t->foreign('order_id')->references('id')->on('store_orders')->onDelete('cascade');
        });

        Schema::table('stores', function (Blueprint $t) {
            $t->boolean('ads_enabled')->default(false)->after('sendbox_enabled');
        });

        Schema::table('store_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('shipping_credit_kobo')->default(0)->after('shipping_carrier');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->dropColumn(['ads_enabled']);
        });
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn(['shipping_credit_kobo']);
        });
        Schema::dropIfExists('shipping_credits');
        Schema::dropIfExists('shopper_ad_prefs');
        Schema::dropIfExists('ad_clicks');
        Schema::dropIfExists('ad_impressions');
        Schema::dropIfExists('ads');
    }
};
