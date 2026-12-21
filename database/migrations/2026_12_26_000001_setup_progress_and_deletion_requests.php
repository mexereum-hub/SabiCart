<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Onboarding/account lifecycle support:
// - users.activation_delivery records which channels the last activation
//   code was actually delivered through, so the owner sees delivery status
//   instead of guessing whether the email/WhatsApp send worked.
// - deletion_requests tracks self-service account-deletion requests with an
//   owner (the requesting user) and a completion status handled by an admin.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'activation_delivery')) {
            Schema::table('users', function (Blueprint $t) {
                $t->json('activation_delivery')->nullable()->after('activation_sent_at');
            });
        }

        if (! Schema::hasTable('deletion_requests')) {
            Schema::create('deletion_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->unsignedBigInteger('store_id')->nullable()->index();
                $t->string('email');
                $t->text('reason')->nullable();
                $t->string('status', 20)->default('pending')->index(); // pending, completed, cancelled
                $t->unsignedBigInteger('handled_by')->nullable();
                $t->timestamp('handled_at')->nullable();
                $t->text('note')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_requests');
        if (Schema::hasColumn('users', 'activation_delivery')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('activation_delivery');
            });
        }
    }
};
