<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bale_subscribers', function (Blueprint $table) {
            $table->boolean('support_mode')->default(false)->index();
        });

        Schema::create('bale_support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('bale_user_id', 80)->index();
            $table->string('customer_name', 160)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('open')->index();
            $table->text('reply')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
        });

        DB::table('permissions')->insertOrIgnore([
            'name' => 'support.manage',
            'label' => 'مدیریت پشتیبانی بله',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('permissions')->where('name', 'support.manage')->value('id');
        $adminRoleId = DB::table('roles')->where('name', 'admin')->value('id');
        if ($permissionId && $adminRoleId) {
            DB::table('permission_role')->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $adminRoleId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bale_support_tickets');
        Schema::table('bale_subscribers', function (Blueprint $table) {
            $table->dropColumn('support_mode');
        });
        $permissionId = DB::table('permissions')->where('name', 'support.manage')->value('id');
        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
