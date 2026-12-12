<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\IntegrationSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderDeliveryNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-12-11 12:00:00', 'Asia/Tehran'));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function verifiedCustomer(string $mobile): User
    {
        $user = User::factory()->create(['mobile' => $mobile]);
        DB::table('phone_verifications')->insert([
            'mobile' => $mobile,
            'purpose' => 'login',
            'code_hash' => bcrypt('123456'),
            'expires_at' => now()->addMinutes(5),
            'consumed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_delivery_confirmation_sms_is_sent_only_once(): void
    {
        IntegrationSetting::current()->update(['sms_enabled'=>true,'sms_endpoint'=>'https://www.0098vip.com/sendsmslink.aspx','sms_username'=>'test-user','sms_password'=>'test-password','sms_sender'=>'1000','sms_domain'=>'0098']);
        Http::fake(['www.0098vip.com/*' => Http::response('0', 200)]);

        $user = $this->verifiedCustomer('09123456780');
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'CS-DELIVERY-SMS-001',
            'customer_name' => 'خریدار پیامکی',
            'mobile' => '09123456780',
            'recipient_name' => 'گیرنده پیامکی',
            'recipient_mobile' => '09123456783',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);

        $service = app(SmsService::class);

        $this->assertTrue($service->sendDeliveryUpdateOnce($order));
        $this->assertFalse($service->sendDeliveryUpdateOnce($order->fresh()));
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            return ($query['TO'] ?? null) === '09123456780';
        });
        $this->assertNotNull($order->fresh()->delivery_sms_sent_at);
        $this->assertNull($order->fresh()->delivery_sms_claimed_at);
    }
    public function test_admin_can_retry_a_failed_delivery_sms_without_duplicate_successful_messages(): void
    {
        IntegrationSetting::current()->update(['sms_enabled'=>true,'sms_endpoint'=>'https://www.0098vip.com/sendsmslink.aspx','sms_username'=>'test-user','sms_password'=>'test-password','sms_sender'=>'1000','sms_domain'=>'0098']);
        Http::fake([
            'www.0098vip.com/*' => Http::sequence()
                ->push('temporary provider error', 200)
                ->push('0', 200),
        ]);

        $admin = User::create([
            'name' => 'مدیر پیامک',
            'mobile' => '09123456781',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
        ]);
        $user = $this->verifiedCustomer('09123456780');
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'CS-DELIVERY-SMS-RETRY',
            'customer_name' => 'خریدار پیامکی',
            'mobile' => '09123456780',
            'recipient_name' => 'گیرنده پیامکی',
            'recipient_mobile' => '09123456783',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);

        $this->actingAsAdmin($admin)
            ->post(route('admin.orders.sms.retry', [$order, 'delivery']))
            ->assertSessionHasErrors('sms');
        $this->assertNull($order->fresh()->delivery_sms_sent_at);

        $this->actingAsAdmin($admin)
            ->post(route('admin.orders.sms.retry', [$order, 'delivery']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertNotNull($order->fresh()->delivery_sms_sent_at);
        $this->assertNull($order->fresh()->delivery_sms_claimed_at);

        $this->actingAsAdmin($admin)
            ->post(route('admin.orders.sms.retry', [$order, 'delivery']))
            ->assertSessionHas('success');
        Http::assertSentCount(2);
    }

    public function test_status_sms_is_not_sent_to_buyer_when_recipient_mobile_is_missing(): void
    {
        IntegrationSetting::current()->update(['sms_enabled'=>true,'sms_endpoint'=>'https://www.0098vip.com/sendsmslink.aspx','sms_username'=>'test-user','sms_password'=>'test-password','sms_sender'=>'1000','sms_domain'=>'0098']);
        Http::fake(['www.0098vip.com/*' => Http::response('0', 200)]);

        $order = Order::create([
            'order_number' => 'CS-RECIPIENT-SMS-ONLY',
            'customer_name' => 'خریدار بدون گیرنده',
            'mobile' => '09123456780',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);

        $this->assertFalse(app(SmsService::class)->sendDeliveryUpdateOnce($order));
        Http::assertNothingSent();
        $this->assertNull($order->fresh()->delivery_sms_sent_at);
    }

    public function test_admin_cannot_retry_a_shipment_sms_before_order_is_shipped(): void
    {
        $admin = User::create([
            'name' => 'مدیر پیامک',
            'mobile' => '09123456782',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
        ]);
        $order = Order::create([
            'order_number' => 'CS-DELIVERY-SMS-GUARD',
            'customer_name' => 'مشتری پیامکی',
            'mobile' => '09123456780',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'processing',
            'payment_status' => 'paid',
        ]);

        $this->actingAsAdmin($admin)
            ->post(route('admin.orders.sms.retry', [$order, 'shipment']))
            ->assertSessionHasErrors('sms');
        Http::assertNothingSent();
    }

}
