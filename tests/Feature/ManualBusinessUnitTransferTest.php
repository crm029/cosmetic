<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\UnitInventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManualBusinessUnitTransferTest extends TestCase
{
    use RefreshDatabase;

    private function warehouse(BusinessUnit $unit): User
    {
        $user = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'totp_enabled_at' => now(),
        ]);
        $user->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());
        $user->businessUnits()->attach($unit->id);
        $permissionIds = Permission::whereIn('name', ['inventory.manage', 'inventory.view'])->pluck('id');
        foreach ($permissionIds as $permissionId) {
            DB::table('business_unit_user_permission')->insert([
                'business_unit_id' => $unit->id,
                'user_id' => $user->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    public function test_manual_transfer_reserves_source_stock_then_moves_it_to_destination(): void
    {
        $source = BusinessUnit::create(['name' => 'انبار مبدأ', 'code' => 'manual-source']);
        $destination = BusinessUnit::create(['name' => 'شعبه مقصد', 'code' => 'manual-destination']);
        $sourceWarehouse = $this->warehouse($source);
        $destinationWarehouse = $this->warehouse($destination);
        $product = Product::create([
            'name' => 'کالای انتقالی',
            'slug' => 'manual-transfer-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);
        $sourceStock = BusinessUnitStock::create([
            'business_unit_id' => $source->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 8,
        ]);

        $this->actingAs($sourceWarehouse)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $source->id])
            ->post(route('admin.transfers.store'), [
                'destination_business_unit_id' => $destination->id,
                'product_id' => $product->id,
                'quantity' => 3,
                'note' => 'تأمین شعبه مقصد',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $transfer = \App\Models\BusinessUnitTransfer::with('items')->firstOrFail();
        $this->assertSame('pending', $transfer->status);
        $this->assertSame(8, (int) $sourceStock->fresh()->quantity);
        $this->assertSame(5, app(UnitInventoryService::class)->availableInUnit($source->id, $product));

        $this->actingAs($sourceWarehouse)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $source->id])
            ->post(route('admin.transfers.dispatch', $transfer))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(5, (int) $sourceStock->fresh()->quantity);
        $this->assertSame('in_transit', $transfer->fresh()->status);

        $this->actingAs($destinationWarehouse)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $destination->id])
            ->post(route('admin.transfers.receive', $transfer))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('received', $transfer->fresh()->status);
        $this->assertDatabaseHas('business_unit_stocks', [
            'business_unit_id' => $destination->id,
            'product_id' => $product->id,
            'quantity' => 3,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'business_unit_id' => $source->id,
            'business_unit_transfer_id' => $transfer->id,
            'type' => 'transfer_out',
            'quantity' => -3,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'business_unit_id' => $destination->id,
            'business_unit_transfer_id' => $transfer->id,
            'type' => 'transfer_in',
            'quantity' => 3,
        ]);
    }

    public function test_pending_manual_transfer_reduces_free_stock_for_other_sales(): void
    {
        $source = BusinessUnit::create(['name' => 'انبار', 'code' => 'pending-source']);
        $destination = BusinessUnit::create(['name' => 'شعبه', 'code' => 'pending-destination']);
        $warehouse = $this->warehouse($source);
        $product = Product::create([
            'name' => 'کالای رزروشده انتقال',
            'slug' => 'pending-transfer-product',
            'price' => 100000,
            'stock' => 0,
            'is_active' => true,
        ]);
        BusinessUnitStock::create([
            'business_unit_id' => $source->id,
            'product_id' => $product->id,
            'stockable_key' => BusinessUnitStock::keyFor($product->id),
            'quantity' => 5,
        ]);

        $this->actingAs($warehouse)
            ->withSession(['admin_mfa_verified' => true, 'active_business_unit_id' => $source->id])
            ->post(route('admin.transfers.store'), [
                'destination_business_unit_id' => $destination->id,
                'product_id' => $product->id,
                'quantity' => 4,
                'note' => 'انتقال ثبت‌شده',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, app(UnitInventoryService::class)->availableInUnit($source->id, $product));
    }
}
