<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('integration_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('integration_settings', 'bale_bot_enabled')) {
                $table->boolean('bale_bot_enabled')->default(false);
            }
            if (!Schema::hasColumn('integration_settings', 'bale_bot_token')) {
                $table->text('bale_bot_token')->nullable();
            }
            if (!Schema::hasColumn('integration_settings', 'bale_webhook_secret')) {
                $table->text('bale_webhook_secret')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Keep integration credentials intact during rollback.
    }
};
