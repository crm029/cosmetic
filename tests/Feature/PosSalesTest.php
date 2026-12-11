<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Order;
use App\Models\PosSale;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosSalesTest extends TestCase
{
    use RefreshDatabase;

    private function seller(): User
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'totp_enabled_at' => now(),
        ]);
        $user->roles()->attach(Role::where('name', 'seller')->firstOrFail());
        $user->permissions()->sync(Permission::where('name', 'sales.create')->pluck('id'));

        return $user;
    }

    public function test_seller_can_create_pos_sale_and_deduct_shared_inventory(): void
    {
        $seller = $this->seller();
        $product = Product::create([
            'name' => 'کرم فروش حضوری', 'slug' => 'pos-counter-cream',
            'sku' => 'POS-001', 'price' => 150000, 'stock' => 10, 'is_active' => true,
        ]);

        $this->actingAs($seller)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.pos.store'), [
                'customer_name' => 'مشتری حضوری',
                'payment_method' => 'card',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 3,
                ]],
            ])->assertRedirect(route('admin.pos'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 7]);
        $this->assertDatabaseHas('pos_sales', [
            'seller_user_id' => $seller->id,
            'payment_method' => 'card',
            'subtotal' => 450000,
            'total' => 450000,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'admin_user_id' => $seller->id,
            'type' => 'sale',
            'quantity' => -3,
            'previous_stock' => 10,
            'new_stock' => 7,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'user_id' => $seller->id,
            'action' => 'pos.sale.created',
        ]);
    }

    public function test_pos_sale_cannot_consume_stock_reserved_for_online_orders(): void
    {
        $seller = $this->seller();
        $product = Product::create([
            'name' => 'سرم رزرو شده حضوری', 'slug' => 'pos-reserved-serum',
            'price' => 90000, 'stock' => 5, 'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'CS-POS-RESERVED',
            'customer_name' => 'مشتری آنلاین',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 270000,
            'shipping_amount' => 0,
            'total' => 270000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
        DB::table('stock_reservations')->insert([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($seller)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.pos.store'), [
                'payment_method' => 'cash',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                ]],
            ])->assertSessionHasErrors('items');

        $this->assertSame(0, PosSale::count());
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5]);
    }

    public function test_pos_product_search_returns_available_stock_after_online_reservations(): void
    {
        $seller = $this->seller();
        $product = Product::create([
            'name' => 'سرم با موجودی رزروشده', 'slug' => 'pos-available-stock-serum',
            'sku' => 'POS-AVAILABLE-01', 'price' => 90000, 'stock' => 5, 'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'CS-POS-AVAILABLE',
            'customer_name' => 'مشتری آنلاین',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 360000,
            'shipping_amount' => 0,
            'total' => 360000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
        DB::table('stock_reservations')->insert([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($seller)->withSession(['admin_mfa_verified' => true])
            ->getJson(route('admin.pos.products', ['q' => 'سرم با موجودی رزروشده']))
            ->assertOk();

        $response->assertJsonPath('0.stock', 5);
        $response->assertJsonPath('0.available_stock', 1);
    }
}
