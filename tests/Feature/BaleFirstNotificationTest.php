<?php

namespace Tests\Feature;

use App\Models\User;
use App\Jobs\SendDeferredSmsNotification;
use App\Services\BaleBotService;
use App\Services\NotificationDispatcher;
use App\Services\SmsService;
use App\Services\VerificationCodeDeliveryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class BaleFirstNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function subscriber(User $user, string $chatId, bool $marketing = false): void
    {
        DB::table('bale_subscribers')->insert([
            'bale_user_id' => $chatId,
            'user_id' => $user->id,
            'mobile' => $user->mobile,
            'marketing_opt_in' => $marketing,
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function verifyMobile(User $user): void
    {
        DB::table('phone_verifications')->insert([
            'mobile' => $user->mobile,
            'purpose' => 'login',
            'code_hash' => bcrypt('123456'),
            'expires_at' => now()->addMinutes(5),
            'consumed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_daytime_notification_uses_bale_without_duplicate_sms(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00:00', 'Asia/Tehran'));
        $user = User::factory()->create(['mobile' => '09123456789', 'bale_user_id' => 'bale-100']);
        $this->subscriber($user, 'bale-100');

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessage')->once()->with('bale-100', 'Order update')->andReturn([]);
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(NotificationDispatcher::class)->dispatch($user, $user->mobile, 'order:100:paid', 'Order update');

        $this->assertTrue($result['sent']);
        $this->assertSame('bale', $result['channel']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:100:paid',
            'channel' => 'bale',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:100:paid',
            'channel' => 'sms',
            'status' => 'skipped',
            'last_error' => 'bale_delivered',
        ]);
    }

    public function test_daytime_sms_is_fallback_when_bale_is_unavailable(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 13:00:00', 'Asia/Tehran'));
        $user = User::factory()->create(['mobile' => '09123456789', 'bale_user_id' => 'bale-200']);
        $this->subscriber($user, 'bale-200');
        $this->verifyMobile($user);

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessage')->once()->andThrow(new RuntimeException('Bale unavailable'));
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessageToMobile')->once()->with('09123456789', 'Order update')->andReturn(true);
        });

        $result = app(NotificationDispatcher::class)->dispatch($user, $user->mobile, 'order:200:paid', 'Order update');

        $this->assertTrue($result['sent']);
        $this->assertSame('sms', $result['channel']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:200:paid',
            'channel' => 'sms',
            'status' => 'sent',
        ]);
    }

    public function test_non_otp_sms_is_queued_until_eight_am_during_quiet_hours(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:30:00', 'Asia/Tehran'));
        $user = User::factory()->create(['mobile' => '09123456789']);
        $this->verifyMobile($user);

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessage');
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(NotificationDispatcher::class)->dispatch($user, $user->mobile, 'order:300:status', 'Order update');

        $this->assertTrue($result['sent']);
        $this->assertSame('queued', $result['channel']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:300:status',
            'channel' => 'sms',
            'status' => 'queued',
        ]);
        $this->assertSame(
            '2026-12-12 08:00:00',
            DB::table('notification_deliveries')->where('event_key', 'order:300:status')->where('channel', 'sms')->value('available_at')
        );
    }

    public function test_otp_sms_is_never_queued_during_quiet_hours(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:30:00', 'Asia/Tehran'));

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessage');
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(VerificationCodeDeliveryService::class)->deliver(
            '09123456789',
            '123456',
            'کد ورود',
            'sms'
        );

        $this->assertFalse($result['sent']);
        $this->assertStringContainsString('۸ صبح تا ۱۰ شب', $result['message']);
        $this->assertDatabaseCount('notification_deliveries', 0);
    }

    public function test_order_sms_fallback_is_blocked_without_a_verified_account_mobile(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 13:00:00', 'Asia/Tehran'));
        $user = User::factory()->create(['mobile' => '09123456789', 'bale_user_id' => 'bale-unverified']);
        $this->subscriber($user, 'bale-unverified');

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessage')->once()->andThrow(new RuntimeException('Bale unavailable'));
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(NotificationDispatcher::class)->dispatch($user, $user->mobile, 'order:unverified:paid', 'Order update');

        $this->assertFalse($result['sent']);
        $this->assertSame('mobile_not_verified', $result['sms_error']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:unverified:paid',
            'channel' => 'sms',
            'status' => 'failed',
            'last_error' => 'mobile_not_verified',
        ]);
    }

    public function test_deferred_sms_is_cancelled_if_account_mobile_is_not_verified(): void
    {
        $user = User::factory()->create(['mobile' => '09123456789']);
        DB::table('notification_deliveries')->insert([
            'event_key' => 'order:queued-unverified',
            'channel' => 'sms',
            'status' => 'queued',
            'user_id' => $user->id,
            'mobile_suffix' => '789',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        app(SendDeferredSmsNotification::class, [
            'eventKey' => 'order:queued-unverified',
            'mobile' => '09123456789',
            'message' => 'Order update',
        ])->handle(app(SmsService::class));

        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:queued-unverified',
            'channel' => 'sms',
            'status' => 'failed',
            'last_error' => 'mobile_not_verified',
        ]);
    }

    public function test_otp_uses_bale_at_night_and_never_falls_back_to_sms(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:30:00', 'Asia/Tehran'));
        $user = User::factory()->create(['mobile' => '09123456789']);
        $this->subscriber($user, 'bale-400');

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessage')->once()->with(
                'bale-400',
                "کد ورود\nکد تأیید شما: 123456\nاین کد تا ۵ دقیقه معتبر است. آن را در سایت وارد کنید."
            )->andReturn([]);
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(VerificationCodeDeliveryService::class)->deliver('09123456789', '123456', 'کد ورود');

        $this->assertTrue($result['sent']);
        $this->assertSame('bale', $result['channel']);
    }

    public function test_daytime_otp_uses_bale_first_and_sms_fallback(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00:00', 'Asia/Tehran'));

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessage');
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessageToMobile')->once()->with('09123456789', 'کد ورود: 123456')->andReturn(true);
        });

        $result = app(VerificationCodeDeliveryService::class)->deliver('09123456789', '123456', 'کد ورود');

        $this->assertTrue($result['sent']);
        $this->assertSame('sms', $result['channel']);
    }
}
