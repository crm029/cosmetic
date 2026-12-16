<?php

namespace Tests\Feature;

use App\Models\IntegrationSetting;
use App\Models\Permission;
use App\Models\User;
use App\Services\Bale\BaleMenuService;
use App\Services\Bale\BaleUpdateDispatcher;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BaleMenuPermissionNavigationTest extends TestCase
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

    public function test_receipt_reviewer_can_reach_receipts_without_orders_view_permission(): void
    {
        $user = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => false,
            'bale_user_id' => '700001',
        ]);
        $user->permissions()->attach(Permission::firstOrCreate(
            ['name' => 'receipts.review'],
            ['label' => 'بررسی رسیدهای پرداخت']
        ));

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $user, '700001');

        app(BaleUpdateDispatcher::class)->dispatch([
            'update_id' => 700001,
            'callback_query' => [
                'id' => 'callback-700001',
                'from' => ['id' => 700001],
                'data' => 'menu.section.orders',
                'message' => ['chat' => ['id' => 700001, 'type' => 'private']],
            ],
        ], $bot);

        Http::assertSent(function ($request): bool {
            if (!str_ends_with($request->url(), '/sendMessage')) return false;
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return in_array('🧾 رسیدهای پرداخت', $labels, true)
                && !in_array('📋 سفارش‌های در انتظار', $labels, true);
        });
    }

    public function test_inventory_manager_can_reach_stock_adjustment_without_catalog_view_permission(): void
    {
        $user = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => false,
            'bale_user_id' => '700002',
        ]);
        $user->permissions()->attach(Permission::firstOrCreate(
            ['name' => 'inventory.manage'],
            ['label' => 'مدیریت موجودی']
        ));

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $user, '700002');

        app(BaleUpdateDispatcher::class)->dispatch([
            'update_id' => 700002,
            'callback_query' => [
                'id' => 'callback-700002',
                'from' => ['id' => 700002],
                'data' => 'menu.section.products',
                'message' => ['chat' => ['id' => 700002, 'type' => 'private']],
            ],
        ], $bot);

        Http::assertSent(function ($request): bool {
            if (!str_ends_with($request->url(), '/sendMessage')) return false;
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return in_array('📦 اصلاح موجودی', $labels, true)
                && !in_array('🔎 جست‌وجو و مشاهده محصول', $labels, true);
        });
    }
    public function test_category_manager_can_open_category_section_without_view_permission(): void
    {
        $user = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => false,
            'bale_user_id' => '700003',
        ]);
        $user->permissions()->attach(Permission::firstOrCreate(
            ['name' => 'categories.manage'],
            ['label' => 'مدیریت دسته‌بندی‌ها']
        ));

        $bot = app(BaleBotService::class);
        app(BaleMenuService::class)->send($bot, $user, '700003');

        Http::assertSent(function ($request): bool {
            if (!str_ends_with($request->url(), '/sendMessage')) return false;
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return in_array('🗂 دسته‌بندی‌ها', $labels, true);
        });

        app(BaleUpdateDispatcher::class)->dispatch([
            'update_id' => 700003,
            'callback_query' => [
                'id' => 'callback-700003',
                'from' => ['id' => 700003],
                'data' => 'menu.section.categories',
                'message' => ['chat' => ['id' => 700003, 'type' => 'private']],
            ],
        ], $bot);

        Http::assertSent(function ($request): bool {
            if (!str_ends_with($request->url(), '/sendMessage')) return false;
            $rows = data_get($request->data(), 'reply_markup.keyboard', []);
            $labels = collect($rows)->flatten(1)->pluck('text')->all();

            return in_array('➕ افزودن دسته‌بندی', $labels, true)
                && !in_array('📂 فهرست دسته‌بندی‌ها', $labels, true);
        });
    }
}
