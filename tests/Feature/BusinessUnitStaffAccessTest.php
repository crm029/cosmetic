<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessUnitStaffAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_middleware_uses_the_selected_business_unit(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $first = BusinessUnit::create(['name' => 'شعبه اول', 'code' => 'branch-one']);
        $second = BusinessUnit::create(['name' => 'شعبه دوم', 'code' => 'branch-two']);
        $sales = Permission::where('name', 'sales.create')->firstOrFail();

        $staff->businessUnits()->sync([$first->id, $second->id]);
        DB::table('business_unit_user_permission')->insert([
            'business_unit_id' => $first->id,
            'user_id' => $staff->id,
            'permission_id' => $sales->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($staff)->withSession([
            'admin_mfa_verified' => true,
            'active_business_unit_id' => $first->id,
        ])->get(route('admin.pos'))->assertOk();

        $this->withSession(['active_business_unit_id' => $second->id])
            ->get(route('admin.pos'))->assertForbidden();
    }

    public function test_superadmin_can_assign_membership_and_permissions_for_each_unit(): void
    {
        $superadmin = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
        ]);
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());
        $unit = BusinessUnit::create(['name' => 'پخش عمده', 'code' => 'wholesale']);
        $permission = Permission::where('name', 'inventory.manage')->firstOrFail();

        $this->actingAsAdmin($superadmin)
            ->put(route('admin.staff.permissions.update', $staff), [
                'units' => [
                    $unit->id => [
                        'member' => 1,
                        'permissions' => [$permission->id],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.staff'))
            ->assertSessionHasNoErrors();

        $this->assertTrue($staff->fresh()->businessUnits()->whereKey($unit->id)->exists());
        $this->assertTrue($staff->fresh()->hasPermissionInUnit('inventory.manage', $unit));
        $this->assertFalse($staff->fresh()->hasPermissionInUnit('sales.create', $unit));
    }

    public function test_staff_can_only_select_an_active_unit_they_belong_to(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $memberUnit = BusinessUnit::create(['name' => 'شعبه مجاز', 'code' => 'allowed-branch']);
        $otherUnit = BusinessUnit::create(['name' => 'شعبه غیرمجاز', 'code' => 'blocked-branch']);
        $staff->businessUnits()->attach($memberUnit);

        $this->actingAs($staff)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.business-units.select', $memberUnit))
            ->assertRedirect()
            ->assertSessionHas('active_business_unit_id', $memberUnit->id);

        $this->post(route('admin.business-units.select', $otherUnit))->assertForbidden();
    }

    public function test_changing_staff_role_resets_unit_permissions_but_keeps_membership(): void
    {
        $superadmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $unit = BusinessUnit::create(['name' => 'شعبه', 'code' => 'branch-role-reset']);
        $permission = Permission::where('name', 'sales.create')->firstOrFail();
        $staff->businessUnits()->attach($unit);
        DB::table('business_unit_user_permission')->insert([
            'business_unit_id' => $unit->id,
            'user_id' => $staff->id,
            'permission_id' => $permission->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsAdmin($superadmin)
            ->put(route('admin.staff.update', $staff), [
                'role_id' => Role::where('name', 'warehouse')->value('id'),
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->assertTrue($staff->fresh()->businessUnits()->whereKey($unit->id)->exists());
        $this->assertDatabaseMissing('business_unit_user_permission', [
            'business_unit_id' => $unit->id,
            'user_id' => $staff->id,
            'permission_id' => $permission->id,
        ]);
    }

    public function test_inactive_business_unit_grants_no_permissions(): void
    {
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $unit = BusinessUnit::create(['name' => 'شعبه غیرفعال', 'code' => 'inactive-branch', 'is_active' => false]);
        $staff->businessUnits()->attach($unit);
        $permission = Permission::where('name', 'inventory.view')->firstOrFail();
        DB::table('business_unit_user_permission')->insert([
            'business_unit_id' => $unit->id,
            'user_id' => $staff->id,
            'permission_id' => $permission->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse($staff->fresh()->hasPermissionInUnit('inventory.view', $unit));
    }
}
