<?php

namespace Tests\Feature;

use App\Jobs\ProcessBaleUpdate;
use App\Models\IntegrationSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Bale\BaleUpdateDispatcher;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        config(['app.url' => 'https://localhost']);
        URL::forceRootUrl('https://localhost');
        URL::forceScheme('https');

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

    public function test_webhook_requests_the_users_own_phone_contact_before_linking(): void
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

        $this->assertDatabaseMissing('bale_link_tokens', ['bale_user_id' => '999']);
        $this->assertDatabaseHas('bale_subscribers', ['bale_user_id' => '999']);
        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '999'
            && data_get($request->data(), 'reply_markup.keyboard.0.0.request_contact') === true
        );
    }

    public function test_staff_to_customer_role_change_refreshes_menu_before_old_action_runs(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create(['bale_user_id' => '123456']);
        $role = Role::where('name', 'warehouse')->firstOrFail();
        $user->roles()->attach($role);

        $bot = app(BaleBotService::class);
        app(\App\Services\Bale\BaleMenuService::class)->send($bot, $user, '123456');

        $user->roles()->detach();

        $payload = [
            'update_id' => 104,
            'callback_query' => [
                'id' => 'callback-104',
                'from' => ['id' => 123456],
                'data' => 'orders.pending',
                'message' => [
                    'chat' => ['id' => 123456, 'type' => 'private'],
                ],
            ],
        ];

        app(BaleUpdateDispatcher::class)->dispatch($payload, $bot);

        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => '123456',
            'menu_role_label' => 'مشتری',
        ]);

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '123456'
            && str_contains($request['text'], 'نقش شما از')
        );

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '123456'
            && data_get($request->data(), 'reply_markup.keyboard.0.0.text') === '🛍 محصولات فروشگاه'
        );
    }

    public function test_staff_permission_change_refreshes_menu_before_old_action_runs(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create(['bale_user_id' => '654321']);
        $role = Role::where('name', 'warehouse')->firstOrFail();
        $user->roles()->attach($role);

        $permission = Permission::where('name', 'inventory.view')->firstOrFail();
        $user->permissions()->sync([$permission->id]);
        $bot = app(BaleBotService::class);
        app(\App\Services\Bale\BaleMenuService::class)->send($bot, $user, '654321');

        $user->permissions()->detach($permission->id);

        $payload = [
            'update_id' => 105,
            'callback_query' => [
                'id' => 'callback-105',
                'from' => ['id' => 654321],
                'data' => 'inventory.low',
                'message' => [
                    'chat' => ['id' => 654321, 'type' => 'private'],
                ],
            ],
        ];

        app(BaleUpdateDispatcher::class)->dispatch($payload, $bot);

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '654321'
            && str_contains($request['text'], 'دسترسی‌های نقش')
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
        $user->permissions()->sync(Permission::where('name', 'inventory.view')->pluck('id'));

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

        Http::assertSent(function ($request) {
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return str_ends_with($request->url(), '/sendMessage')
                && (string) $request['chat_id'] === '123456'
                && in_array('📉 گزارش موجودی', $labels, true);
        });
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

    public function test_start_clears_an_old_conversation_and_shows_all_superadmin_sections(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
            'bale_user_id' => '777777',
        ]);

        DB::table('bale_subscribers')->updateOrInsert(
            ['bale_user_id' => '777777'],
            [
                'user_id' => $user->id,
                'conversation_state' => 'pos.search',
                'conversation_data' => json_encode(['old_product' => 12]),
                'support_mode' => true,
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $payload = [
            'update_id' => 106,
            'message' => [
                'from' => ['id' => 777777],
                'chat' => ['id' => 777777, 'type' => 'private'],
                'text' => '/start',
            ],
        ];

        app(BaleUpdateDispatcher::class)->dispatch($payload, app(BaleBotService::class));

        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => '777777',
            'conversation_state' => null,
            'conversation_data' => null,
            'support_mode' => false,
        ]);

        Http::assertSent(function ($request) {
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return str_ends_with($request->url(), '/sendMessage')
                && (string) $request['chat_id'] === '777777'
                && in_array('📦 سفارش‌ها', $labels, true)
                && in_array('🧴 محصولات', $labels, true)
                && in_array('👤 مدیریت کارکنان', $labels, true)
                && in_array('🚀 انتشار نسخه سایت', $labels, true);
        });
    }

    public function test_superadmin_support_inbox_displays_ticket_message_and_reply_close_actions(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200)]);
        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);

        $user = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
            'bale_user_id' => '888888',
        ]);
        app(\App\Services\Bale\BaleMenuService::class)->send(app(BaleBotService::class), $user, '888888');

        $ticket = SupportTicket::create([
            'source' => 'website',
            'customer_name' => 'مشتری آزمایشی',
            'message' => 'متن پیام آزمایشی برای بررسی صندوق پشتیبانی',
            'status' => 'open',
        ]);

        $payload = [
            'update_id' => 107,
            'callback_query' => [
                'id' => 'callback-107',
                'from' => ['id' => 888888],
                'data' => 'support.open',
                'message' => ['chat' => ['id' => 888888, 'type' => 'private']],
            ],
        ];

        app(BaleUpdateDispatcher::class)->dispatch($payload, app(BaleBotService::class));

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '888888'
            && str_contains((string) $request['text'], 'متن پیام آزمایشی برای بررسی صندوق پشتیبانی')
            && str_contains(json_encode($request->data()), 'support.reply.'.$ticket->id)
            && str_contains(json_encode($request->data()), 'support.close.'.$ticket->id)
        );
    }

}
