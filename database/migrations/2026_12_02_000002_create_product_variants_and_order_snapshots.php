<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('products',function(Blueprint $table){$table->unsignedBigInteger('price')->nullable()->change();});
  Schema::create('product_variants',function(Blueprint $table){
   $table->id();$table->foreignId('product_id')->constrained()->cascadeOnDelete();$table->string('name',190);$table->json('attributes')->nullable();$table->string('sku',100)->nullable()->unique();$table->unsignedBigInteger('price')->nullable();$table->unsignedBigInteger('compare_price')->nullable();$table->unsignedInteger('stock')->default(0);$table->boolean('is_active')->default(true)->index();$table->unsignedInteger('sort_order')->default(0);$table->timestamps();$table->index(['product_id','is_active','sort_order']);
  });
  Schema::table('order_items',function(Blueprint $table){$table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();$table->string('variant_name',190)->nullable();$table->string('variant_sku',100)->nullable();$table->json('variant_attributes')->nullable();});
  Schema::table('stock_reservations',function(Blueprint $table){$table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();$table->index(['product_variant_id','expires_at','released_at','consumed_at'],'stock_reservations_variant_active_lookup');});
  Schema::table('stock_movements',function(Blueprint $table){$table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();$table->index(['product_variant_id','created_at'],'stock_movements_variant_created_idx');});
 }
 public function down(): void {
  Schema::table('stock_movements',function(Blueprint $table){$table->dropIndex('stock_movements_variant_created_idx');$table->dropConstrainedForeignId('product_variant_id');});
  Schema::table('stock_reservations',function(Blueprint $table){$table->dropIndex('stock_reservations_variant_active_lookup');$table->dropConstrainedForeignId('product_variant_id');});
  Schema::table('order_items',function(Blueprint $table){$table->dropConstrainedForeignId('product_variant_id');$table->dropColumn(['variant_name','variant_sku','variant_attributes']);});
  Schema::dropIfExists('product_variants');
  Schema::table('products',function(Blueprint $table){$table->unsignedBigInteger('price')->nullable(false)->default(0)->change();});
 }
};