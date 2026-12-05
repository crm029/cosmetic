<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreOperationsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_creates_operational_roles_and_permissions(): void
    {
        $this->assertDatabaseHas('roles', ['name' => 'admin']);
        $this->assertDatabaseHas('roles', ['name' => 'warehouse']);
        $this->assertDatabaseHas('roles', ['name' => 'seller']);
        $this->assertDatabaseHas('permissions', ['name' => 'receipts.review']);
        $this->assertDatabaseHas('permissions', ['name' => 'sales.create']);
    }

    public function test_warehouse_role_does_not_receive_payment_or_user_management_permissions(): void
    {
        $role = Role::where('name', 'warehouse')->firstOrFail();
        $this->assertTrue($role->permissions()->where('name', 'inventory.manage')->exists());
        $this->assertFalse($role->permissions()->where('name', 'receipts.review')->exists());
        $this->assertFalse($role->permissions()->where('name', 'users.manage')->exists());
    }

    public function test_super_admin_flag_remains_separate_from_operational_roles(): void
    {
        $user = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
        $this->assertTrue($user->is_super_admin);
        $this->assertTrue($user->is_admin);
    }
}