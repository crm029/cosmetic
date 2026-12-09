<?php

namespace Tests\Feature;

use App\Jobs\ProcessBaleUpdate;
use App\Models\IntegrationSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Bale\BaleUpdateDispatcher;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class BaleWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_register_webhook_before_enabling_message_processing(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        config(['app.url' => 'https://localhost']);\n        URL::forceRootUrl('https://localhost');\n        URL::forceScheme('https');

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
            'update_id' => 100,
            'message' => ['from' => ['id' => 123], 'chat' => ['id' => 123], 'text' => '/start'],
        ])->assertNotFound();
    }

    public function test_webhook_queues_a_link_flow_for_unlinked_users(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        Queue::fake();

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $payload = [
            'update_id' => 101,
            'message' => [
                'from' => ['id' => 999],
                'chat' => ['id' => 999, 'type' => 'private'],
                'text' => '/start',
            ],
        ];

        $this->postJson('/integrations/bale/webhook/'.str_repeat('a', 40), $payload)
            ->assertOk()->assertJson(['ok' => true]);

        Queue::assertPushed(ProcessBaleUpdate::class);
        (new ProcessBaleUpdate(101, $payload))->handle(
            app(BaleUpdateDispatcher::class),
            app(BaleBotService::class)
        );

        $this->assertDatabaseHas('bale_link_tokens', ['bale_user_id' => '999']);
        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === '999'
            && str_contains($request['text'], '/bale/connect/')
        );
    }

    public function test_linked_active_staff_receives_permission_aware_menu(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        Queue::fake();

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create(['bale_user_id' => '123456']);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());

        $payload = [
            'update_id' => 102,
            'message' => [
                'from' => ['id' => 123456],
                'chat' => ['id' => 123456, 'type' => 'private'],
                'text' => '/start',
            ],
        ];

        $this->postJson('/integrations/bale/webhook/'.str_repeat('a', 40), $payload)
            ->assertOk()->assertJson(['ok' => true]);

        Queue::assertPushed(ProcessBaleUpdate::class);
        (new ProcessBaleUpdate(102, $payload))->handle(
            app(BaleUpdateDispatcher::class),
            app(BaleBotService::class)
        );

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '123456'
            && isset($request['reply_markup']['inline_keyboard'])
        );
    }

    public function test_linked_staff_cannot_receive_operational_data_in_a_group_chat(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        Queue::fake();

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create(['bale_user_id' => '123456']);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());

        $payload = [
            'update_id' => 103,
            'message' => [
                'from' => ['id' => 123456],
                'chat' => ['id' => -100123, 'type' => 'group'],
                'text' => '/start',
            ],
        ];

        $this->postJson('/integrations/bale/webhook/'.str_repeat('a', 40), $payload)
            ->assertOk()->assertJson(['ok' => true]);

        (new ProcessBaleUpdate(103, $payload))->handle(
            app(BaleUpdateDispatcher::class),
            app(BaleBotService::class)
        );

        Http::assertNothingSent();
        $this->assertDatabaseMissing('admin_audit_logs', [
            'user_id' => $user->id,
            'source' => 'bale',
        ]);
    }
}
