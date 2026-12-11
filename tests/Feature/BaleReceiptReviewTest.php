<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use App\Services\BaleBotService;
use App\Services\OrderFulfillmentService;
use App\Services\Bale\BaleReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BaleReceiptReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_bale_receipt_approval_does_not_claim_preparation_when_stock_deduction_fails(): void
    {
        $manager = User::create([
            'name' => 'مدیر رسیدها',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
        ]);
        $permission = Permission::where('name', 'receipts.review')->firstOrFail();
        $manager->permissions()->attach($permission->id);

        $product = Product::create([
            'name' => 'محصول بدون موجودی',
            'slug' => 'bale-receipt-no-stock',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => 'CS-BALE-RECEIPT-STOCK-01',
            'customer_name' => 'مشتری تست',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'card_to_card',
            'receipt_path' => 'payment-receipts/test/receipt.png',
            'receipt_status' => 'pending',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
        ]);

        $bot = \Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')
            ->once()
            ->withArgs(fn ($chatId, $message): bool =>
                (string) $chatId === 'admin-chat'
                && str_contains($message, 'پرداخت سفارش')
                && str_contains($message, 'کسر موجودی انجام نشد')
                && !str_contains($message, 'برای آماده‌سازی ارسال شد')
            )
            ->andReturn([]);

        app(BaleReceiptService::class)->reviewFromBale(
            $bot,
            $manager,
            'admin-chat',
            $order->id,
            'approve',
            app(OrderFulfillmentService::class)
        );

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'paid',
            'receipt_status' => 'approved',
            'status' => 'paid_stock_issue',
            'stock_deducted_at' => null,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'source' => 'bale',
            'action' => 'payment_receipt.approved',
            'subject_type' => Order::class,
            'subject_id' => $order->id,
        ]);
        $this->assertDatabaseCount('stock_movements', 0);
    }
}
