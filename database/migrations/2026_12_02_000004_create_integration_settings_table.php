<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('sms_enabled')->default(false);
            $table->string('sms_endpoint', 255)->default('https://www.0098vip.com/sendsmslink.aspx');
            $table->string('sms_sender', 50)->nullable();
            $table->string('sms_username', 190)->nullable();
            $table->text('sms_password')->nullable();
            $table->string('sms_domain', 20)->default('0098');
            $table->boolean('zarinpal_enabled')->default(false);
            $table->text('zarinpal_merchant_id')->nullable();
            $table->string('zarinpal_environment', 20)->default('sandbox');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_settings');
    }
};
