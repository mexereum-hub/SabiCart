<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marketing/trial access codes. A PIN grants a store free,
        // commission-free selling access for duration_hours; redemption is
        // tracked per store so campaigns can be measured.
        Schema::create('access_pins', function (Blueprint $t) {
            $t->id();
            $t->string('code_lookup', 64)->unique();
            $t->string('code_prefix', 8);
            $t->string('label')->nullable();
            $t->unsignedInteger('duration_hours');
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('uses_count')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('pin_redemptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('access_pin_id')->constrained();
            $t->foreignId('store_id')->constrained();
            $t->foreignId('user_id')->constrained('users');
            $t->timestamp('access_until');
            $t->timestamps();
            $t->index(['store_id', 'access_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_redemptions');
        Schema::dropIfExists('access_pins');
    }
};
