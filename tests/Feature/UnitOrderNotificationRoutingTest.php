<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemFulfillment;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Bale\BaleNotificationService;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class UnitOrderNotificationRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function warehouse(string $name, BusinessUnit $unit, string $chatId): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'is_admin' => false,
            'is_super_admin' => false,
            'bale_user_id' => $chatId,
        ]);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());
        $user->businessUnits()->attach($unit->id);
        DB::table('business_unit_user_permission')->insert([
            'business_unit_id' => $unit->id,
            'user_id' => $user->id,
            'permission_id' => Permission::where('name', 'inventory.manage')->value('id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_manager_and_superadmin_receive_full_order_while_each_warehouse_receives_only_its_unit_items(): void
    {
        $dispatch = BusinessUnit::create(['name' => 'پخش', 'code' => 'notice-dispatch']);
        $branch = BusinessUnit::create(['name' => 'شعبه اول', 'code' => 'notice-branch']);
        $unrelated = BusinessUnit::create(['name' => 'شعبه دوم', 'code' => 'notice-other']);

        $manager = User::factory()->create([
            'name' => 'مدیر فروشگاه',
            'is_admin' => true,
            'is_super_admin' => false,
            'bale_user_id' => 'manager-chat',
        ]);
        $superadmin = User::factory()->create([
            'name' => 'سوپرادمین',
            'is_admin' => false,
            'is_super_admin' => true,
            'bale_user_id' => 'super-chat',
        ]);

        $dispatchWarehouse = $this->warehouse('انباردار پخش', $dispatch, 'dispatch-chat');
        $branchWarehouse = $this->warehouse('انباردار شعبه', $branch, 'branch-chat');
        $this->warehouse('انباردار نامرتبط', $unrelated, 'unrelated-chat');

        $order = Order::create([
            'order_number' => 'NOTICE-UNIT-1001',
            'customer_name' => 'مشتری تست',
            'mobile' => '09123456789',
            'shipping_address' => 'نشانی تست',
            'subtotal' => 400000,
            'total' => 400000,
            'shipping_method' => 'shipping',
            'payment_status' => 'paid',
            'status' => 'processing',
        ]);

        $dispatchProduct = Product::create([
            'name' => 'محصول پخش',
            'slug' => 'notice-dispatch-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);
        $branchProduct = Product::create([
            'name' => 'محصول شعبه',
            'slug' => 'notice-branch-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);

        $dispatchItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $dispatchProduct->id,
            'product_name' => 'محصول پخش',
            'unit_price' => 100000,
            'quantity' => 3,
            'line_total' => 300000,
        ]);
        $branchItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $branchProduct->id,
            'product_name' => 'محصول شعبه',
            'unit_price' => 100000,
            'quantity' => 1,
            'line_total' => 100000,
        ]);

        OrderItemFulfillment::create([
            'order_id' => $order->id,
            'order_item_id' => $dispatchItem->id,
            'source_business_unit_id' => $dispatch->id,
            'quantity' => 3,
            'status' => 'reserved',
        ]);
        OrderItemFulfillment::create([
            'order_id' => $order->id,
            'order_item_id' => $branchItem->id,
            'source_business_unit_id' => $branch->id,
            'quantity' => 1,
            'status' => 'reserved',
        ]);

        $messages = [];
        $bot = Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->times(4)->andReturnUsing(function ($chatId, $message) use (&$messages) {
            $messages[(string) $chatId] = $message;
        });

        app(BaleNotificationService::class, ['bot' => $bot])->notifyOrderPaid($order);

        $this->assertArrayHasKey('manager-chat', $messages);
        $this->assertArrayHasKey('super-chat', $messages);
        $this->assertArrayHasKey('dispatch-chat', $messages);
        $this->assertArrayHasKey('branch-chat', $messages);
        $this->assertArrayNotHasKey('unrelated-chat', $messages);

        $this->assertStringContainsString('تأمین کامل سفارش از چند واحد', $messages['manager-chat']);
        $this->assertStringContainsString('محصول پخش', $messages['manager-chat']);
        $this->assertStringContainsString('محصول شعبه', $messages['manager-chat']);

        $this->assertStringContainsString('محصول پخش', $messages['dispatch-chat']);
        $this->assertStringNotContainsString('محصول شعبه', $messages['dispatch-chat']);
        $this->assertStringContainsString('محصول شعبه', $messages['branch-chat']);
        $this->assertStringNotContainsString('محصول پخش', $messages['branch-chat']);
    }
}
