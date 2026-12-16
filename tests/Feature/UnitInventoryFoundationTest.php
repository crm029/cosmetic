<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Product;
use App\Models\Order;
use App\Services\UnitInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UnitInventoryFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_total_available_stock_is_summed_across_active_units_and_unit_reservations(): void
    {
        $product = Product::create(['name' => 'Test product', 'slug' => 'test-product', 'price' => 1000, 'stock' => 99, 'is_active' => true]);
        $first = BusinessUnit::create(['name' => 'پخش', 'code' => 'dispatch']);
        $second = BusinessUnit::create(['name' => 'شعبه', 'code' => 'branch']);

        BusinessUnitStock::create([
            'business_unit_id' => $first->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 5,
        ]);
        BusinessUnitStock::create([
            'business_unit_id' => $second->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 4,
        ]);

        DB::table('stock_reservations')->insert([
            'order_id' => Order::create(['order_number' => 'TEST-UNIT-1', 'customer_name' => 'Test', 'mobile' => '09120000000', 'shipping_address' => 'Test address', 'subtotal' => 1000, 'total' => 1000])->id,
            'business_unit_id' => $first->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'expires_at' => now()->addMinutes(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(7, app(UnitInventoryService::class)->availableAcrossUnits($product));
    }

    public function test_products_without_unit_stock_keep_legacy_available_quantity(): void
    {
        $product = Product::create(['name' => 'Legacy product', 'slug' => 'legacy-product', 'price' => 1000, 'stock' => 8, 'is_active' => true]);

        $this->assertSame(8, app(UnitInventoryService::class)->availableAcrossUnits($product));
    }
}
