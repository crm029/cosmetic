<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CardTransferFlowTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $extra = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'CS-CARD-TRANSFER-01',
            'customer_name' => 'مشتری کارت‌به‌کارت',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_method' => 'card_to_card',
            'payment_channel' => 'online',
        ], $extra));
    }

    public function test_customer_can_upload_receipt_to_private_storage_using_signed_link(): void
    {
        Storage::fake('local');
        $order = $this->order();
        $url = URL::temporarySignedRoute('orders.card-transfer.receipt', now()->addDay(), [
            'order' => $order->order_number,
        ]);

        $this->post($url, [
            'receipt' => UploadedFile::fake()->image('payment-receipt.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('pending', $order->receipt_status);
        $this->assertNotEmpty($order->receipt_path);
        Storage::disk('local')->assertExists($order->receipt_path);
    }

    public function test_admin_approval_confirms_payment_and_deducts_inventory_once(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::create([
            'name' => 'کرم پرداختی', 'slug' => 'card-paid-cream',
            'price' => 100000, 'stock' => 4, 'is_active' => true,
        ]);
        $order = $this->order([
            'receipt_path' => 'payment-receipts/1/receipt.png',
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

        $this->actingAsAdmin($admin)->post(route('admin.orders.receipt-review', $order), [
            'decision' => 'approve',
            'note' => 'مبلغ با گردش حساب تطبیق داده شد.',
        ])->assertRedirect(route('admin.orders.show', $order))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'paid',
            'receipt_status' => 'approved',
            'status' => 'processing',
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 3]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'order_id' => $order->id,
            'type' => 'sale',
            'quantity' => -1,
        ]);
    }
}
