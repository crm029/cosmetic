<?php

namespace Tests\Feature;

use App\Models\SupportTicket;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BaleSupportAccessTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(): SupportTicket
    {
        return SupportTicket::create([
            'source' => 'website',
            'customer_name' => 'مشتری پشتیبانی',
            'mobile' => '09123456789',
            'subject' => 'پیگیری سفارش',
            'message' => 'برای پیگیری سفارش خودم راهنمایی می‌خواهم.',
            'status' => 'open',
        ]);
    }

    public function test_super_admin_can_view_and_reply_to_shared_support_tickets(): void
    {
        $superAdmin = User::create([
            'name' => 'مدیر کل',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
            'is_super_admin' => true,
        ]);
        $ticket = $this->ticket();

        $this->mock(NotificationDispatcher::class, function ($mock): void {
            $mock->shouldReceive('dispatch')->once()->andReturn([
                'sent' => false,
                'channel' => null,
                'bale_error' => 'not_linked',
                'sms_error' => 'mobile_missing_or_invalid',
            ]);
        });

        $this->actingAsAdmin($superAdmin)
            ->get(route('admin.bale.support'))
            ->assertOk()
            ->assertSee('صندوق مشترک پشتیبانی');

        $this->post(route('admin.bale.support.reply', $ticket), [
            'reply' => 'پاسخ مدیر کل به درخواست شما',
        ])->assertRedirect()
          ->assertSessionHas('warning');

        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'status' => 'answered',
            'reply' => 'پاسخ مدیر کل به درخواست شما',
            'replied_by' => $superAdmin->id,
        ]);
    }

    public function test_legacy_admin_without_an_explicit_admin_role_can_view_shared_support_inbox(): void
    {
        $admin = User::create([
            'name' => 'مدیر قدیمی',
            'mobile' => '09123456781',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
        ]);

        $this->actingAsAdmin($admin)
            ->get(route('admin.bale.support'))
            ->assertOk()
            ->assertSee('صندوق مشترک پشتیبانی');
    }
}
