<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('phone')->nullable();
            $t->timestamp('activated_at')->nullable();
            $t->string('activation_code')->nullable();
            $t->timestamp('activation_expires_at')->nullable();
            $t->timestamp('activation_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['phone', 'activated_at', 'activation_code', 'activation_expires_at', 'activation_sent_at']);
        });
    }
};
