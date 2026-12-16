<?php

namespace Tests\\Feature;

use App\\Models\\BusinessUnit;
use App\\Models\\BusinessUnitStock;
use App\\Models\\Order;
use App\\Models\\OrderItem;
use App\\Models\\Product;
use App\\Services\\OrderUnitAllocationService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use RuntimeException;
use Tests\\TestCase;

class OrderUnitAllocationTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $slug): Product
    {
        return Product::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'price' => 1000,
            'stock' => 0,
            'is_active' => true,
        ]);
    }

    private function order(string $number, string $method, array $lines): Order
    {
        $order = Order::create([
            'order_number' => $number,
            'customer_name' => 'Test customer',
            'mobile' => '09120000000',
            'shipping_address' => 'Test address',
            'subtotal' => 10000,
            'total' => 10000,
            'shipping_method' => $method,
        ]);

        foreach ($lines as [$product, $quantity]) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => 1000,
                'quantity' => $quantity,
                'line_total' => 1000 * $quantity,
            ]);
        }

        return $order;
    }

    private function stock(BusinessUnit $unit, Product $product, int $quantity): void
    {
        BusinessUnitStock::create([
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => $quantity,
        ]);
    }

    public function test_shipping_prefers_one_unit_that_can_supply_the_whole_order(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'Dispatch', 'code' => 'dispatch', 'fulfillment_priority' => 1]);
        $retail = BusinessUnit::create(['name' => 'Retail', 'code' => 'retail', 'fulfillment_priority' => 10]);
        $first = $this->product('first-product');
        $second = $this->product('second-product');
        $this->stock($dispatch, $first, 5);
        $this->stock($dispatch, $second, 5);
        $this->stock($retail, $first, 10);
        $this->stock($retail, $second, 10);
        $order = $this->order('ALLOC-1001', 'shipping', [[$first, 2], [$second, 3]]);

        $allocations = app(OrderUnitAllocationService::class)->reserve($order);

        $this->assertCount(2, $allocations);
        $this->assertSame([$dispatch->id], collect($allocations)->pluck('source_business_unit_id')->unique()->all());
        $this->assertSame(5, (int) DB::table('stock_reservations')->where('order_id', $order->id)->sum('quantity'));
    }

    public function test_shipping_splits_items_by_configured_priority_when_no_single_unit_can_supply_all(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'Dispatch', 'code' => 'dispatch', 'fulfillment_priority' => 1]);
        $retail = BusinessUnit::create(['name' => 'Retail', 'code' => 'retail', 'fulfillment_priority' => 10]);
        $first = $this->product('split-first');
        $second = $this->product('split-second');
        $this->stock($dispatch, $first, 5);
        $this->stock($retail, $second, 5);
        $order = $this->order('ALLOC-1002', 'shipping', [[$first, 2], [$second, 3]]);

        $allocations = app(OrderUnitAllocationService::class)->reserve($order);

        $this->assertCount(2, $allocations);
        $this->assertSame([$dispatch->id, $retail->id], collect($allocations)->pluck('source_business_unit_id')->all());
    }

    public function test_pickup_uses_selected_branch_first_and_creates_internal_transfer_for_shortage(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'Dispatch', 'code' => 'dispatch', 'fulfillment_priority' => 1]);
        $branch = BusinessUnit::create(['name' => 'Branch', 'code' => 'branch', 'fulfillment_priority' => 10]);
        $product = $this->product('pickup-product');
        $this->stock($dispatch, $product, 4);
        $this->stock($branch, $product, 2);
        $order = $this->order('ALLOC-1003', 'pickup', [[$product, 5]]);

        $allocations = app(OrderUnitAllocationService::class)->reserve($order, $branch->id);

        $this->assertSame($branch->id, $order->fresh()->pickup_business_unit_id);
        $this->assertSame(2, collect($allocations)->where('source_business_unit_id', $branch->id)->sum('quantity'));
        $this->assertSame(3, collect($allocations)->where('source_business_unit_id', $dispatch->id)->sum('quantity'));
        $this->assertSame(1, DB::table('business_unit_transfers')->where('order_id', $order->id)->count());
        $this->assertSame(3, DB::table('business_unit_transfer_items')->sum('quantity'));
    }

    public function test_insufficient_total_stock_rejects_order_without_partial_reservations(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'Dispatch', 'code' => 'dispatch', 'fulfillment_priority' => 1]);
        $branch = BusinessUnit::create(['name' => 'Branch', 'code' => 'branch', 'fulfillment_priority' => 10]);
        $product = $this->product('short-stock-product');
        $this->stock($dispatch, $product, 2);
        $this->stock($branch, $product, 1);
        $order = $this->order('ALLOC-1004', 'pickup', [[$product, 4]]);

        try {
            app(OrderUnitAllocationService::class)->reserve($order, $branch->id);
            $this->fail('Insufficient total stock should reject allocation.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('موجودی آزاد کل واحدها', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('stock_reservations')->where('order_id', $order->id)->count());
        $this->assertSame(0, DB::table('order_item_fulfillments')->where('order_id', $order->id)->count());
        $this->assertSame(0, DB::table('business_unit_transfers')->where('order_id', $order->id)->count());
    }
}
