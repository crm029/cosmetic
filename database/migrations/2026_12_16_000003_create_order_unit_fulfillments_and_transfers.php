<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('pickup_business_unit_id')->nullable()->after('delivery_option_id')
                ->constrained('business_units')->nullOnDelete();
        });

        Schema::create('business_unit_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_number', 40)->unique();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_business_unit_id')->constrained('business_units')->restrictOnDelete();
            $table->foreignId('destination_business_unit_id')->constrained('business_units')->restrictOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['source_business_unit_id', 'status']);
            $table->index(['destination_business_unit_id', 'status']);
        });

        Schema::create('business_unit_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_unit_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->index(['product_id', 'product_variant_id']);
        });

        Schema::create('order_item_fulfillments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_business_unit_id')->constrained('business_units')->restrictOnDelete();
            $table->foreignId('destination_business_unit_id')->nullable()->constrained('business_units')->nullOnDelete();
            $table->foreignId('business_unit_transfer_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 24)->default('reserved')->index();
            $table->timestamps();
            $table->index(['order_id', 'order_item_id']);
            $table->index(['source_business_unit_id', 'status']);
            $table->index(['destination_business_unit_id', 'status']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('business_unit_transfer_id')->nullable()->after('business_unit_id')
                ->constrained('business_unit_transfers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('business_unit_transfer_id');
        });
        Schema::dropIfExists('order_item_fulfillments');
        Schema::dropIfExists('business_unit_transfer_items');
        Schema::dropIfExists('business_unit_transfers');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_business_unit_id');
        });
    }
};
