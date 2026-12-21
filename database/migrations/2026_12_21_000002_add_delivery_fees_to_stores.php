<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-state delivery fee overrides (kobo). When set, merchants can
        // charge different delivery fees for different destination states
        // instead of one flat fee. Keyed by state name, e.g.
        // {"Lagos": 200000, "Ogun": 350000}. Used as a fallback when
        // Sendbox rate quotes are unavailable.
        Schema::table('stores', function (Blueprint $t) {
            $t->json('delivery_fees')->nullable()->after('sendbox_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->dropColumn(['delivery_fees']);
        });
    }
};
