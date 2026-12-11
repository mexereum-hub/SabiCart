<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->dropUnique(['webhook_id']);
            $t->dropColumn(['paystack_key', 'paystack_webhook_secret', 'webhook_id']);
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->uuid('webhook_id')->nullable()->unique();
            $t->text('paystack_key')->nullable();
            $t->text('paystack_webhook_secret')->nullable();
        });
    }
};
