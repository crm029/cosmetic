<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\User;
use App\Services\Bale\BalePosService;
use App\Services\Bale\BaleNotificationService as BaleNotifications;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class BalePosInventoryAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private function seller(): User
    {
        $user = User::create([
            'name' => 'فروشنده بله',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => false,
        ]);
        $permission = Permission::firstOrCreate(
            ['name' => 'sales.create'],
            ['label' => 'ثبت فروش حضوری']
        );
        $user->permissions()->attach($permission->id);

        return $user;
    }

    private function reserve(Product $product, int $quantity): void
    {
        $order = Order::create([
            'order_number' => 'CS-BALE-POS-RESERVE',
            'customer_name' => 'مشتری اینترنتی',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => $product->price * $quantity,
            'shipping_amount' => 0,
            'total' => $product->price * $quantity,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);

        DB::table('stock_reservations')->insert([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_bale_pos_selection_displays_stock_available_after_online_reservations(): void
    {
        $seller = $this->seller();
        $product = Product::create([
            'name' => 'سرم رزروشده برای سفارش آنلاین',
            'slug' => 'bale-pos-available-serum',
            'price' => 90000,
            'stock' => 5,
            'is_active' => true,
        ]);
        $this->reserve($product, 4);

        $bot = Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->once()->with(
            'seller-chat',
            Mockery::on(fn (string $message) => str_contains($message, 'موجودی آزاد: 1'))
        );

        $service = new BalePosService(Mockery::mock(BaleNotifications::class));
        $service->selectProduct($bot, $seller, 'seller-chat', $product->id);
    }

    public function test_bale_pos_refuses_to_start_sale_when_all_stock_is_reserved(): void
    {
        $seller = $this->seller();
        $product = Product::create([
            'name' => 'کالای کاملاً رزروشده',
            'slug' => 'bale-pos-no-free-stock',
            'price' => 90000,
            'stock' => 5,
            'is_active' => true,
        ]);
        $this->reserve($product, 5);

        $bot = Mockery::mock(BaleBotService::class);
        $bot->shouldReceive('sendMessage')->once()->with(
            'seller-chat',
            Mockery::on(fn (string $message) => str_contains($message, 'موجودی آزاد این کالا'))
        );

        $service = new BalePosService(Mockery::mock(BaleNotifications::class));
        $service->selectProduct($bot, $seller, 'seller-chat', $product->id);

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5]);
    }
}
