<?php

namespace Tests\\Feature;

use App\\Models\\ContactMessage;
use App\\Models\\SupportTicket;
use App\\Services\\Bale\\BaleNotificationService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class PublicContactFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_form_creates_a_contact_message_not_a_support_ticket(): void
    {
        $this->mock(BaleNotificationService::class, function ($mock): void {
            $mock->shouldReceive('notifyStoreManager')
                ->once()
                ->withArgs(fn (string $message): bool => str_contains($message, 'پیام جدید از فرم تماس سایت'));
        });

        $this->post(route('contact.store'), [
            'name' => 'مشتری نمونه',
            'mobile' => '09123456789',
            'email' => 'customer@example.test',
            'subject' => 'سؤال درباره محصول',
            'message' => 'لطفاً درباره موجودی این محصول راهنمایی کنید.',
        ])->assertRedirect(route('contact.index'))
          ->assertSessionHas('success');

        $this->assertDatabaseHas('contact_messages', [
            'name' => 'مشتری نمونه',
            'mobile' => '09123456789',
            'subject' => 'سؤال درباره محصول',
            'is_read' => false,
        ]);

        $this->assertSame(1, ContactMessage::count());
        $this->assertSame(0, SupportTicket::count());
    }

    public function test_contact_form_rejects_a_filled_honeypot_field(): void
    {
        $this->mock(BaleNotificationService::class, function ($mock): void {
            $mock->shouldNotReceive('notifyStoreManager');
        });

        $this->post(route('contact.store'), [
            'name' => 'مشتری نمونه',
            'message' => 'این یک پیام معتبر برای آزمون است.',
            'website' => 'spam.example',
        ])->assertSessionHasErrors('website');

        $this->assertSame(0, ContactMessage::count());
        $this->assertSame(0, SupportTicket::count());
    }
}
