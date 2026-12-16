<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitStorefrontAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_page_shows_available_stock_for_each_unit(): void
    {
        $first = BusinessUnit::create(['name' => 'شعبه اول', 'code' => 'storefront-first']);
        $second = BusinessUnit::create(['name' => 'شعبه دوم', 'code' => 'storefront-second']);
        $product = Product::create([
            'name' => 'محصول واحدی',
            'slug' => 'unit-storefront-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);

        foreach ([[$first, 5], [$second, 3]] as [$unit, $quantity]) {
            BusinessUnitStock::create([
                'business_unit_id' => $unit->id,
                'product_id' => $product->id,
                'stockable_key' => BusinessUnitStock::keyFor($product->id),
                'quantity' => $quantity,
            ]);
        }

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('موجودی در شعبه‌ها')
            ->assertSee('شعبه اول')
            ->assertSee('شعبه دوم')
            ->assertSee('5')
            ->assertSee('3');
    }

    public function test_cart_accepts_quantity_from_total_free_stock_across_units(): void
    {
        $first = BusinessUnit::create(['name' => 'شعبه اول', 'code' => 'cart-first']);
        $second = BusinessUnit::create(['name' => 'شعبه دوم', 'code' => 'cart-second']);
        $product = Product::create([
            'name' => 'محصول سبد',
            'slug' => 'unit-cart-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);

        foreach ([[$first, 4], [$second, 4]] as [$unit, $quantity]) {
            BusinessUnitStock::create([
                'business_unit_id' => $unit->id,
                'product_id' => $product->id,
                'stockable_key' => BusinessUnitStock::keyFor($product->id),
                'quantity' => $quantity,
            ]);
        }

        $this->post(route('cart.add', $product), [
            'quantity' => 7,
            'intent' => 'add',
        ])->assertRedirect();

        $this->assertSame(7, (int) session('cart.'.$product->id));
    }
}
