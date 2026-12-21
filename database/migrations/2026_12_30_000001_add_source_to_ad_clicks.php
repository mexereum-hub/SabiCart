<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dashboard clicks are merchant viewers, not WhatsApp shoppers — the
        // source column keeps the two surfaces attributable in reports.
        if (! Schema::hasColumn('ad_clicks', 'source')) {
            Schema::table('ad_clicks', function (Blueprint $t) {
                $t->string('source', 20)->default('whatsapp')->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ad_clicks', 'source')) {
            Schema::table('ad_clicks', function (Blueprint $t) {
                $t->dropColumn('source');
            });
        }
    }
};
