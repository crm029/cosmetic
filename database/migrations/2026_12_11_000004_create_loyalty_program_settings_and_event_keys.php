<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('loyalty_point_transactions', function (Blueprint $table) {
            $table->string('event_key', 120)->nullable()->unique();
        });

        Schema::create('loyalty_program_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('login_enabled')->default(true);
            $table->unsignedInteger('login_points')->default(1);
            $table->boolean('bale_enabled')->default(true);
            $table->unsignedInteger('bale_points')->default(20);
            $table->boolean('referral_new_enabled')->default(true);
            $table->unsignedInteger('referral_new_points')->default(50);
            $table->boolean('referral_owner_enabled')->default(true);
            $table->unsignedInteger('referral_owner_points')->default(50);
            $table->boolean('purchase_enabled')->default(true);
            $table->unsignedBigInteger('purchase_amount_per_point')->default(10000);
            $table->string('bale_bot_url', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_program_settings');
        Schema::table('loyalty_point_transactions', function (Blueprint $table) {
            $table->dropUnique(['event_key']);
            $table->dropColumn('event_key');
        });
    }
};
