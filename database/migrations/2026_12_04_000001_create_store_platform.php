<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->uuid('webhook_id')->nullable()->unique();
            $t->string('name');
            $t->string('status')->default('pending');
            $t->string('currency', 3)->default('NGN');
            $t->unsignedBigInteger('delivery_fee')->default(0);
            $t->text('pickup_instructions')->nullable();
            $t->string('phone_number_id')->nullable()->unique();
            $t->text('whatsapp_token')->nullable();
            $t->text('paystack_key')->nullable();
            $t->text('paystack_webhook_secret')->nullable();
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('merchant');
            $t->foreignId('store_id')->nullable()->constrained('stores');
            $t->boolean('enabled')->default(true);
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('currency', 3);
            $t->unsignedBigInteger('amount');
            $t->string('interval')->default('monthly');
            $t->string('paystack_plan')->nullable()->unique();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->unique()->constrained();
            $t->foreignId('plan_id')->constrained();
            $t->string('status')->default('pending');
            $t->string('provider_customer')->nullable()->unique();
            $t->string('provider_subscription')->nullable()->unique();
            $t->timestamp('paid_until')->nullable();
            $t->timestamps();
        });
        Schema::create('billing_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->foreignId('plan_id')->constrained();
            $t->string('reference')->unique();
            $t->string('email');
            $t->unsignedBigInteger('amount');
            $t->string('currency', 3);
            $t->string('status')->default('pending');
            $t->text('checkout_url')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('name', 24);
            $t->string('type');
            $t->unsignedBigInteger('price');
            $t->unsignedInteger('stock')->nullable();
            $t->string('file_path')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['store_id', 'active']);
        });
        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('reference')->unique();
            $t->string('phone');
            $t->string('email');
            $t->unsignedBigInteger('amount');
            $t->string('currency', 3);
            $t->string('method');
            $t->text('address')->nullable();
            $t->longText('items');
            $t->string('payment_status')->default('pending');
            $t->string('fulfillment_status')->default('new');
            $t->text('checkout_url')->nullable();
            $t->unsignedInteger('checkout_attempts')->default(0);
            $t->timestamp('checkout_last_attempt')->nullable();
            $t->timestamps();
            $t->index(['store_id', 'payment_status']);
        });
        Schema::create('conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('phone');
            $t->longText('state');
            $t->timestamp('last_message_at');
            $t->timestamps();
            $t->unique(['store_id', 'phone']);
        });
        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->nullable()->constrained();
            $t->string('kind');
            $t->string('dedupe')->unique();
            $t->longText('payload');
            $t->string('status')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamps();
        });
        Schema::create('provider_charges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('scope');
            $t->string('reference');
            $t->timestamps();
            $t->unique(['scope', 'reference']);
        });
        Schema::create('message_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('message_id')->unique();
            $t->timestamps();
        });
        Schema::create('outbound_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->string('phone');
            $t->longText('payload');
            $t->string('status')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->foreignId('store_id')->nullable()->constrained();
            $t->string('action');
            $t->string('target')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'outbound_messages', 'message_receipts', 'provider_charges', 'webhook_events', 'conversations', 'store_orders', 'products', 'billing_attempts', 'subscriptions', 'plans'] as $name) {
            Schema::dropIfExists($name);
        }Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('store_id');
            $t->dropColumn(['role', 'enabled']);
        });
        Schema::dropIfExists('stores');
    }
};
