<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('delivery_options', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('type', 20)->default('shipping');
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('price_toman')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        $settings = DB::table('store_settings')->where('id', 1)->first();
        $shippingFee = (int) ($settings->shipping_fee_toman ?? 0);

        DB::table('delivery_options')->insert([
            [
                'name' => 'ارسال با پست / پیک',
                'type' => 'shipping',
                'description' => 'تحویل سفارش در نشانی ثبت‌شده توسط مشتری',
                'price_toman' => $shippingFee,
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'تحویل حضوری از فروشگاه',
                'type' => 'pickup',
                'description' => 'دریافت سفارش از نشانی فروشگاه',
                'price_toman' => 0,
                'sort_order' => 2,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('delivery_option_id')->nullable()->after('shipping_method')
                ->constrained('delivery_options')->nullOnDelete();
            $table->string('delivery_option_name', 120)->nullable()->after('delivery_option_id');
            $table->string('delivery_option_description', 255)->nullable()->after('delivery_option_name');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivery_option_id');
            $table->dropColumn(['delivery_option_name', 'delivery_option_description']);
        });
        Schema::dropIfExists('delivery_options');
    }
};
