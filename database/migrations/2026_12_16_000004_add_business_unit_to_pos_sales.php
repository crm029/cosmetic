<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sales', function (Blueprint $table) {
            $table->foreignId('business_unit_id')->nullable()->after('seller_user_id')
                ->constrained('business_units')->nullOnDelete();
            $table->index(['business_unit_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('pos_sales', function (Blueprint $table) {
            $table->dropIndex(['business_unit_id', 'created_at']);
            $table->dropConstrainedForeignId('business_unit_id');
        });
    }
};
