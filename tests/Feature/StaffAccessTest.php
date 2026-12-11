<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class StaffAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_assign_staff_role_but_cannot_manually_set_bale_identity(): void
    {
        $superadmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
        $staff = User::factory()->create(['is_admin' => false]);

        $this->actingAsAdmin($superadmin)
            ->put(route('admin.staff.update', $staff), [
                'role_id' => Role::where('name', 'warehouse')->value('id'),
                'bale_user_id' => '987654321',
                'is_active' => 1,
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
            'bale_user_id' => null,
            'is_active' => 1,
        ]);
        $this->assertTrue($staff->fresh()->hasRole('warehouse'));
        $this->assertFalse($staff->fresh()->permissions()->exists());
    }

    public function test_staff_bale_identity_is_saved_after_authenticated_one_time_link_confirmation(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $token = str_repeat('T', 64);
        DB::table('bale_link_tokens')->insert([
            'bale_user_id' => '123456789',
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token),
            'expires_at' => now()->addMinutes(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($staff)->withSession(['admin_mfa_verified' => true])
            ->post(route('bale.connect.complete', $token))
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->assertSame('123456789', $staff->fresh()->bale_user_id);
        $this->assertDatabaseHas('bale_link_tokens', [
            'token_hash' => hash('sha256', $token),
        ]);
        $this->assertNotNull(DB::table('bale_link_tokens')->where('token_hash', hash('sha256', $token))->value('consumed_at'));
    }

    public function test_staff_linking_requires_mfa_verification(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $token = str_repeat('U', 64);
        DB::table('bale_link_tokens')->insert([
            'bale_user_id' => '123456788',
            'token_hash' => hash('sha256', $token),
            'token_encrypted' => Crypt::encryptString($token),
            'expires_at' => now()->addMinutes(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($staff)
            ->post(route('bale.connect.complete', $token))
            ->assertForbidden();

        $this->assertNull($staff->fresh()->bale_user_id);
    }

    public function test_role_based_staff_can_login_to_admin_panel(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'mobile' => '09123456780',
            'password' => 'correct-test-password',
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $this->post('/admin/login', [
            'mobile' => '09123456780',
            'password' => 'correct-test-password',
        ])->assertRedirect('/admin/security/setup');
    }

    public function test_role_based_staff_can_complete_mfa_enrollment_and_access_permitted_pages(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'mobile' => '09123456782',
            'password' => 'correct-test-password',
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());
        $staff->permissions()->sync(Permission::where('name', 'catalog.view')->pluck('id'));

        $this->post('/admin/login', [
            'mobile' => '09123456782',
            'password' => 'correct-test-password',
        ])->assertRedirect('/admin/security/setup');

        $this->get('/admin/security/setup')->assertOk();

        $secret = session('admin_totp_setup_secret');
        $this->assertIsString($secret);
        $code = app(\App\Services\TotpService::class)->codeAt($secret, now()->timestamp);

        $this->post('/admin/security/setup', ['code' => $code])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertNotNull($staff->fresh()->totp_enabled_at);
        $this->assertNotEmpty($staff->fresh()->totp_secret);

        $this->get('/admin/products')->assertOk();
    }

    public function test_inactive_role_based_staff_cannot_open_mfa_setup(): void
    {
        $staff = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => false,
        ]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $this->actingAs($staff)->get('/admin/security/setup')->assertForbidden();
    }

    public function test_non_staff_customer_cannot_login_to_admin_panel(): void
    {
        User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'mobile' => '09123456781',
            'password' => 'correct-test-password',
        ]);

        $this->from('/admin/login')->post('/admin/login', [
            'mobile' => '09123456781',
            'password' => 'correct-test-password',
        ])->assertRedirect('/admin/login')->assertSessionHasErrors('mobile');
    }

    public function test_superadmin_can_search_staff_users_by_name_and_mobile(): void
    {
        $superadmin = User::factory()->create(['is_admin' => true, 'is_super_admin' => true]);
        User::factory()->create(['name' => 'علی رضایی', 'mobile' => '09121112222']);
        User::factory()->create(['name' => 'مریم احمدی', 'mobile' => '09123334444']);
        User::factory()->create(['name' => 'کاربر دیگر', 'mobile' => '09350000000']);

        $nameResponse = $this->actingAsAdmin($superadmin)
            ->get(route('admin.staff.search', ['q' => 'رضایی']))
            ->assertOk();

        $this->assertStringContainsString('علی رضایی', $nameResponse->json('html'));
        $this->assertStringNotContainsString('مریم احمدی', $nameResponse->json('html'));

        $mobileResponse = $this->actingAsAdmin($superadmin)
            ->get(route('admin.staff.search', ['q' => '0912333']))
            ->assertOk();

        $this->assertStringContainsString('مریم احمدی', $mobileResponse->json('html'));
        $this->assertStringNotContainsString('علی رضایی', $mobileResponse->json('html'));
    }

    public function test_seller_is_redirected_to_the_first_page_allowed_by_its_role(): void
    {
        $seller = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $seller->roles()->attach(Role::where('name', 'seller')->firstOrFail());
        $seller->permissions()->sync(Permission::where('name', 'sales.create')->pluck('id'));

        $this->actingAs($seller)->withSession(['admin_mfa_verified' => true])
            ->get('/admin')
            ->assertOk()
            ->assertSee('فروش حضوری');
    }

    public function test_warehouse_is_redirected_to_orders_instead_of_forbidden_sales_dashboard(): void
    {
        $warehouse = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $warehouse->roles()->attach(Role::where('name', 'warehouse')->firstOrFail());
        $warehouse->permissions()->sync(Permission::where('name', 'orders.view')->pluck('id'));

        $this->actingAs($warehouse)->withSession(['admin_mfa_verified' => true])
            ->get('/admin')
            ->assertOk()
            ->assertSee('سفارش‌ها');
    }

    public function test_admin_role_is_redirected_to_the_reporting_overview(): void
    {
        $admin = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => false,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);
        $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail());
        $admin->permissions()->sync(Permission::where('name', 'reports.view')->pluck('id'));

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])
            ->get('/admin')
            ->assertOk()
            ->assertSee('گزارش فروش');
    }

    public function test_superadmin_capability_alone_is_sufficient_for_superadmin_routes(): void
    {
        $superadmin = User::factory()->create([
            'is_admin' => false,
            'is_super_admin' => true,
            'is_active' => true,
            'totp_enabled_at' => now(),
        ]);

        $this->actingAs($superadmin)->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.staff'))
            ->assertOk();
    }

    public function test_role_membership_alone_does_not_grant_operational_permissions(): void
    {
        $seller = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $seller->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $this->assertFalse($seller->fresh()->hasPermission('sales.create'));
        $this->assertFalse($seller->fresh()->hasPermission('inventory.manage'));
    }

    public function test_superadmin_can_grant_individual_permissions_to_a_staff_member(): void
    {
        $superadmin = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
            'totp_secret' => app(\App\Services\TotpService::class)->generateSecret(),
            'totp_enabled_at' => now(),
        ]);
        $staff = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
        $staff->roles()->attach(Role::where('name', 'seller')->firstOrFail());

        $permissionIds = Permission::whereIn('name', ['sales.create', 'catalog.view'])->pluck('id')->all();

        $this->actingAs($superadmin)->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.staff.permissions.update', $staff), ['permissions' => $permissionIds])
            ->assertRedirect(route('admin.staff'))
            ->assertSessionHasNoErrors();

        $this->assertTrue($staff->fresh()->hasPermission('sales.create'));
        $this->assertTrue($staff->fresh()->hasPermission('catalog.view'));
        $this->assertFalse($staff->fresh()->hasPermission('inventory.manage'));
    }

}
