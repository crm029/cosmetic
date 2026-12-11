<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Permission;
use App\Models\User;
use App\Services\Bale\BaleOrderService;
use App\Services\BaleBotService;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BaleShipmentTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $user = User::create([
            'name' => 'مدیر ارسال',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => true,
            'bale_user_id' => 'bale-shipping-manager',
        ]);

        $permissions = [
            Permission::firstOrCreate(['name' => 'orders.manage'], ['label' => 'مدیریت سفارش‌ها']),
            Permission::firstOrCreate(['name' => 'orders.view'], ['label' => 'مشاهده سفارش‌ها']),
        ];
        $user->permissions()->attach(collect($permissions)->pluck('id')->all());

        DB::table('bale_subscribers')->insert([
            'bale_user_id' => $user->bale_user_id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function readyToShipOrder(): Order
    {
        return Order::create([
            'order_number' => 'CS-BALE-SHIP-TRACK-01',
            'customer_name' => 'مشتری ارسال',
            'mobile' => '09123456789',
            'shipping_method' => 'delivery',
            'shipping_address' => 'تهران، نشانی آزمایشی',
            'subtotal' => 100000,
            'shipping_amount' => 0,
            'total' => 100000,
            'status' => 'handed_to_shipping',
            'payment_status' => 'paid',
            'stock_deducted_at' => now(),
        ]);
    }

    public function test_bale_requires_and_saves_carrier_and_tracking_before_shipment_confirmation(): void
    {
        $manager = $this->manager();
        $order = $this->readyToShipOrder();

        $bot = \Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->times(3)->andReturn([]);

        $sms = \Mockery::mock(SmsService::class);
        $sms->shouldReceive('sendShipmentUpdateOnce')->once()->andReturn(true);

        $service = app(BaleOrderService::class);
        $service->updateStatus($bot, $manager, 'bale-shipping-manager', $order->id, 'shipped', $sms);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'handed_to_shipping',
            'tracking_code' => null,
        ]);
        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => $manager->bale_user_id,
            'conversation_state' => 'orders.shipment',
        ]);

        $service->handleShipmentInput(
            $bot,
            $manager,
            'bale-shipping-manager',
            'پست | TRACK-123456',
            $sms
        );

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'shipped',
            'shipping_carrier' => 'پست',
            'tracking_code' => 'TRACK-123456',
        ]);
        $this->assertNotNull($order->fresh()->shipped_at);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => 'handed_to_shipping',
            'to_status' => 'shipped',
            'actor_type' => 'admin',
        ]);
        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => $manager->bale_user_id,
            'conversation_state' => null,
            'conversation_data' => null,
        ]);
    }

    public function test_invalid_shipment_input_keeps_the_order_unshipped_and_conversation_open(): void
    {
        $manager = $this->manager();
        $order = $this->readyToShipOrder();

        $bot = \Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->twice()->andReturn([]);

        $sms = \Mockery::mock(SmsService::class);
        $sms->shouldNotReceive('sendShipmentUpdateOnce');

        $service = app(BaleOrderService::class);
        $service->updateStatus($bot, $manager, 'bale-shipping-manager', $order->id, 'shipped', $sms);
        $service->handleShipmentInput($bot, $manager, 'bale-shipping-manager', 'فقط پست', $sms);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'handed_to_shipping',
            'tracking_code' => null,
        ]);
        $this->assertDatabaseHas('bale_subscribers', [
            'bale_user_id' => $manager->bale_user_id,
            'conversation_state' => 'orders.shipment',
        ]);
    }
}
