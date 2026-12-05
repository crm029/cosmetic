<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('label', 120);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('label', 160);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'user_id']);
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('bale_user_id', 80)->nullable()->unique();
            $table->boolean('is_active')->default(true)->index();
        });

        Schema::table('integration_settings', function (Blueprint $table) {
            $table->boolean('card_to_card_enabled')->default(false);
            $table->string('card_to_card_holder', 160)->nullable();
            $table->string('card_to_card_number', 32)->nullable();
            $table->string('card_to_card_iban', 34)->nullable();
            $table->text('bale_bot_token')->nullable();
            $table->string('bale_webhook_secret', 128)->nullable();
            $table->boolean('bale_bot_enabled')->default(false);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_method', 30)->default('zarinpal')->index();
            $table->string('payment_channel', 30)->default('online')->index();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_status', 30)->nullable()->index();
            $table->foreignId('receipt_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('receipt_reviewed_at')->nullable();
            $table->text('receipt_review_note')->nullable();
            $table->foreignId('seller_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')
                ->constrained('product_variants')->nullOnDelete();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('web')->index();
            $table->string('action', 120)->index();
            $table->string('subject_type', 120)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        $now = now();
        $permissions = [
            'catalog.view' => 'مشاهده محصولات',
            'catalog.manage' => 'مدیریت محصولات',
            'inventory.view' => 'مشاهده موجودی',
            'inventory.manage' => 'مدیریت موجودی',
            'orders.view' => 'مشاهده سفارش‌ها',
            'orders.manage' => 'مدیریت سفارش‌ها',
            'receipts.review' => 'بررسی رسیدهای پرداخت',
            'sales.create' => 'ثبت فروش حضوری',
            'reports.view' => 'مشاهده گزارش فروش',
            'settings.manage' => 'تنظیمات فروشگاه',
            'integrations.manage' => 'تنظیمات اتصال‌ها',
            'users.manage' => 'مدیریت کاربران و دسترسی‌ها',
            'security.manage' => 'تنظیمات امنیتی',
            'bot.manage' => 'مدیریت ربات بله',
        ];
        foreach ($permissions as $name => $label) {
            \Illuminate\Support\Facades\DB::table('permissions')->insert([
                'name' => $name, 'label' => $label, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $roles = [
            'admin' => 'مدیر فروشگاه',
            'warehouse' => 'انباردار',
            'seller' => 'فروشنده',
        ];
        foreach ($roles as $name => $label) {
            \Illuminate\Support\Facades\DB::table('roles')->insert([
                'name' => $name, 'label' => $label, 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $allOperational = array_values(array_diff(array_keys($permissions), ['users.manage', 'security.manage']));
        $warehouse = ['catalog.view', 'catalog.manage', 'inventory.view', 'inventory.manage', 'orders.view', 'orders.manage'];
        $seller = ['catalog.view', 'inventory.view', 'sales.create'];
        foreach (['admin' => $allOperational, 'warehouse' => $warehouse, 'seller' => $seller] as $roleName => $grants) {
            $roleId = \Illuminate\Support\Facades\DB::table('roles')->where('name', $roleName)->value('id');
            foreach ($grants as $permissionName) {
                $permissionId = \Illuminate\Support\Facades\DB::table('permissions')->where('name', $permissionName)->value('id');
                \Illuminate\Support\Facades\DB::table('permission_role')->insert([
                    'role_id' => $roleId, 'permission_id' => $permissionId,
                ]);
            }
        }

        // Existing administrators receive the operational admin role. Super-admin
        // privileges remain a separate immutable capability on the users table.
        $adminRoleId = \Illuminate\Support\Facades\DB::table('roles')->where('name', 'admin')->value('id');
        foreach (\Illuminate\Support\Facades\DB::table('users')->where('is_admin', true)->pluck('id') as $userId) {
            \Illuminate\Support\Facades\DB::table('role_user')->insertOrIgnore([
                'role_id' => $adminRoleId, 'user_id' => $userId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_variant_id');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_reviewed_by');
            $table->dropConstrainedForeignId('seller_user_id');
            $table->dropColumn([
                'payment_method', 'payment_channel', 'receipt_path', 'receipt_status',
                'receipt_reviewed_at', 'receipt_review_note',
            ]);
        });
        Schema::table('integration_settings', function (Blueprint $table) {
            $table->dropColumn([
                'card_to_card_enabled', 'card_to_card_holder', 'card_to_card_number',
                'card_to_card_iban', 'bale_bot_token', 'bale_webhook_secret', 'bale_bot_enabled',
            ]);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['bale_user_id']);
            $table->dropColumn(['bale_user_id', 'is_active']);
        });
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};