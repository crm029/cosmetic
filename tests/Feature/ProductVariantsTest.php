<?php
namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OrderFulfillmentService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductVariantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_variant_price_and_stock_are_used_in_the_cart(): void
    {
        $product = Product::create([
            'name' => 'عطر آزمایشی',
            'slug' => 'variant-cart-perfume',
            'price' => null,
            'stock' => 0,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '۱۰۰ میلی‌لیتر',
            'attributes' => ['مقدار' => '100', 'واحد' => 'میلی‌لیتر'],
            'price' => 120000,
            'compare_price' => 150000,
            'stock' => 4,
            'is_active' => true,
        ]);

        $this->post(route('cart.add', $product), [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ])->assertRedirect(route('cart.index'));

        $this->assertSame(2, session('cart')[$product->id . ':' . $variant->id]);

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('اندازه: 100 میلی‌لیتر')
            ->assertSee('240,000');
    }

    public function test_paid_order_reserves_and_deducts_only_the_selected_variant(): void
    {
        $product = Product::create([
            'name' => 'کرم آزمایشی',
            'slug' => 'variant-stock-cream',
            'price' => null,
            'stock' => 0,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '۵۰ گرم',
            'attributes' => ['وزن' => '۵۰ گرم'],
            'price' => 85000,
            'stock' => 6,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'CS-VARIANT-STOCK-01',
            'customer_name' => 'مشتری تست',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی آزمایش',
            'subtotal' => 170000,
            'shipping_amount' => 0,
            'total' => 170000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->name,
            'variant_sku' => $variant->sku,
            'variant_attributes' => $variant->attributes,
            'unit_price' => 85000,
            'quantity' => 2,
            'line_total' => 170000,
        ]);

        app(StockReservationService::class)->reserveForOrder($order);
        $order->update(['status' => 'processing', 'payment_status' => 'paid']);

        $this->assertTrue(app(OrderFulfillmentService::class)->deductStock($order->fresh()));

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock' => 4,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 0,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => -2,
            'new_stock' => 4,
        ]);
        $this->assertNotNull(DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->value('consumed_at'));
    }

    public function test_product_without_price_cannot_be_added_to_cart(): void
    {
        $product = Product::create([
            'name' => 'محصول نیازمند استعلام',
            'slug' => 'contact-price-product',
            'price' => null,
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->post(route('cart.add', $product), ['quantity' => 1])
            ->assertRedirect()
            ->assertSessionHasErrors('cart');

        $this->assertEmpty(session('cart', []));
    }
}
