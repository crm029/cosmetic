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
