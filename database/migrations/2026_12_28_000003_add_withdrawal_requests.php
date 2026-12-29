<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Merchant-initiated withdrawal requests. A request snapshots the store's
// eligible paid orders (paid at least the configured clearing window ago,
// not already settled or reserved), deducts the flat transfer fee and
// reserves those orders until an operator pays or rejects the request.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->timestamp('paid_at')->nullable()->after('payment_status')->index();
            $t->unsignedBigInteger('withdrawal_request_id')->nullable()->index()->after('settlement_id');
        });
        // Best available payment-confirmed timestamp for existing rows.
        DB::table('store_orders')->where('payment_status', 'paid')->whereNull('paid_at')->update(['paid_at' => DB::raw('updated_at')]);

        Schema::create('withdrawal_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained();
            $t->foreignId('user_id')->constrained('users');
            $t->string('status')->default('pending'); // pending, paid, rejected, cancelled
            $t->unsignedInteger('order_count');
            $t->bigInteger('gross_kobo');
            $t->bigInteger('commission_kobo');
            $t->bigInteger('fee_kobo');
            $t->bigInteger('net_kobo'); // amount actually transferred = gross - commission - fee
            $t->char('currency', 3);
            $t->json('order_ids');
            $t->unsignedBigInteger('settlement_id')->nullable()->index();
            $t->string('external_reference', 120)->nullable();
            $t->text('note')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->unsignedBigInteger('processed_by')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropIndex(['paid_at']);
            $t->dropColumn(['paid_at', 'withdrawal_request_id']);
        });
    }
};
