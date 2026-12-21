<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $t) {
            $t->enum('payment_status', ['unpaid', 'pending', 'paid'])->default('unpaid')->after('fee_kobo');
            $t->string('payment_reference', 64)->nullable()->index()->after('payment_status');
            $t->string('checkout_url', 500)->nullable()->after('payment_reference');
            $t->timestamp('paid_at')->nullable()->after('checkout_url');
        });

        // Campaigns that already left draft were live before payments existed —
        // grandfather them as paid so moderation history stays intact. Drafts
        // stay unpaid and must be paid before they can be approved.
        DB::table('ads')->where('status', '!=', 'draft')->update([
            'payment_status' => 'paid',
            'paid_at' => DB::raw('created_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $t) {
            $t->dropColumn(['payment_status', 'payment_reference', 'checkout_url', 'paid_at']);
        });
    }
};
