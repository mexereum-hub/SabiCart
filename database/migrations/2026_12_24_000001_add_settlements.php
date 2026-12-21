<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Offline merchant settlements. The platform collects customer payments via
// Paystack; merchant net earnings are paid out of band (bank transfer etc).
// Each settlement batch records the external receipt reference, the operator
// and exactly which paid orders it covered, so outstanding vs settled
// balances are auditable. Adjustments record refunds/disputes discovered
// after a payout as signed entries against the same store.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id')->index();
            $t->string('reference', 40)->unique();
            $t->enum('kind', ['payout', 'adjustment'])->default('payout');
            $t->string('external_reference', 120); // bank/transfer receipt — required to mark settled
            $t->char('currency', 3);
            $t->bigInteger('gross_kobo')->default(0);   // order totals covered (payout) or 0 (adjustment)
            $t->bigInteger('commission_kobo')->default(0);
            $t->bigInteger('net_kobo');                 // signed: merchant net paid out, negative for clawbacks
            $t->unsignedInteger('order_count')->default(0);
            $t->text('note')->nullable();
            $t->unsignedBigInteger('settled_by')->nullable();
            $t->timestamp('settled_at');
            $t->enum('status', ['settled', 'voided'])->default('settled');
            $t->timestamps();
        });

        Schema::table('store_orders', function (Blueprint $t) {
            $t->unsignedBigInteger('settlement_id')->nullable()->index()->after('shipping_credit_kobo');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn('settlement_id');
        });
        Schema::dropIfExists('settlements');
    }
};
