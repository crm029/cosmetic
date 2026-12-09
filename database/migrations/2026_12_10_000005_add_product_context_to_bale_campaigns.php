<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bale_campaigns', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('message')->constrained('products')->nullOnDelete();
            $table->string('discount_label', 120)->nullable()->after('image_url');
        });
    }

    public function down(): void
    {
        Schema::table('bale_campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn('discount_label');
        });
    }
};
