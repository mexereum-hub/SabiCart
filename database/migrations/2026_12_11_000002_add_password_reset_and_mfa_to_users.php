<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('password_reset_code')->nullable();
            $t->timestamp('password_reset_expires_at')->nullable();
            $t->timestamp('password_reset_sent_at')->nullable();
            $t->text('mfa_secret')->nullable();
            $t->timestamp('mfa_enabled_at')->nullable();
            $t->unsignedBigInteger('mfa_last_step')->nullable();
            $t->longText('mfa_backup_codes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['password_reset_code', 'password_reset_expires_at', 'password_reset_sent_at', 'mfa_secret', 'mfa_enabled_at', 'mfa_last_step', 'mfa_backup_codes']);
        });
    }
};
