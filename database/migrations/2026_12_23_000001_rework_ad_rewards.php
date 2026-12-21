<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Shoppers are WhatsApp users identified by phone number — they have no
// users-table account, so the reward tables keyed on user ids could never be
// reached. Re-key everything to phone and add the fields the live journey
// needs (per-shopper ad throttle, phone on events/credits). FK/column drops
// are guarded so the migration is safe on databases where the original
// constraints were never created.
return new class extends Migration
{
    private function dropUserForeign(string $table, string $column): void
    {
        $fk = DB::selectOne(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        );
        if ($fk) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign($fk->CONSTRAINT_NAME));
        }
    }

    public function up(): void
    {
        if (Schema::hasColumn('shopper_ad_prefs', 'user_id')) {
            $this->dropUserForeign('shopper_ad_prefs', 'user_id');
            Schema::table('shopper_ad_prefs', function (Blueprint $t) {
                $t->dropUnique(['user_id']);
                $t->dropColumn('user_id');
                $t->string('phone', 20)->unique();
                $t->timestamp('last_ad_at')->nullable();
            });
        }

        if (Schema::hasColumn('ad_clicks', 'shopper_id')) {
            $this->dropUserForeign('ad_clicks', 'shopper_id');
            Schema::table('ad_clicks', function (Blueprint $t) {
                $t->dropColumn('shopper_id');
                $t->string('phone', 20)->nullable()->index();
            });
        }

        if (! Schema::hasColumn('ad_impressions', 'phone')) {
            Schema::table('ad_impressions', function (Blueprint $t) {
                $t->string('phone', 20)->nullable()->index();
            });
        }

        if (Schema::hasColumn('shipping_credits', 'shopper_id')) {
            $this->dropUserForeign('shipping_credits', 'shopper_id');
            Schema::table('shipping_credits', function (Blueprint $t) {
                $t->dropColumn('shopper_id');
                $t->string('phone', 20)->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipping_credits', 'phone')) {
            Schema::table('shipping_credits', function (Blueprint $t) {
                $t->dropColumn('phone');
                $t->unsignedBigInteger('shopper_id')->index();
                $t->foreign('shopper_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
        if (Schema::hasColumn('ad_impressions', 'phone')) {
            Schema::table('ad_impressions', function (Blueprint $t) {
                $t->dropColumn('phone');
            });
        }
        if (Schema::hasColumn('ad_clicks', 'phone')) {
            Schema::table('ad_clicks', function (Blueprint $t) {
                $t->dropColumn('phone');
                $t->unsignedBigInteger('shopper_id')->index();
            });
        }
        if (Schema::hasColumn('shopper_ad_prefs', 'phone')) {
            Schema::table('shopper_ad_prefs', function (Blueprint $t) {
                $t->dropColumn(['phone', 'last_ad_at']);
                $t->unsignedBigInteger('user_id')->unique();
            });
        }
    }
};
