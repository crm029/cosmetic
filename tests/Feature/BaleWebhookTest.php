<?php

namespace Tests\Feature;

use App\Models\IntegrationSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BaleWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_register_webhook_before_enabling_message_processing(): void
    {
        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => false,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $superadmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);

        $this->actingAsAdmin($superadmin)
            ->post(route('admin.integrations.bale.register'))
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/setWebhook')
            && str_contains($request['url'], '/integrations/bale/webhook/')
        );
    }

    public function test_webhook_rejects_an_incorrect_secret(): void
    {
        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $this->postJson('/integrations/bale/webhook/'.str_repeat('b', 40), [
            'message' => ['from' => ['id' => 123], 'chat' => ['id' => 123], 'text' => '/start'],
        ])->assertNotFound();
    }

    public function test_linked_active_staff_receives_permission_aware_menu(): void
    {
        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create(['bale_user_id' => '123456']);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());

        $this->postJson('/integrations/bale/webhook/'.str_repeat('a', 40), [
            'update_id' => 1,
            'message' => [
                'from' => ['id' => 123456],
                'chat' => ['id' => 123456, 'type' => 'private'],
                'text' => '/start',
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === 123456
            && isset($request['reply_markup']['inline_keyboard'])
        );
    }

    public function test_unlinked_user_does_not_receive_operational_data(): void
    {
        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $this->postJson('/integrations/bale/webhook/'.str_repeat('a', 40), [
            'message' => [
                'from' => ['id' => 999],
                'chat' => ['id' => 999, 'type' => 'private'],
                'text' => '/start',
            ],
        ])->assertOk();

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && str_contains($request['text'], 'متصل نیست')
        );
    }

    public function test_linked_staff_cannot_receive_operational_data_in_a_group_chat(): void
    {
        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create(['bale_user_id' => '123456']);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());

        $this->postJson('/integrations/bale/webhook/'.str_repeat('a', 40), [
            'update_id' => 2,
            'message' => [
                'from' => ['id' => 123456],
                'chat' => ['id' => -100123, 'type' => 'group'],
                'text' => '/start',
            ],
        ])->assertOk()->assertJson(['ok' => true]);

        Http::assertNothingSent();
        $this->assertDatabaseMissing('admin_audit_logs', [
            'user_id' => $user->id,
            'source' => 'bale',
        ]);
    }

}
