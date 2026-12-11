<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'permission_id']);
        });

        $now = now();
        foreach ([
            'support.manage' => 'مدیریت صندوق پشتیبانی',
            'categories.view' => 'مشاهده دسته‌بندی‌ها',
            'categories.manage' => 'مدیریت دسته‌بندی‌ها',
        ] as $name => $label) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['label' => $label, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        // Existing administrator accounts retain the ability to manage staff access.
        $manageUsersId = DB::table('permissions')->where('name', 'users.manage')->value('id');
        DB::table('users')->where('is_admin', true)->pluck('id')->each(
            fn ($userId) => DB::table('permission_user')->insertOrIgnore(['user_id' => $userId, 'permission_id' => $manageUsersId])
        );

        // Preserve the effective access of staff who already had a role before
        // switching authorization to explicit per-user grants.
        DB::table('role_user')
            ->join('permission_role', 'role_user.role_id', '=', 'permission_role.role_id')
            ->select('role_user.user_id', 'permission_role.permission_id')
            ->orderBy('role_user.user_id')
            ->orderBy('permission_role.permission_id')
            ->chunk(500, function ($grants) {
                foreach ($grants as $grant) {
                    DB::table('permission_user')->insertOrIgnore([
                        'user_id' => $grant->user_id,
                        'permission_id' => $grant->permission_id,
                    ]);
                }
            });

        // Split category access from product catalog access while preserving
        // the previous effective permissions of existing staff accounts.
        $categoryViewId = DB::table('permissions')->where('name', 'categories.view')->value('id');
        $categoryManageId = DB::table('permissions')->where('name', 'categories.manage')->value('id');
        $catalogViewId = DB::table('permissions')->where('name', 'catalog.view')->value('id');
        $catalogManageId = DB::table('permissions')->where('name', 'catalog.manage')->value('id');

        DB::table('permission_user')->where('permission_id', $catalogViewId)->get(['user_id'])->each(
            fn ($grant) => DB::table('permission_user')->insertOrIgnore(['user_id' => $grant->user_id, 'permission_id' => $categoryViewId])
        );
        DB::table('permission_user')->where('permission_id', $catalogManageId)->get(['user_id'])->each(
            fn ($grant) => DB::table('permission_user')->insertOrIgnore(['user_id' => $grant->user_id, 'permission_id' => $categoryManageId])
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user');
    }
};
