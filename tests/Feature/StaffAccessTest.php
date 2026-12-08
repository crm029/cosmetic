<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_superadmin_can_assign_staff_role_and_bale_identity(): void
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
            'bale_user_id' => '987654321',
            'is_active' => 1,
        ]);
        $this->assertTrue($staff->fresh()->hasRole('warehouse'));
    }

    public function test_superadmin_can_link_own_bale_identity_without_changing_protected_access(): void
    {
        $superadmin = User::factory()->create([
            'is_admin' => true,
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $this->actingAsAdmin($superadmin)
            ->put(route('admin.staff.update', $superadmin), [
                'bale_user_id' => '123456789',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('123456789', $superadmin->fresh()->bale_user_id);
        $this->assertTrue($superadmin->fresh()->is_super_admin);
        $this->assertTrue($superadmin->fresh()->is_active);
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
}
