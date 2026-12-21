<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Support cases: merchants open a case against an order reference; the
// platform team owns it, tracks status and keeps a note thread. Cases are
// operational records — they never move money or order state by themselves.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_cases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained()->cascadeOnDelete();
            $t->foreignId('store_order_id')->nullable()->constrained('store_orders')->nullOnDelete();
            $t->string('order_reference', 60)->nullable();
            $t->string('subject', 140);
            $t->string('status', 20)->default('open'); // open, in_progress, resolved, closed
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['store_id', 'status']);
        });
        Schema::create('support_case_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_id')->constrained('support_cases')->cascadeOnDelete();
            $t->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('is_staff')->default(false);
            $t->text('body');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_case_notes');
        Schema::dropIfExists('support_cases');
    }
};
