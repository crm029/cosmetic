<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSearchAndCartTest extends TestCase
{
    use RefreshDatabase;

    public function test_shop_filters_products_by_brand_and_category(): void
    {
        $category = Category::create([
            'name' => 'مراقبت پوست',
            'slug' => 'catalog-skin-care',
            'is_active' => true,
        ]);

        $matching = Product::create([
            'category_id' => $category->id,
            'name' => 'سرم ویشی',
            'brand' => 'Vichy',
            'slug' => 'catalog-vichy-serum',
            'price' => 450000,
            'stock' => 4,
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'کرم برند دیگر',
            'brand' => 'Other',
            'slug' => 'catalog-other-cream',
            'price' => 300000,
            'stock' => 2,
            'is_active' => true,
        ]);

        $this->get(route('shop', ['brand' => 'Vichy', 'category' => $category->slug]))
            ->assertOk()
            ->assertSeeText($matching->name)
            ->assertDontSeeText('کرم برند دیگر')
            ->assertSee('name="brand"', false)
            ->assertSee('name="category"', false);
    }

    public function test_live_product_search_returns_matching_products_as_json(): void
    {
        $product = Product::create([
            'name' => 'سرم مینرال ۸۹',
            'brand' => 'Vichy',
            'slug' => 'catalog-live-search-mineral',
            'price' => 520000,
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->getJson(route('shop.suggestions', ['q' => 'مینرال']))
            ->assertOk()
            ->assertJsonPath('results.0.name', $product->name)
            ->assertJsonPath('results.0.brand', 'Vichy')
            ->assertJsonPath('results.0.url', route('products.show', $product));
    }

    public function test_ajax_add_to_cart_keeps_customer_on_product_and_returns_cart_count(): void
    {
        $product = Product::create([
            'name' => 'کرم تست افزودن به سبد',
            'slug' => 'catalog-ajax-cart-product',
            'price' => 180000,
            'stock' => 3,
            'is_active' => true,
        ]);

        $this->postJson(route('cart.add', $product), [
            'quantity' => 1,
            'intent' => 'add',
        ])->assertOk()
            ->assertJsonPath('cart_count', 1)
            ->assertJsonPath('message', 'محصول به سبد خرید اضافه شد.');

        $this->assertSame(1, array_sum(session('cart', [])));
    }

    public function test_product_detail_has_separate_add_and_buy_now_actions(): void
    {
        $product = Product::create([
            'name' => 'محصول با دو روش خرید',
            'slug' => 'catalog-two-purchase-actions',
            'price' => 210000,
            'stock' => 2,
            'is_active' => true,
        ]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('افزودن به سبد خرید')
            ->assertSee('خرید آنلاین');
    }
}
