<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {Schema::table('store_orders',function(Blueprint $t){$t->text('delivery_code')->nullable();});}
 public function down(): void {Schema::table('store_orders',function(Blueprint $t){$t->dropColumn('delivery_code');});}
};
