<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('recipient_name', 120)->nullable()->after('customer_name');
            $table->string('recipient_mobile', 20)->nullable()->after('mobile');
            $table->boolean('recipient_is_customer')->default(false)->after('recipient_mobile');
            $table->string('postal_code', 20)->nullable()->after('shipping_address');
        });

        Schema::table('integration_settings', function (Blueprint $table) {
            $table->string('card_to_card_holder', 160)->nullable();
            $table->string('card_to_card_number', 24)->nullable();
            $table->string('card_to_card_iban', 26)->nullable();
            $table->string('card_to_card2_holder', 160)->nullable();
            $table->string('card_to_card2_number', 24)->nullable();
            $table->string('card_to_card2_iban', 26)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['recipient_name', 'recipient_mobile', 'recipient_is_customer', 'postal_code']);
        });

        Schema::table('integration_settings', function (Blueprint $table) {
            $table->dropColumn(['card_to_card_holder', 'card_to_card_number', 'card_to_card_iban', 'card_to_card2_holder', 'card_to_card2_number', 'card_to_card2_iban']);
        });
    }
};
