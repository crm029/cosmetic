<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BaleBotService;
use App\Services\NotificationDispatcher;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class NotificationDispatcherTest extends TestCase
{
    use RefreshDatabase;

    private function subscriber(User $user, string $chatId, bool $marketingOptIn = false): void
    {
        DB::table('bale_subscribers')->insert([
            'bale_user_id' => $chatId,
            'user_id' => $user->id,
            'mobile' => $user->mobile,
            'marketing_opt_in' => $marketingOptIn,
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_successful_bale_delivery_does_not_send_duplicate_sms(): void
    {
        $user = User::factory()->create([
            'mobile' => '09123456789',
            'bale_user_id' => 'bale-100',
        ]);
        $this->subscriber($user, 'bale-100');

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessage')->once()->with('bale-100', 'Order update')->andReturn([]);
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $dispatcher = app(NotificationDispatcher::class);
        $first = $dispatcher->dispatch($user, $user->mobile, 'order:100:paid', 'Order update');
        $second = $dispatcher->dispatch($user, $user->mobile, 'order:100:paid', 'Order update');

        $this->assertTrue($first['sent']);
        $this->assertSame('bale', $first['channel']);
        $this->assertTrue($second['sent']);
        $this->assertSame('bale', $second['channel']);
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

    public function test_sms_is_used_when_bale_delivery_fails(): void
    {
        $user = User::factory()->create([
            'mobile' => '09123456789',
            'bale_user_id' => 'bale-200',
        ]);
        $this->subscriber($user, 'bale-200');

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
            'channel' => 'bale',
            'status' => 'failed',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:200:paid',
            'channel' => 'sms',
            'status' => 'sent',
        ]);
    }

    public function test_marketing_messages_require_explicit_channel_consent(): void
    {
        $user = User::factory()->create([
            'mobile' => '09123456789',
            'bale_user_id' => 'bale-300',
            'sms_marketing_opt_in' => false,
        ]);
        $this->subscriber($user, 'bale-300', false);

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessage');
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(NotificationDispatcher::class)->dispatch(
            $user,
            $user->mobile,
            'campaign:300',
            'Special offer',
            true
        );

        $this->assertFalse($result['sent']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'campaign:300',
            'channel' => 'bale',
            'status' => 'skipped',
            'last_error' => 'marketing_opt_in_required',
        ]);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'campaign:300',
            'channel' => 'sms',
            'status' => 'skipped',
            'last_error' => 'marketing_opt_in_required',
        ]);
    }

    public function test_explicit_sms_choice_does_not_attempt_bale(): void
    {
        $user = User::factory()->create(['mobile' => '09123456789']);

        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessage');
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('sendMessageToMobile')->once()->with('09123456789', 'OTP code')->andReturn(true);
        });

        $result = app(NotificationDispatcher::class)->dispatch(
            $user,
            $user->mobile,
            'otp:explicit-sms',
            'OTP code',
            false,
            'sms'
        );

        $this->assertTrue($result['sent']);
        $this->assertSame('sms', $result['channel']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'otp:explicit-sms',
            'channel' => 'bale',
            'status' => 'skipped',
            'last_error' => 'user_selected_sms',
        ]);
    }

    public function test_unverified_mobile_is_logged_without_sending_sms(): void
    {
        $this->mock(BaleBotService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessage');
        });
        $this->mock(SmsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('sendMessageToMobile');
        });

        $result = app(NotificationDispatcher::class)->dispatch(
            null,
            null,
            'order:400:paid',
            'Order update',
            false,
            'bale',
            '09123456789'
        );

        $this->assertFalse($result['sent']);
        $this->assertDatabaseHas('notification_deliveries', [
            'event_key' => 'order:400:paid',
            'channel' => 'sms',
            'status' => 'failed',
            'last_error' => 'mobile_missing_or_unverified',
        ]);
    }

}
