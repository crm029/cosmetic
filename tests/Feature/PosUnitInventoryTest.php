<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Permission;
use App\Models\PosSale;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosUnitInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function sellerFor(BusinessUnit $unit): User
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'totp_enabled_at' => now(),
        ]);
        $user->roles()->attach(Role::where('name', 'seller')->firstOrFail());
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

    public function test_pos_deducts_unit_stock_and_records_the_sale_unit(): void
    {
        $unit = BusinessUnit::create(['name' => 'Branch A', 'code' => 'branch-a', 'fulfillment_priority' => 10]);
        $seller = $this->sellerFor($unit);
        $product = Product::create([
            'name' => 'Unit POS product',
            'slug' => 'unit-pos-product',
            'sku' => 'UNIT-POS-1',
            'price' => 120000,
            'stock' => 0,
            'is_active' => true,
        ]);
        $stock = BusinessUnitStock::create([
            'business_unit_id' => $unit->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 7,
        ]);

        $this->actingAs($seller)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $unit->id])
            ->post(route('admin.pos.store'), [
                'customer_name' => 'Walk-in',
                'payment_method' => 'cash',
                'items' => [['product_id' => $product->id, 'quantity' => 3]],
            ])
            ->assertRedirect(route('admin.pos'))
            ->assertSessionHasNoErrors();

        $this->assertSame(4, (int) $stock->fresh()->quantity);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 0]);
        $this->assertDatabaseHas('pos_sales', [
            'seller_user_id' => $seller->id,
            'business_unit_id' => $unit->id,
            'total' => 360000,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'business_unit_id' => $unit->id,
            'type' => 'sale',
            'quantity' => -3,
        ]);
        $this->assertDatabaseHas('orders', [
            'pickup_business_unit_id' => $unit->id,
            'payment_channel' => 'in_person',
        ]);
    }

    public function test_pos_search_returns_free_stock_for_the_active_unit_only(): void
    {
        $first = BusinessUnit::create(['name' => 'Branch A', 'code' => 'branch-a']);
        $second = BusinessUnit::create(['name' => 'Branch B', 'code' => 'branch-b']);
        $seller = $this->sellerFor($first);
        $product = Product::create([
            'name' => 'Unit availability product',
            'slug' => 'unit-availability-product',
            'sku' => 'UNIT-AVAIL-1',
            'price' => 120000,
            'stock' => 99,
            'is_active' => true,
        ]);
        foreach ([[$first, 5], [$second, 8]] as [$unit, $quantity]) {
            BusinessUnitStock::create([
                'business_unit_id' => $unit->id,
                'product_id' => $product->id,
                'stockable_key' => BusinessUnitStock::keyFor($product->id),
                'quantity' => $quantity,
            ]);
        }

        $response = $this->actingAs($seller)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $first->id])
            ->getJson(route('admin.pos.products', ['q' => 'Unit availability product']))
            ->assertOk();

        $response->assertJsonPath('0.available_stock', 5);
    }
}
