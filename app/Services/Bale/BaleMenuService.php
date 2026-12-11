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

        $label = implode('، ', $roleLabels);
        $signature = hash('sha256', json_encode([
            'roles' => $roles->pluck('id')->sort()->values()->all(),
            'role_labels' => $roleLabels,
            'permissions' => $permissions,
            'is_admin' => (bool) $user->is_admin,
            'is_super_admin' => (bool) $user->is_super_admin,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ['signature' => $signature, 'role_label' => $label];
    }

    public function rememberCurrentAccess(User $user, string|int $chatId): void
    {
        $snapshot = $this->snapshot($user);
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        $values = [
            'user_id' => $user->id,
            'menu_signature' => $snapshot['signature'],
            'menu_role_label' => $snapshot['role_label'],
            'updated_at' => now(),
        ];

        if ($subscriber) {
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update($values);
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

        if (hash_equals((string) $subscriber->menu_signature, $current['signature'])) {
            return false;
        }

        $previousRole = filled($subscriber->menu_role_label) ? $subscriber->menu_role_label : 'بدون سمت';
        $currentRole = $current['role_label'];

        if ($previousRole !== $currentRole) {
            $notice = "نقش شما از «{$previousRole}» به «{$currentRole}» تغییر کرده است.\nلطفاً با منوی جدید آشنا شوید.";
        } else {
            $notice = "دسترسی‌های نقش «{$currentRole}» شما به‌روزرسانی شده است.\nلطفاً با منوی جدید آشنا شوید.";
        }

        $bot->sendMessage($chatId, $notice);
        $this->send($bot, $user, $chatId);

        return true;
    }

    public function send(BaleBotService $bot, User $user, string|int $chatId): void
    {
        if (!$user->isStaffAccount()) {
            $bot->sendMessage(
                $chatId,
                "سلام ".$user->name." عزیز 🌸\nبه ربات فروشگاه خوش آمدی. از منوی زیر استفاده کن.",
                [
                    'inline_keyboard' => [
                        [['text' => '🛍 محصولات فروشگاه', 'callback_data' => 'customer.products']],
                        [['text' => '📦 سفارش‌های من', 'callback_data' => 'customer.orders']],
                        [['text' => '💬 پشتیبانی', 'callback_data' => 'customer.support']],
                        [['text' => '🔔 دریافت تخفیف‌ها و پیشنهادها', 'callback_data' => 'marketing.optin']],
                        [['text' => '🔕 لغو پیام‌های تبلیغاتی', 'callback_data' => 'marketing.optout']],
                    ],
                ]
            );

            $this->rememberCurrentAccess($user, $chatId);
            return;
        }

        $buttons = [];
        if ($user->hasPermission('orders.view')) $buttons[] = [['text' => '📦 سفارش‌های عملیاتی', 'callback_data' => 'orders.pending']];
        if ($user->hasPermission('receipts.review')) $buttons[] = [['text' => '🧾 رسیدهای منتظر بررسی', 'callback_data' => 'receipts.pending']];
        if ($user->hasPermission('inventory.manage')) $buttons[] = [['text' => '✏️ اصلاح موجودی محصول', 'callback_data' => 'inventory.search']];
        if ($user->hasPermission('inventory.view')) $buttons[] = [['text' => '📉 مشاهده محصولات با موجودی کم', 'callback_data' => 'inventory.low']];
        if ($user->hasPermission('reports.view')) $buttons[] = [['text' => '📊 گزارش فروش امروز', 'callback_data' => 'reports.today']];
        if ($user->hasPermission('sales.create')) $buttons[] = [['text' => '🛒 ثبت فروش حضوری', 'callback_data' => 'pos.start']];
        if ($user->hasPermission('catalog.view')) $buttons[] = [['text' => '🔎 جست‌وجوی محصول', 'callback_data' => 'products.search']];
        if ($user->hasPermission('support.manage')) $buttons[] = [['text' => '💬 صندوق پشتیبانی', 'callback_data' => 'support.open']];

        // Website sections are linked directly, while each destination keeps
        // enforcing its own middleware permission on the server.
        $siteLinks = [
            'orders.view' => ['📚 مدیریت سفارش‌ها', '/admin/orders'],
            'catalog.view' => ['🛍 مدیریت محصولات', '/admin/products'],
            'categories.view' => ['🗂 مدیریت دسته‌بندی‌ها', '/admin/categories'],
            'reports.view' => ['📈 گزارش‌های کامل', '/admin/reports'],
            'sales.create' => ['🧾 پنل فروش حضوری', '/admin/pos'],
            'reviews.manage' => ['⭐ مدیریت دیدگاه‌ها', '/admin/reviews'],
            'settings.manage' => ['⚙️ تنظیمات فروشگاه', '/admin/settings'],
            'users.manage' => ['👥 مدیریت کارکنان و دسترسی‌ها', '/admin/staff'],
        ];
        foreach ($siteLinks as $permission => [$label, $path]) {
            if ($user->hasPermission($permission)) {
                $buttons[] = [['text' => $label, 'url' => url($path)]];
            }
        }

        if ($user->hasPermission('inventory.view')) {
            $buttons[] = [['text' => '📦 گزارش موجودی انبار', 'url' => url('/admin/reports/inventory')]];
        }

        if ($user->is_super_admin) {
            $buttons[] = [['text' => '🔐 تنظیمات امنیتی و اتصال سرویس‌ها', 'url' => url('/admin/settings')]];
            $buttons[] = [['text' => '🚀 درخواست انتشار نسخه سایت', 'callback_data' => 'superadmin.deploy']];
        }

        $bot->sendMessage(
            $chatId,
            $user->is_super_admin
                ? 'سلام مدیر کل عزیز؛ دسترسی کامل سوپرادمین فعال است. تمام بخش‌های مدیریتی در دسترس شماست.'
                : 'سلام '.$user->name.' عزیز؛ منوی متناسب با دسترسی‌های اختصاصی شما آماده است.',
            ['inline_keyboard' => $buttons]
        );

        $this->rememberCurrentAccess($user, $chatId);
    }
}
