<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnitInventoryManagementTest extends TestCase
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
        $user->permissions()->sync(Permission::whereIn('name', ['inventory.manage', 'inventory.view'])->pluck('id'));

        return $user;
    }

    public function test_warehouse_can_explicitly_migrate_legacy_stock_to_active_unit_and_adjust_it(): void
    {
        $user = $this->warehouse();
        $unit = BusinessUnit::create(['name' => 'Branch Inventory', 'code' => 'branch-inventory']);
        $product = Product::create([
            'name' => 'Legacy product',
            'slug' => 'legacy-to-unit-product',
            'price' => 100000,
            'stock' => 8,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $unit->id])
            ->post(route('admin.unit-inventory.initialize', $product))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 0]);
        $this->assertDatabaseHas('business_unit_stocks', [
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'quantity' => 8,
        ]);

        $this->actingAs($user)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $unit->id])
            ->post(route('admin.unit-inventory.adjust', $product), [
                'direction' => 'add',
                'quantity' => 2,
                'note' => 'ورودی جدید کالا',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('business_unit_stocks', [
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity' => 2,
            'previous_stock' => 8,
            'new_stock' => 10,
        ]);
    }

    public function test_warehouse_cannot_adjust_unit_stock_below_active_unit_reservations(): void
    {
        $user = $this->warehouse();
        $unit = BusinessUnit::create(['name' => 'Reserved Branch', 'code' => 'reserved-branch']);
        $product = Product::create([
            'name' => 'Reserved unit product',
            'slug' => 'reserved-unit-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);
        BusinessUnitStock::create([
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 5,
        ]);
        $order = \App\Models\Order::create([
            'order_number' => 'UNIT-INV-RESERVED',
            'customer_name' => 'Customer',
            'mobile' => '09123456789',
            'shipping_address' => 'Test address',
            'subtotal' => 300000,
            'total' => 300000,
            'status' => 'pending',
            'payment_status' => 'unpaid',
        ]);
        \Illuminate\Support\Facades\DB::table('stock_reservations')->insert([
            'order_id' => $order->id,
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'product_variant_id' => null,
            'quantity' => 4,
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $unit->id])
            ->post(route('admin.unit-inventory.adjust', $product), [
                'direction' => 'remove',
                'quantity' => 2,
                'note' => 'اصلاح موجودی',
            ])
            ->assertSessionHasErrors('quantity');

        $this->assertSame(5, (int) BusinessUnitStock::first()->quantity);
        $this->assertSame(0, StockMovement::where('product_id', $product->id)->count());
    }

    public function test_legacy_stock_is_not_silently_adjusted_as_unit_stock(): void
    {
        $user = $this->warehouse();
        $unit = BusinessUnit::create(['name' => 'Unmigrated Branch', 'code' => 'unmigrated-branch']);
        $product = Product::create([
            'name' => 'Not migrated',
            'slug' => 'not-migrated-unit-product',
            'price' => 100000,
            'stock' => 7,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $unit->id])
            ->post(route('admin.unit-inventory.adjust', $product), [
                'direction' => 'add',
                'quantity' => 2,
                'note' => 'افزایش موجودی',
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame(7, (int) $product->fresh()->stock);
        $this->assertSame(0, BusinessUnitStock::count());
    }
}
