<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use App\Services\Bale\BalePosService;
use App\Services\Bale\BaleNotificationService;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class BalePosUnitInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function seller(BusinessUnit $unit): User
    {
        $user = User::create([
            'name' => 'Unit seller',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => false,
        ]);
        $user->businessUnits()->attach($unit->id);
        $permissionId = Permission::where('name', 'sales.create')->value('id');
        DB::table('business_unit_user_permission')->insert([
            'business_unit_id' => $unit->id,
            'user_id' => $user->id,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_bale_pos_requires_and_uses_selected_unit_stock_for_sale(): void
    {
        $unit = BusinessUnit::create(['name' => 'Branch Bale', 'code' => 'branch-bale']);
        $seller = $this->seller($unit);
        $product = Product::create([
            'name' => 'Bale unit product',
            'slug' => 'bale-unit-product',
            'price' => 100000,
            'stock' => 50,
            'is_active' => true,
        ]);
        $stock = BusinessUnitStock::create([
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 6,
        ]);

        DB::table('bale_subscribers')->insert([
            'bale_user_id' => 'bale-unit-seller',
            'user_id' => $seller->id,
            'conversation_state' => 'pos.payment_mode',
            'conversation_data' => json_encode([
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 100000,
                'business_unit_id' => $unit->id,
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bot = Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->once();
        $notifications = Mockery::mock(BaleNotificationService::class);
        $notifications->shouldReceive('notifyAdminsAndSuperAdmins')->once();
        $this->app->instance(BaleNotificationService::class, $notifications);

        app(BalePosService::class)->choosePayment($bot, $seller, 'bale-unit-seller', 'cash');

        $this->assertSame(4, (int) $stock->fresh()->quantity);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 50]);
        $this->assertDatabaseHas('pos_sales', [
            'business_unit_id' => $unit->id,
            'total' => 200000,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'business_unit_id' => $unit->id,
            'type' => 'sale',
            'quantity' => -2,
            'source' => 'bale',
        ]);
        $this->assertDatabaseHas('orders', [
            'pickup_business_unit_id' => $unit->id,
            'payment_channel' => 'in_person',
        ]);
    }

    public function test_bale_pos_lists_unit_free_stock_for_the_selected_unit(): void
    {
        $unit = BusinessUnit::create(['name' => 'Branch Search', 'code' => 'branch-search']);
        $seller = $this->seller($unit);
        $product = Product::create([
            'name' => 'Bale unit search product',
            'slug' => 'bale-unit-search-product',
            'price' => 100000,
            'stock' => 80,
            'is_active' => true,
        ]);
        BusinessUnitStock::create([
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 3,
        ]);
        DB::table('bale_subscribers')->insert([
            'bale_user_id' => 'bale-unit-search',
            'user_id' => $seller->id,
            'conversation_state' => 'pos.search',
            'conversation_data' => json_encode(['business_unit_id' => $unit->id], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bot = Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->once()->with(
            'bale-unit-search',
            'محصول موردنظر را انتخاب کن:',
            Mockery::on(fn ($keyboard) => str_contains(json_encode($keyboard, JSON_UNESCAPED_UNICODE), 'موجودی آزاد 3'))
        );

        app(BalePosService::class)->handleInput($bot, $seller, 'bale-unit-search', 'Bale unit search product');
    }
}
