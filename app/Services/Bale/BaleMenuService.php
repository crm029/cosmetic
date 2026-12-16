<?php

namespace App\Services\Bale;

use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\DB;

class BaleMenuService
{
    public function snapshot(User $user): array
    {
        $roles = $user->roles()->with('permissions')->orderBy('roles.id')->get();
        $roleLabels = $roles->map(fn ($role) => $role->label ?: $role->name)->filter()->values()->all();
        $permissions = $user->permissions()->pluck('permissions.name')->unique()->sort()->values()->all();

        if ($user->is_super_admin && !$roleLabels) $roleLabels = ['مدیر کل'];
        elseif ($user->is_admin && !$roleLabels) $roleLabels = ['مدیر'];
        elseif (!$user->isStaffAccount()) $roleLabels = ['مشتری'];
        elseif (!$roleLabels) $roleLabels = ['کارمند'];

        return [
            'signature' => hash('sha256', json_encode([
                'roles' => $roles->pluck('id')->sort()->values()->all(),
                'role_labels' => $roleLabels,
                'permissions' => $permissions,
                'is_admin' => (bool) $user->is_admin,
                'is_super_admin' => (bool) $user->is_super_admin,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'role_label' => implode('، ', $roleLabels),
        ];
    }

    public function rememberCurrentAccess(User $user, string|int $chatId): void
    {
        $snapshot = $this->snapshot($user);
        $existing = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        $values = [
            'user_id' => $user->id,
            'menu_signature' => $snapshot['signature'],
            'menu_role_label' => $snapshot['role_label'],
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('bale_subscribers')->where('id', $existing->id)->update($values);
        } else {
            DB::table('bale_subscribers')->insert($values + [
                'bale_user_id' => (string) $chatId,
                'started_at' => now(),
                'created_at' => now(),
            ]);
        }
    }

    public function refreshIfChanged(BaleBotService $bot, User $user, string|int $chatId): bool
    {
        $current = $this->snapshot($user);
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();

        if (!$subscriber || !filled($subscriber->menu_signature)) {
            $this->send($bot, $user, $chatId);
            return true;
        }

        if (hash_equals((string) $subscriber->menu_signature, $current['signature'])) return false;

        $old = $subscriber->menu_role_label ?: 'بدون سمت';
        $bot->sendMessage($chatId, $old !== $current['role_label']
            ? "نقش شما از «{$old}» به «{$current['role_label']}» تغییر کرده است."
            : "دسترسی‌های نقش «{$current['role_label']}» شما به‌روزرسانی شده است.");

        $this->send($bot, $user, $chatId);
        return true;
    }

    private function twoColumnRows(array $rows): array
    {
        $buttons = [];
        foreach ($rows as $row) {
            $button = $row[0] ?? null;
            if ($button) $buttons[] = $button;
        }

        $paired = [];
        foreach (array_chunk($buttons, 2) as $pair) {
            $paired[] = $pair;
        }

        return $paired;
    }


    private function canUsePermission(User $user, string $permission): bool
    {
        if ($permission === 'sales.create') {
            if ($user->is_super_admin) return true;
            if ($user->businessUnits()->exists()) {
                return $user->businessUnits()->where('is_active', true)->get()
                    ->contains(fn ($unit) => $user->hasPermissionInUnit($permission, $unit));
            }
        }

        return $user->hasPermission($permission);
    }

    private function keyboard(array $rows): array
    {
        $rows = $this->twoColumnRows($rows);
        $rows[] = [
            ['text' => '↩️ بازگشت به منوی اصلی'],
            ['text' => '❌ لغو عملیات'],
        ];

        return [
            'keyboard' => $rows,
            'resize_keyboard' => true,
            'one_time_keyboard' => false,
            'is_persistent' => true,
        ];
    }

    public function send(BaleBotService $bot, User $user, string|int $chatId): void
    {
        if (!$user->isStaffAccount()) {
            $bot->sendMessage($chatId, "سلام ".$user->name." عزیز 🌸\nاز منوی زیر استفاده کن.", [
                'keyboard' => [
                    [['text' => '🛍 محصولات فروشگاه'], ['text' => '📦 سفارش‌های من']],
                    [['text' => '💬 پشتیبانی']],
                ],
                'resize_keyboard' => true,
                'is_persistent' => true,
            ]);
            $this->rememberCurrentAccess($user, $chatId);
            return;
        }

        $rows = [];
        $add = function (string $label, string $permission) use (&$rows, $user): void {
            if ($this->canUsePermission($user, $permission)) $rows[] = [['text' => $label]];
        };

        $add('📊 نمای کلی', 'reports.view');
        if ($user->hasPermission('orders.view') || $user->hasPermission('receipts.review')) {
            $rows[] = [['text' => '📦 سفارش‌ها']];
        }
        if ($user->hasPermission('catalog.view') || $user->hasPermission('inventory.manage')) {
            $rows[] = [['text' => '🧴 محصولات']];
        }
        if ($user->hasPermission('categories.view') || $user->hasPermission('categories.manage')) {
            $rows[] = [['text' => '🗂 دسته‌بندی‌ها']];
        }
        $add('👥 مشتریان', 'orders.view');
        $add('📈 گزارش فروش', 'reports.view');
        $add('📉 گزارش موجودی', 'inventory.view');
        $add('🏷 کدهای تخفیف', 'settings.manage');
        $add('⭐ نظرات محصولات', 'reviews.manage');
        $add('💬 صندوق پشتیبانی', 'support.manage');
        $add('✉️ پیام‌های تماس', 'reports.view');
        $add('⚙️ تنظیمات فروشگاه', 'settings.manage');
        $add('🎁 برنامه وفاداری', 'settings.manage');
        $add('🛒 فروش حضوری', 'sales.create');
        $add('👤 مدیریت کارکنان', 'users.manage');

        if ($user->is_super_admin) $rows[] = [['text' => '🚀 انتشار نسخه سایت']];

        $rows = $this->twoColumnRows($rows);

        $bot->sendMessage($chatId, $user->is_super_admin
            ? 'سلام مدیر کل عزیز؛ پنل مدیریت بله آماده است.'
            : 'سلام '.$user->name.' عزیز؛ بخش موردنظر را انتخاب کن.', [
                'keyboard' => $rows,
                'resize_keyboard' => true,
                'one_time_keyboard' => false,
                'is_persistent' => true,
            ]);

        $this->rememberCurrentAccess($user, $chatId);
    }

    public function submenu(BaleBotService $bot, User $user, string|int $chatId, string $section): void
    {
        $rows = [];
        $add = function (string $label, string $permission) use (&$rows, $user): void {
            if ($user->hasPermission($permission)) $rows[] = [['text' => $label]];
        };

        switch ($section) {
            case 'products':
                $add('🔎 جست‌وجو و مشاهده محصول', 'catalog.view');
                $add('📦 اصلاح موجودی', 'inventory.manage');
                break;

            case 'orders':
                $add('📋 سفارش‌های در انتظار', 'orders.view');
                $add('🧾 رسیدهای پرداخت', 'receipts.review');
                break;

            case 'categories':
                $add('📂 فهرست دسته‌بندی‌ها', 'categories.view');
                $add('➕ افزودن دسته‌بندی', 'categories.manage');
                break;

            case 'customers':
                $add('👥 فهرست مشتریان', 'orders.view');
                $add('🔎 جست‌وجوی مشتری', 'orders.view');
                break;

            case 'reports':
                $add('📊 گزارش فروش امروز', 'reports.view');
                $add('📅 گزارش بازه دلخواه', 'reports.view');
                break;

            case 'inventory':
                $add('📉 گزارش موجودی', 'inventory.view');
                break;

            case 'discounts':
                $add('🏷 فهرست کدهای تخفیف', 'settings.manage');
                $add('➕ ساخت کد تخفیف', 'settings.manage');
                break;

            case 'reviews':
                $add('⭐ نظرات در انتظار بررسی', 'reviews.manage');
                break;

            case 'support':
                $add('💬 مشاهده صندوق تیکت‌ها', 'support.manage');
                break;

            case 'messages':
                $add('✉️ پیام‌های فرم تماس', 'reports.view');
                break;

            case 'settings':
                $add('⚙️ خلاصه تنظیمات فروشگاه', 'settings.manage');
                break;

            case 'loyalty':
                $add('🎁 وضعیت برنامه وفاداری', 'settings.manage');
                break;

            case 'pos':
                $add('🛒 ثبت فروش جدید', 'sales.create');
                break;

            case 'staff':
                $add('👤 انتخاب کارمند برای مدیریت', 'users.manage');
                $add('➕ ایجاد کارمند', 'users.manage');
                break;

            case 'overview':
                $add('📊 گزارش فروش امروز', 'reports.view');
                break;

            case 'deploy':
                if ($user->is_super_admin) $rows[] = [['text' => '🚀 درخواست انتشار نسخه سایت']];
                break;
        }

        $bot->sendMessage($chatId, 'عملیات این بخش را انتخاب کن:', $this->keyboard($rows));
    }
}
