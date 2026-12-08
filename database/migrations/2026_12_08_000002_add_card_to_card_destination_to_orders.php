<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('card_to_card_destination', 24)->nullable()->after('payment_method');
            $table->string('card_to_card_destination_holder', 160)->nullable();
            $table->string('card_to_card_destination_number', 24)->nullable();
            $table->string('card_to_card_destination_iban', 26)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'card_to_card_destination',
                'card_to_card_destination_holder',
                'card_to_card_destination_number',
                'card_to_card_destination_iban',
            ]);
        });
    }
};
