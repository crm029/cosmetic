<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('processing_sms_sent_at')->nullable();
            $table->timestamp('processing_sms_claimed_at')->nullable();
            $table->timestamp('shipping_handoff_sms_sent_at')->nullable();
            $table->timestamp('shipping_handoff_sms_claimed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'processing_sms_sent_at',
                'processing_sms_claimed_at',
                'shipping_handoff_sms_sent_at',
                'shipping_handoff_sms_claimed_at',
            ]);
        });
    }
};
