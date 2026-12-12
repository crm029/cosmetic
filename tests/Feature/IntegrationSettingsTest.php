<?php

namespace Tests\Feature;

use App\Models\IntegrationSetting;
use App\Models\Order;
use App\Models\User;
use App\Services\SmsService;
use App\Services\ZarinpalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class IntegrationSettingsTest extends TestCase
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

    private function admin(bool $super = false): User
    {
        return User::create([
            'name' => $super ? 'سوپرادمین تست' : 'مدیر تست',
            'mobile' => $super ? '09123456780' : '09123456781',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
            'is_super_admin' => $super,
        ]);
    }

    private function smsSettings(bool $enabled = true): IntegrationSetting
    {
        return tap(IntegrationSetting::current(), fn ($settings) => $settings->update([
            'sms_enabled' => $enabled,
            'sms_endpoint' => 'https://www.0098vip.com/sendsmslink.aspx',
            'sms_sender' => '1000',
            'sms_username' => 'test-user',
            'sms_password' => 'sms-secret-for-test',
            'sms_domain' => '0098',
        ]))->fresh();
    }

    public function test_only_super_admin_can_save_provider_credentials_and_secrets_are_encrypted(): void
    {
        $super = $this->admin(true);
        $merchant = '550e8400-e29b-41d4-a716-446655440000';

        $this->actingAsAdmin($super)->put(route('admin.integrations.credentials'), [
            'sms_endpoint' => 'https://www.0098vip.com/sendsmslink.aspx',
            'sms_sender' => '1000',
            'sms_username' => 'sms-user',
            'sms_password' => 'sms-password-plain',
            'sms_domain' => '0098',
            'zarinpal_merchant_id' => $merchant,
            'zarinpal_environment' => 'sandbox',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $row = DB::table('integration_settings')->first();
        $this->assertNotSame('sms-password-plain', $row->sms_password);
        $this->assertNotSame($merchant, $row->zarinpal_merchant_id);
        $this->assertSame('sms-password-plain', IntegrationSetting::current()->sms_password);
        $this->assertSame($merchant, IntegrationSetting::current()->zarinpal_merchant_id);

        $this->actingAsAdmin($super)->get(route('admin.settings'))
            ->assertOk()
            ->assertDontSee('sms-password-plain')
            ->assertDontSee($merchant);

        $admin = $this->admin();
        $this->actingAsAdmin($admin)->put(route('admin.integrations.credentials'), [
            'sms_endpoint' => 'https://www.0098vip.com/sendsmslink.aspx',
            'sms_sender' => '1000',
            'sms_username' => 'another-user',
            'sms_password' => 'another-secret',
            'sms_domain' => '0098',
            'zarinpal_merchant_id' => $merchant,
            'zarinpal_environment' => 'sandbox',
        ])->assertForbidden();
    }

    public function test_admin_cannot_enable_sms_or_zarinpal_without_complete_credentials(): void
    {
        $admin = $this->admin();

        $this->actingAsAdmin($admin)->patch(route('admin.integrations.toggles'), [
            'sms_enabled' => 1,
            'zarinpal_enabled' => 1,
        ])->assertSessionHasErrors(['sms', 'zarinpal']);

        $this->assertFalse(IntegrationSetting::current()->sms_enabled);
        $this->assertFalse(IntegrationSetting::current()->zarinpal_enabled);
    }

    public function test_regular_admin_can_only_toggle_integrations_after_super_admin_configures_them(): void
    {
        $this->smsSettings(false);
        IntegrationSetting::current()->update([
            'zarinpal_merchant_id' => '00000000-0000-0000-0000-000000000000',
            'zarinpal_environment' => 'sandbox',
        ]);

        $admin = $this->admin();
        $this->actingAsAdmin($admin)->patch(route('admin.integrations.toggles'), [
            'sms_enabled' => 1,
            'zarinpal_enabled' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue(IntegrationSetting::current()->fresh()->sms_enabled);
        $this->assertTrue(IntegrationSetting::current()->fresh()->zarinpal_enabled);
    }

    public function test_sms_toggle_is_enforced_by_the_service_not_only_the_admin_interface(): void
    {
        $this->smsSettings(false);
        Http::fake();

        $this->assertFalse(app(SmsService::class)->sendMessageToMobile('09123456789', 'پیام آزمایشی'));
        Http::assertNothingSent();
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

    public function test_order_sms_templates_never_exceed_64_characters(): void
    {
        $this->smsSettings(true);
        Http::fake(['www.0098vip.com/*' => Http::response('0', 200)]);

        $user = $this->verifiedCustomer('09123456789');
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => str_repeat('A', 40),
            'customer_name' => 'مشتری تست',
            'mobile' => '09123456789',
            'recipient_mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'delivered',
            'payment_status' => 'paid',
        ]);

        $sms = app(SmsService::class);
        $this->assertTrue($sms->sendOrderPaidOnce($order));
        $this->assertTrue($sms->sendProcessingUpdateOnce($order->fresh()));
        $this->assertTrue($sms->sendShippingHandoffOnce($order->fresh()));
        $this->assertTrue($sms->sendShipmentUpdateOnce($order->fresh()));
        $this->assertTrue($sms->sendDeliveryUpdateOnce($order->fresh()));

        Http::assertSentCount(5);
        Http::assertSent(function ($request) {
            return mb_strlen((string) ($request->data()['TEXT'] ?? ''), 'UTF-8') <= 64;
        });
    }

    public function test_new_zarinpal_payment_is_blocked_when_gateway_is_disabled(): void
    {
        IntegrationSetting::current()->update([
            'zarinpal_enabled' => false,
            'zarinpal_merchant_id' => '00000000-0000-0000-0000-000000000000',
            'zarinpal_environment' => 'sandbox',
        ]);

        $order = Order::create([
            'order_number' => 'CS-ZP-DISABLED-01',
            'customer_name' => 'مشتری تست',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('درگاه زرین‌پال در حال حاضر غیرفعال است.');
        app(ZarinpalService::class)->requestPayment($order);
    }
}
