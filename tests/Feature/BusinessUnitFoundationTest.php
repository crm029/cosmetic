<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessUnitFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_units_can_be_named_independently_and_staff_can_belong_to_multiple_units(): void
    {
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $wholesale = BusinessUnit::create(['name' => 'پخش عمده', 'code' => 'wholesale']);
        $branch = BusinessUnit::create(['name' => 'شعبه مرکزی', 'code' => 'central-branch']);

        $staff->businessUnits()->sync([$wholesale->id, $branch->id]);

        $this->assertSame(
            [$wholesale->id, $branch->id],
            $staff->businessUnits()->orderBy('business_units.id')->pluck('business_units.id')->all()
        );
    }

    public function test_permissions_are_scoped_to_the_selected_business_unit(): void
    {
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $wholesale = BusinessUnit::create(['name' => 'پخش', 'code' => 'wholesale']);
        $retail = BusinessUnit::create(['name' => 'شعبه', 'code' => 'retail']);
        $inventory = Permission::where('name', 'inventory.manage')->firstOrFail();

        $staff->businessUnits()->sync([$wholesale->id, $retail->id]);
        DB::table('business_unit_user_permission')->insert([
            'business_unit_id' => $wholesale->id,
            'user_id' => $staff->id,
            'permission_id' => $inventory->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseHas('business_unit_user_permission', [
            'business_unit_id' => $wholesale->id,
            'user_id' => $staff->id,
            'permission_id' => $inventory->id,
        ]);
        $this->assertTrue((bool) $wholesale->is_active);
        $this->assertTrue($staff->hasPermissionInUnit('inventory.manage', $wholesale));
        $this->assertFalse($staff->hasPermissionInUnit('inventory.manage', $retail));
    }

    public function test_staff_without_membership_cannot_use_a_units_permission(): void
    {
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $unit = BusinessUnit::create(['name' => 'شعبه دوم', 'code' => 'branch-two']);
        Permission::where('name', 'inventory.view')->firstOrFail();

        $this->assertFalse($staff->hasPermissionInUnit('inventory.view', $unit));
    }
}
