<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->unsignedSmallInteger('duration_months')->default(1);
        });
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->timestamp('reminder_sent_for')->nullable();
            $t->unsignedTinyInteger('reminder_stage')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->dropColumn('duration_months');
        });
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->dropColumn(['reminder_sent_for', 'reminder_stage']);
        });
    }
};
