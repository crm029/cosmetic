<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function warehouse(): User
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'totp_enabled_at' => now(),
        ]);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());
        $user->permissions()->sync(Permission::where('name', 'inventory.manage')->pluck('id'));

        return $user;
    }

    public function test_warehouse_can_adjust_stock_and_creates_audited_ledger_entry(): void
    {
        $user = $this->warehouse();
        $product = Product::create([
            'name' => 'کرم انبار', 'slug' => 'warehouse-cream',
            'price' => 120000, 'stock' => 8, 'is_active' => true,
        ]);

        $this->actingAs($user)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.products.stock-adjustment', $product), [
                'direction' => 'add',
                'quantity' => 4,
                'note' => 'ثبت کالای ورودی',
            ])->assertRedirect(route('admin.products.stock', $product))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 12]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'admin_user_id' => $user->id,
            'type' => 'adjustment',
            'quantity' => 4,
            'previous_stock' => 8,
            'new_stock' => 12,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'user_id' => $user->id,
            'action' => 'inventory.adjusted',
        ]);
    }

    public function test_warehouse_cannot_reduce_stock_below_active_reservations(): void
    {
        $user = $this->warehouse();
        $product = Product::create([
            'name' => 'سرم رزروشده', 'slug' => 'warehouse-reserved-serum',
            'price' => 90000, 'stock' => 5, 'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'CS-WAREHOUSE-RESERVE',
            'customer_name' => 'مشتری رزرو',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی تست',
            'subtotal' => 270000,
            'shipping_amount' => 0,
            'total' => 270000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
        \Illuminate\Support\Facades\DB::table('stock_reservations')->insert([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => null,
            'quantity' => 3,
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.products.stock-adjustment', $product), [
                'direction' => 'remove',
                'quantity' => 3,
                'note' => 'اصلاح موجودی',
            ])->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 5]);
        $this->assertSame(0, StockMovement::where('product_id', $product->id)->count());
    }
}
