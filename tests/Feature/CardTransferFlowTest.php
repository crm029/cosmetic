<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\DeliveryOption;
use App\Models\IntegrationSetting;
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

    private function enableCardTransfer(): void
    {
        IntegrationSetting::current()->update([
            'zarinpal_enabled' => false,
            'card_to_card_enabled' => true,
            'card_to_card_holder' => 'صاحب کارت اول',
            'card_to_card_number' => '6037991812345678',
            'card_to_card_iban' => 'IR000000000000000000000000',
            'card_to_card2_holder' => 'صاحب کارت دوم',
            'card_to_card2_number' => '6219861012345678',
            'card_to_card2_iban' => 'IR111111111111111111111111',
        ]);
    }

    private function checkoutPayload(DeliveryOption $deliveryOption): array
    {
        return [
            'customer_name' => 'مشتری آزمایشی',
            'mobile' => '09123456789',
            'recipient_is_customer' => 1,
            'delivery_option_id' => $deliveryOption->id,
            'shipping_address' => 'تهران، خیابان نمونه، کوچه آزمایش، پلاک ۱۰',
            'postal_code' => '1234567890',
        ];
    }

    public function test_card_transfer_checkout_shows_confirmation_before_creating_an_order(): void
    {
        $product = Product::create([
            'name' => 'محصول پرداخت کارت‌به‌کارت',
            'slug' => 'card-transfer-confirmation-product',
            'price' => 250000,
            'stock' => 5,
            'is_active' => true,
        ]);
        $deliveryOption = DeliveryOption::where('type', 'shipping')
            ->where('is_active', true)
            ->firstOrFail();

        $this->enableCardTransfer();

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('checkout.store'), $this->checkoutPayload($deliveryOption))
            ->assertRedirect(route('checkout.card-transfer'));

        $this->assertDatabaseCount('orders', 0);

        $this->get(route('checkout.card-transfer'))
            ->assertOk()
            ->assertViewIs('checkout.card-transfer')
            ->assertSee('مشتری آزمایشی')
            ->assertSee('صاحب کارت اول')
            ->assertSee('صاحب کارت دوم')
            ->assertSee('250,000');

        $this->assertDatabaseCount('orders', 0);

        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('value="مشتری آزمایشی"', false)
            ->assertSee('value="09123456789"', false);
    }

    public function test_card_transfer_order_is_created_only_after_receipt_upload_succeeds(): void
    {
        Storage::fake('local');

        $product = Product::create([
            'name' => 'محصول ثبت با رسید',
            'slug' => 'card-transfer-receipt-product',
            'price' => 350000,
            'stock' => 4,
            'is_active' => true,
        ]);
        $deliveryOption = DeliveryOption::where('type', 'shipping')
            ->where('is_active', true)
            ->firstOrFail();

        $this->enableCardTransfer();

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('checkout.store'), $this->checkoutPayload($deliveryOption))
            ->assertRedirect(route('checkout.card-transfer'));

        $this->assertDatabaseCount('orders', 0);

        $this->post(route('checkout.card-transfer.store'), [
            'destination_card' => 'card2',
            'receipt' => UploadedFile::fake()->image('payment-receipt.png'),
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = Order::where('mobile', '09123456789')->firstOrFail();

        $this->assertSame('card_to_card', $order->payment_method);
        $this->assertSame('card2', $order->card_to_card_destination);
        $this->assertSame('صاحب کارت دوم', $order->card_to_card_destination_holder);
        $this->assertSame('6219861012345678', $order->card_to_card_destination_number);
        $this->assertSame('pending', $order->receipt_status);
        $this->assertNotEmpty($order->receipt_path);
        $this->assertSame(350000, (int) $order->total);
        Storage::disk('local')->assertExists($order->receipt_path);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'payment_receipt.uploaded',
            'subject_type' => Order::class,
            'subject_id' => $order->id,
        ]);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('stock_reservations', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $this->assertFalse(session()->has('cart'));
        $this->assertFalse(session()->has('card_transfer_checkout'));
    }

    public function test_card_transfer_cannot_create_an_order_without_a_valid_receipt(): void
    {
        $product = Product::create([
            'name' => 'محصول بدون رسید',
            'slug' => 'card-transfer-no-receipt-product',
            'price' => 150000,
            'stock' => 3,
            'is_active' => true,
        ]);
        $deliveryOption = DeliveryOption::where('type', 'shipping')
            ->where('is_active', true)
            ->firstOrFail();

        $this->enableCardTransfer();

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('checkout.store'), $this->checkoutPayload($deliveryOption))
            ->assertRedirect(route('checkout.card-transfer'));

        $this->post(route('checkout.card-transfer.store'), [
            'destination_card' => 'card1',
        ])->assertSessionHasErrors('receipt');

        $this->assertDatabaseCount('orders', 0);
    }

}
