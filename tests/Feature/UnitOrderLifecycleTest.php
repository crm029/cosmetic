<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\OrderFulfillmentService;
use App\Services\OrderUnitAllocationService;
use App\Services\UnitOrderLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UnitOrderLifecycleTest extends TestCase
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

    private function order(string $number, string $method, Product $product, int $quantity): Order
    {
        $order = Order::create([
            'order_number' => $number,
            'customer_name' => 'Test customer',
            'mobile' => '09120000000',
            'shipping_address' => 'Test address',
            'subtotal' => 1000 * $quantity,
            'total' => 1000 * $quantity,
            'shipping_method' => $method,
            'payment_status' => 'paid',
            'status' => 'processing',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 1000,
            'quantity' => $quantity,
            'line_total' => 1000 * $quantity,
        ]);

        return $order;
    }

    private function stock(BusinessUnit $unit, Product $product, int $quantity): BusinessUnitStock
    {
        return BusinessUnitStock::create([
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => $quantity,
        ]);
    }

    public function test_shipping_deducts_from_the_allocated_source_unit_only(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'Dispatch', 'code' => 'dispatch', 'fulfillment_priority' => 1]);
        $retail = BusinessUnit::create(['name' => 'Retail', 'code' => 'retail', 'fulfillment_priority' => 10]);
        $product = $this->product('shipping-unit-stock');
        $dispatchStock = $this->stock($dispatch, $product, 6);
        $retailStock = $this->stock($retail, $product, 8);
        $order = $this->order('UNIT-LIFE-1001', 'shipping', $product, 4);

        app(OrderUnitAllocationService::class)->reserve($order);

        $this->assertTrue(app(OrderFulfillmentService::class)->deductStock($order));

        $this->assertSame(2, (int) $dispatchStock->fresh()->quantity);
        $this->assertSame(8, (int) $retailStock->fresh()->quantity);
        $this->assertNotNull($order->fresh()->stock_deducted_at);
        $this->assertDatabaseHas('stock_movements', [
            'order_id' => $order->id,
            'business_unit_id' => $dispatch->id,
            'type' => 'sale',
            'quantity' => -4,
        ]);
        $this->assertSame(0, (int) DB::table('stock_movements')->where('order_id', $order->id)->whereNull('business_unit_id')->count());
    }

    public function test_pickup_waits_for_internal_transfer_then_deducts_from_selected_branch(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'Dispatch', 'code' => 'dispatch', 'fulfillment_priority' => 1]);
        $branch = BusinessUnit::create(['name' => 'Branch', 'code' => 'branch', 'fulfillment_priority' => 10]);
        $product = $this->product('pickup-unit-stock');
        $dispatchStock = $this->stock($dispatch, $product, 3);
        $branchStock = $this->stock($branch, $product, 2);
        $order = $this->order('UNIT-LIFE-1002', 'pickup', $product, 5);

        app(OrderUnitAllocationService::class)->reserve($order, $branch->id);

        $fulfillment = app(OrderFulfillmentService::class);
        $this->assertFalse($fulfillment->deductStock($order));
        $this->assertSame('awaiting_transfer', $order->fresh()->status);
        $this->assertSame(3, (int) $dispatchStock->fresh()->quantity);
        $this->assertSame(2, (int) $branchStock->fresh()->quantity);

        $transfer = \App\Models\BusinessUnitTransfer::where('order_id', $order->id)->firstOrFail();
        $lifecycle = app(UnitOrderLifecycleService::class);
        $lifecycle->dispatchTransfer($transfer);
        $this->assertSame(0, (int) $dispatchStock->fresh()->quantity);

        $lifecycle->receiveTransfer($transfer->fresh());
        $this->assertSame(0, (int) $branchStock->fresh()->quantity);
        $this->assertNotNull($order->fresh()->stock_deducted_at);
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertDatabaseHas('business_unit_transfers', [
            'id' => $transfer->id,
            'status' => 'received',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'order_id' => $order->id,
            'business_unit_id' => $dispatch->id,
            'business_unit_transfer_id' => $transfer->id,
            'type' => 'transfer_out',
            'quantity' => -3,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'order_id' => $order->id,
            'business_unit_id' => $branch->id,
            'business_unit_transfer_id' => $transfer->id,
            'type' => 'transfer_in',
            'quantity' => 3,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'order_id' => $order->id,
            'business_unit_id' => $branch->id,
            'type' => 'sale',
            'quantity' => -5,
        ]);
    }
}
