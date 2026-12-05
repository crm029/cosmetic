<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('store_settings',function(Blueprint $table){ $table->string('hero_image_path')->nullable()->after('logo_path'); }); }
 public function down(): void { Schema::table('store_settings',function(Blueprint $table){ $table->dropColumn('hero_image_path'); }); }
};
