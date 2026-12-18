<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            // Public storefront handle, e.g. /s/glow-beauty. Nullable so the
            // column can be added before existing stores are backfilled.
            $t->string('slug', 80)->nullable()->unique()->after('name');
            // The business number customers message, in international format
            // (digits only). Used by the public storefront checkout button.
            $t->string('whatsapp_number', 20)->nullable()->after('phone_number_id');
        });

        foreach (DB::table('stores')->orderBy('id')->get(['id', 'name']) as $store) {
            $base = mb_substr(Str::slug((string) $store->name) ?: 'store', 0, 60);
            $slug = $base;
            $n = 2;
            while (DB::table('stores')->where('slug', $slug)->exists()) {
                $slug = $base.'-'.$n++;
            }
            DB::table('stores')->where('id', $store->id)->update(['slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $t) {
            $t->dropUnique(['slug']);
            $t->dropColumn(['slug', 'whatsapp_number']);
        });
    }
};
