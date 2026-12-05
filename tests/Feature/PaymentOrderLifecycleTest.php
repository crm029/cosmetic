<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\IntegrationSetting;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentOrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function paidCandidate(string $number): array
    {
        $product = Product::create([
            'name' => 'محصول پرداخت',
            'slug' => 'payment-product-'.strtolower($number),
            'price' => 120000,
            'stock' => 4,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_number' => $number,
            'customer_name' => 'مشتری پرداخت',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست پرداخت',
            'subtotal' => 240000,
            'shipping_amount' => 0,
            'total' => 240000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'payment_authority' => 'S-TEST-AUTHORITY-'.strtolower($number),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 2,
            'line_total' => 240000,
        ]);

        app(StockReservationService::class)->reserveForOrder($order);

        return [$order, $product];
    }

    public function test_payment_verification_uses_the_merchant_id_saved_with_the_authority(): void
    {
        IntegrationSetting::current()->update([
            'zarinpal_enabled' => true,
            'zarinpal_merchant_id' => '11111111-1111-1111-1111-111111111111',
            'zarinpal_environment' => 'sandbox',
        ]);

        $product = Product::create([
            'name' => 'محصول مرچنت',
            'slug' => 'merchant-snapshot-product',
            'price' => 100000,
            'stock' => 2,
            'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'CS-MERCHANT-SNAPSHOT-01',
            'customer_name' => 'مشتری مرچنت',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 1,
            'line_total' => 100000,
        ]);

        Http::fake([
            'sandbox.zarinpal.com/pg/v4/payment/request.json' => Http::response([
                'data' => ['code' => 100, 'authority' => 'S-MERCHANT-SNAPSHOT'],
                'errors' => [],
            ], 200),
            'sandbox.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => ['code' => 100, 'ref_id' => 123456789],
                'errors' => [],
            ], 200),
        ]);

        $gateway = app(\App\Services\ZarinpalService::class);
        $gateway->requestPayment($order);

        $this->assertSame('11111111-1111-1111-1111-111111111111', $order->fresh()->payment_gateway_merchant_id);

        IntegrationSetting::current()->update([
            'zarinpal_merchant_id' => '22222222-2222-2222-2222-222222222222',
        ]);

        $gateway->verify($order->fresh());

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/verify.json')
                && $request['merchant_id'] === '11111111-1111-1111-1111-111111111111';
        });
    }

    public function test_successful_gateway_callback_confirms_payment_and_deducts_stock_only_once(): void
    {
        IntegrationSetting::current()->update([
            'zarinpal_enabled' => false,
            'zarinpal_merchant_id' => '00000000-0000-0000-0000-000000000000',
            'zarinpal_environment' => 'sandbox',
        ]);

        [$order, $product] = $this->paidCandidate('CS-PAYMENT-CALLBACK-01');

        Http::fake([
            'sandbox.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => ['code' => 100, 'ref_id' => 987654321],
                'errors' => [],
            ], 200),
        ]);

        $url = route('payment.callback', [
            'Status' => 'OK',
            'Authority' => $order->payment_authority,
        ]);

        $this->get($url)->assertOk();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'paid',
            'payment_ref_id' => '987654321',
            'status' => 'processing',
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 2]);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => 'pending',
            'to_status' => 'processing',
            'actor_type' => 'payment_gateway',
        ]);

        $this->get($url)->assertOk();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 2]);
        $this->assertDatabaseCount('stock_movements', 1);
        Http::assertSentCount(1);
    }

    public function test_payment_callback_shows_result_card_then_provides_a_signed_order_invoice(): void
    {
        IntegrationSetting::current()->update([
            'zarinpal_enabled' => false,
            'zarinpal_merchant_id' => '00000000-0000-0000-0000-000000000000',
            'zarinpal_environment' => 'sandbox',
        ]);

        [$order, $product] = $this->paidCandidate('CS-INVOICE-CALLBACK-01');

        Http::fake([
            'sandbox.zarinpal.com/pg/v4/payment/verify.json' => Http::response([
                'data' => ['code' => 100, 'ref_id' => 123456789],
                'errors' => [],
            ], 200),
        ]);

        $response = $this->get(route('payment.callback', [
            'Status' => 'OK',
            'Authority' => $order->payment_authority,
        ]))->assertOk()
            ->assertViewIs('payment.result')
            ->assertSee('پرداخت با موفقیت انجام شد')
            ->assertSee('payment-redirect-countdown', false)
            ->assertSee('5000', false);

        $this->assertNotNull($order->fresh()->paid_at);
        $receiptUrl = $response->viewData('receiptUrl');
        $this->assertNotEmpty($receiptUrl);

        $this->get($receiptUrl)->assertOk()
            ->assertViewIs('orders.receipt')
            ->assertSee($order->order_number)
            ->assertSee('فاکتور و پیگیری سفارش')
            ->assertSee('مراحل سفارش')
            ->assertSee($product->name)
            ->assertSee('تأیید پرداخت')
            ->assertSee('آماده‌سازی و بسته‌بندی');

        $tamperedUrl = $receiptUrl.'&tampered=1';
        $this->get($tamperedUrl)->assertForbidden();
    }

    public function test_guest_can_retry_payment_with_signed_link_and_mobile_verification_after_unverified_cancel(): void
    {
        IntegrationSetting::current()->update([
            'zarinpal_enabled' => true,
            'zarinpal_merchant_id' => '11111111-1111-1111-1111-111111111111',
            'zarinpal_environment' => 'sandbox',
        ]);

        [$order, $product] = $this->paidCandidate('CS-GUEST-RETRY-01');

        $result = $this->get(route('payment.callback', [
            'Status' => 'NOK',
            'Authority' => $order->payment_authority,
        ]))->assertOk();

        $retryUrl = $result->viewData('retryUrl');
        $this->assertNotEmpty($retryUrl);
        $result->assertSee('payment-result-retry', false)
            ->assertDontSee('payment-redirect-countdown', false);

        Http::fake([
            'sandbox.zarinpal.com/pg/v4/payment/request.json' => Http::response([
                'data' => ['code' => 100, 'authority' => 'S-GUEST-RETRY-NEW'],
                'errors' => [],
            ], 200),
        ]);

        $this->post($retryUrl, ['mobile' => $order->mobile])
            ->assertOk()
            ->assertViewIs('payment.redirect')
            ->assertViewHas('paymentUrl', 'https://sandbox.zarinpal.com/pg/StartPay/S-GUEST-RETRY-NEW')
            ->assertViewHas('orderNumber', $order->order_number);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'unpaid',
            'payment_authority' => 'S-GUEST-RETRY-NEW',
        ]);
        $this->assertTrue(DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->whereNull('released_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->exists());
    }

    public function test_unverified_cancel_callback_preserves_authority_and_stock_reservation(): void
    {
        [$order, $product] = $this->paidCandidate('CS-PAYMENT-CALLBACK-02');

        $this->get(route('payment.callback', [
            'Status' => 'NOK',
            'Authority' => $order->payment_authority,
        ]))->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'unpaid',
            'payment_authority' => $order->payment_authority,
        ]);
        $this->assertSame(1, DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->whereNull('released_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->count());
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 4]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_customer_cannot_retry_zarinpal_for_a_card_to_card_order(): void
    {
        [$order] = $this->paidCandidate('CS-CARD-RETRY-01');
        $order->update(['payment_method' => 'card_to_card']);

        $customer = User::create([
            'name' => $order->customer_name,
            'mobile' => $order->mobile,
            'password' => 'a-secure-test-password',
            'is_admin' => false,
        ]);

        $this->actingAs($customer)->post(route('orders.pay.retry', $order), [
            'order_number' => $order->order_number,
            'mobile' => $customer->mobile,
        ])->assertNotFound();
    }

}
