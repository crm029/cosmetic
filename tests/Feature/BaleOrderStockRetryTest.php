<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use App\Services\Bale\BaleOrderService;
use App\Services\Bale\BaleNotificationService;
use App\Services\BaleBotService;
use App\Services\OrderFulfillmentService;
use App\Services\SmsService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BaleOrderStockRetryTest extends TestCase
{
    use RefreshDatabase;

    private function managerWithInventoryPermission(): User
    {
        $user = User::create([
            'name' => 'مدیر انبار',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
        ]);

        $permissions = [
            Permission::firstOrCreate(['name' => 'inventory.manage'], ['label' => 'مدیریت موجودی']),
            Permission::firstOrCreate(['name' => 'orders.view'], ['label' => 'مشاهده سفارش‌ها']),
        ];
        $user->permissions()->attach(collect($permissions)->pluck('id')->all());

        return $user;
    }

    private function paidStockIssueOrder(): array
    {
        $product = Product::create([
            'name' => 'محصول قابل تأمین',
            'slug' => 'bale-stock-retry-product',
            'price' => 100000,
            'stock' => 3,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'CS-BALE-STOCK-RETRY-01',
            'customer_name' => 'مشتری تست',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'paid_stock_issue',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 1,
            'line_total' => $product->price,
        ]);

        return [$order, $product];
    }

    public function test_inventory_manager_can_retry_stock_deduction_from_bale(): void
    {
        $manager = $this->managerWithInventoryPermission();
        [$order, $product] = $this->paidStockIssueOrder();

        $bot = \Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->twice()->andReturn([]);

        $sms = \Mockery::mock(SmsService::class);
        $sms->shouldReceive('sendOrderPaidOnce')->once()->andReturn(true);
        $sms->shouldReceive('sendProcessingUpdateOnce')->once()->andReturn(true);

        $this->mock(BaleNotificationService::class, function ($mock): void {
            $mock->shouldReceive('notifyOrderPaid')->once();
        });

        app(BaleOrderService::class)->retryStock(
            $bot,
            $manager,
            'manager-chat',
            $order->id,
            app(OrderFulfillmentService::class),
            app(StockReservationService::class),
            $sms
        );

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'processing',
        ]);
        $this->assertNotNull($order->fresh()->stock_deducted_at);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 2]);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => 'paid_stock_issue',
            'to_status' => 'processing',
        ]);
    }

    public function test_staff_without_inventory_permission_cannot_retry_stock_deduction(): void
    {
        $staff = User::create([
            'name' => 'کارمند سفارش‌ها',
            'mobile' => '09123456781',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
        ]);
        $permission = Permission::firstOrCreate(
            ['name' => 'orders.view'],
            ['label' => 'مشاهده سفارش‌ها']
        );
        $staff->permissions()->attach($permission->id);

        [$order, $product] = $this->paidStockIssueOrder();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        app(BaleOrderService::class)->retryStock(
            \Mockery::mock(BaleBotService::class),
            $staff,
            'staff-chat',
            $order->id,
            app(OrderFulfillmentService::class),
            app(StockReservationService::class),
            \Mockery::mock(SmsService::class)
        );
    }
}
