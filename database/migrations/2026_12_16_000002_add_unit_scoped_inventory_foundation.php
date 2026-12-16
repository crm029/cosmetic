<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_units', function (Blueprint $table) {
            $table->string('unit_type', 30)->default('retail')->after('code')->index();
            $table->unsignedInteger('fulfillment_priority')->default(100)->after('unit_type')->index();
        });

        Schema::create('business_unit_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->string('stockable_key', 80);
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();
            $table->unique(['business_unit_id', 'stockable_key'], 'business_unit_stocks_unit_key_unique');
            $table->index(['product_id', 'product_variant_id'], 'business_unit_stocks_product_variant_idx');
        });

        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->foreignId('business_unit_id')->nullable()->after('order_id')
                ->constrained()->nullOnDelete();
            $table->index(['business_unit_id', 'product_id', 'product_variant_id'], 'stock_reservations_unit_stock_idx');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('business_unit_id')->nullable()->after('order_id')
                ->constrained()->nullOnDelete();
            $table->index(['business_unit_id', 'product_id', 'created_at'], 'stock_movements_unit_product_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('stock_movements_unit_product_date_idx');
            $table->dropConstrainedForeignId('business_unit_id');
        });

        Schema::table('stock_reservations', function (Blueprint $table) {
            $table->dropIndex('stock_reservations_unit_stock_idx');
            $table->dropConstrainedForeignId('business_unit_id');
        });

        Schema::dropIfExists('business_unit_stocks');

        Schema::table('business_units', function (Blueprint $table) {
            $table->dropIndex(['fulfillment_priority']);
            $table->dropIndex(['unit_type']);
            $table->dropColumn(['unit_type', 'fulfillment_priority']);
        });
    }
};
