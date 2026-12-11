<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->string('tracking_url')->nullable()->after('address');
            $t->string('proof_path')->nullable()->after('tracking_url');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $t) {
            $t->dropColumn(['tracking_url', 'proof_path']);
        });
    }
};
