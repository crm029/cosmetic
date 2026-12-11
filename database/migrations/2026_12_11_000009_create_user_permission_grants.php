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
        DB::table('permissions')->updateOrInsert(
            ['name' => 'support.manage'],
            ['label' => 'مدیریت صندوق پشتیبانی', 'created_at' => $now, 'updated_at' => $now]
        );

        // Preserve the effective access of staff who already had a role before
        // switching authorization to explicit per-user grants.
        DB::table('role_user')
            ->join('permission_role', 'role_user.role_id', '=', 'permission_role.role_id')
            ->select('role_user.user_id', 'permission_role.permission_id')
            ->orderBy('role_user.user_id')
            ->chunk(500, function ($grants) {
                foreach ($grants as $grant) {
                    DB::table('permission_user')->insertOrIgnore([
                        'user_id' => $grant->user_id,
                        'permission_id' => $grant->permission_id,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user');
    }
};
