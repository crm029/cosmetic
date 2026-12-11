<?php

namespace Tests\Feature;

use App\Models\IntegrationSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Bale\BaleMenuService;
use App\Services\Bale\BaleUpdateDispatcher;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BaleStaffCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []], 200),
        ]);

        IntegrationSetting::current()->update([
            'bale_bot_enabled' => true,
            'bale_bot_token' => 'test-token',
            'bale_webhook_secret' => str_repeat('a', 40),
        ]);
    }

    public function test_superadmin_can_create_a_warehouse_staff_account_from_bale(): void
    {
        $actor = User::factory()->create([
            'name' => 'مدیر کل',
            'is_admin' => true,
            'is_super_admin' => true,
            'bale_user_id' => '777777',
        ]);

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $actor, '777777');
        $dispatcher = app(BaleUpdateDispatcher::class);

        $this->dispatchCallback($dispatcher, $bot, '777777', 'staff.create', 1);
        $this->dispatchCallback($dispatcher, $bot, '777777', 'staff.create.role.warehouse', 2);
        $this->dispatchMessage($dispatcher, $bot, '777777', 'کارمند آزمایشی', 3);
        $this->dispatchMessage($dispatcher, $bot, '777777', '۰۹۱۲۳۴۵۶۷۸۹', 4);

        $staff = User::where('mobile', '09123456789')->firstOrFail();

        $this->assertSame('کارمند آزمایشی', $staff->name);
        $this->assertTrue($staff->is_active);
        $this->assertFalse($staff->is_admin);
        $this->assertFalse($staff->is_super_admin);
        $this->assertTrue($staff->hasRole('warehouse'));
        $this->assertTrue($staff->hasPermission('catalog.view'));
        $this->assertTrue($staff->hasPermission('inventory.manage'));
        $this->assertFalse($staff->hasPermission('users.manage'));
        $this->assertFalse($staff->hasPermission('security.manage'));

        $this->assertDatabaseHas('admin_audit_logs', [
            'user_id' => $actor->id,
            'source' => 'bale',
            'action' => 'staff.created',
            'subject_type' => User::class,
            'subject_id' => $staff->id,
        ]);

        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => '777777',
            'conversation_state' => null,
        ]);

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '777777'
            && str_contains((string) $request['text'], 'رمز عبور موقت')
        );
    }

    public function test_unlinked_staff_receives_a_one_time_authenticated_link_without_auto_linking(): void
    {
        $staff = User::factory()->create([
            'mobile' => '09123456789',
            'is_admin' => false,
            'is_super_admin' => false,
        ]);
        $staff->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());

        $bot = app(BaleBotService::class);
        $dispatcher = app(BaleUpdateDispatcher::class);

        $this->dispatchMessage($dispatcher, $bot, '444444', '/start', 40);
        $dispatcher->dispatch([
            'update_id' => 41,
            'message' => [
                'from' => ['id' => 444444, 'first_name' => 'کارمند'],
                'chat' => ['id' => 444444, 'type' => 'private'],
                'contact' => ['user_id' => 444444, 'phone_number' => '+989123456789'],
            ],
        ], $bot);

        $this->assertNull($staff->fresh()->bale_user_id);
        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => '444444',
            'user_id' => null,
            'mobile' => '09123456789',
        ]);
        $this->assertDatabaseHas('bale_link_tokens', [
            'bale_user_id' => '444444',
            'consumed_at' => null,
        ]);

        Http::assertSent(fn ($request) =>
            str_ends_with($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '444444'
            && str_contains((string) $request['text'], '۱۵ دقیقه')
            && str_contains((string) data_get($request->data(), 'reply_markup.inline_keyboard.0.0.url', ''), '/bale/connect/')
        );
    }

    public function test_existing_mobile_number_cannot_be_duplicated_as_a_new_staff_account(): void
    {
        $actor = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
            'bale_user_id' => '888888',
        ]);
        User::factory()->create(['mobile' => '09123456789']);

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $actor, '888888');
        $dispatcher = app(BaleUpdateDispatcher::class);

        $this->dispatchCallback($dispatcher, $bot, '888888', 'staff.create', 10);
        $this->dispatchCallback($dispatcher, $bot, '888888', 'staff.create.role.seller', 11);
        $this->dispatchMessage($dispatcher, $bot, '888888', 'فروشنده آزمایشی', 12);
        $this->dispatchMessage($dispatcher, $bot, '888888', '09123456789', 13);

        $this->assertSame(1, User::where('mobile', '09123456789')->count());
        $this->assertDatabaseMissing('admin_audit_logs', [
            'user_id' => $actor->id,
            'action' => 'staff.created',
        ]);
    }

    public function test_non_superadmin_only_delegates_permissions_they_already_have(): void
    {
        $actor = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'bale_user_id' => '666666',
        ]);
        $actor->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());
        $actor->permissions()->sync([
            Permission::where('name', 'users.manage')->value('id'),
            Permission::where('name', 'catalog.view')->value('id'),
        ]);

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $actor, '666666');
        $dispatcher = app(BaleUpdateDispatcher::class);

        $this->dispatchCallback($dispatcher, $bot, '666666', 'staff.create', 30);
        $this->dispatchCallback($dispatcher, $bot, '666666', 'staff.create.role.seller', 31);
        $this->dispatchMessage($dispatcher, $bot, '666666', 'فروشنده محدود', 32);
        $this->dispatchMessage($dispatcher, $bot, '666666', '09123456780', 33);

        $staff = User::where('mobile', '09123456780')->firstOrFail();

        $this->assertTrue($staff->hasPermission('catalog.view'));
        $this->assertFalse($staff->hasPermission('inventory.view'));
        $this->assertFalse($staff->hasPermission('sales.create'));
        $this->assertFalse($staff->hasPermission('users.manage'));
        $this->assertFalse($staff->hasPermission('security.manage'));
    }

    public function test_bale_product_menu_does_not_offer_product_creation(): void
    {
        $actor = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
            'bale_user_id' => '555555',
        ]);

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->submenu($bot, $actor, '555555', 'products');

        Http::assertSent(function ($request) {
            if (!str_ends_with($request->url(), '/sendMessage')) return false;
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return in_array('🔎 جست‌وجو و مشاهده محصول', $labels, true)
                && !in_array('➕ افزودن محصول', $labels, true);
        });
    }

    public function test_non_superadmin_cannot_create_an_admin_role_from_bale(): void
    {
        $actor = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'bale_user_id' => '999999',
        ]);
        $actor->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());
        $manageUsers = Permission::where('name', 'users.manage')->firstOrFail();
        $actor->permissions()->attach($manageUsers);

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $actor, '999999');
        $dispatcher = app(BaleUpdateDispatcher::class);

        $this->dispatchCallback($dispatcher, $bot, '999999', 'staff.create.role.admin', 20);

        $this->assertDatabaseMissing('bale_subscribers', [
            'bale_user_id' => '999999',
            'conversation_state' => 'staff.create.input',
        ]);
        $this->assertSame(0, User::where('is_admin', false)->whereHas('roles', fn ($query) => $query->where('name', 'admin'))->count());
    }

    private function dispatchCallback(BaleUpdateDispatcher $dispatcher, BaleBotService $bot, string $senderId, string $action, int $updateId): void
    {
        $dispatcher->dispatch([
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'callback-'.$updateId,
                'from' => ['id' => (int) $senderId],
                'data' => $action,
                'message' => ['chat' => ['id' => (int) $senderId, 'type' => 'private']],
            ],
        ], $bot);
    }

    private function dispatchMessage(BaleUpdateDispatcher $dispatcher, BaleBotService $bot, string $senderId, string $text, int $updateId): void
    {
        $dispatcher->dispatch([
            'update_id' => $updateId,
            'message' => [
                'from' => ['id' => (int) $senderId, 'first_name' => 'مدیر'],
                'chat' => ['id' => (int) $senderId, 'type' => 'private'],
                'text' => $text,
            ],
        ], $bot);
    }
}
