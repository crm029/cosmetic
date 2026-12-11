<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\BaleBotService;
use App\Services\NotificationDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BaleUpdateDispatcher
{
    public function __construct(
        private readonly BaleMenuService $menu,
        private readonly BaleOrderService $orders,
        private readonly BaleReceiptService $receipts,
        private readonly BaleInventoryService $inventory,
        private readonly BaleReportService $reports,
        private readonly BaleProductService $products,
        private readonly BaleNotificationService $notifications,
        private readonly BalePosService $pos,
    ) {
    }

    public function dispatch(array $update, BaleBotService $bot, ?string $ipAddress = null): void
    {
        $message = $update['message'] ?? null;
        $callback = $update['callback_query'] ?? null;
        $senderId = data_get($message, 'from.id', data_get($callback, 'from.id'));
        $chatId = data_get($message, 'chat.id', data_get($callback, 'message.chat.id'));

        if (!$senderId || !$chatId) return;

        $chatType = data_get($message, 'chat.type', data_get($callback, 'message.chat.type'));
        if ($chatType !== 'private' || (string) $chatId !== (string) $senderId) return;

        $text = trim((string) data_get($message, 'text', ''));
        $action = (string) data_get($callback, 'data', '');
        $keyboardActions = [
            '📊 نمای کلی' => 'menu.section.overview',
            '📦 سفارش‌ها' => 'menu.section.orders',
            '🧴 محصولات' => 'menu.section.products',
            '🗂 دسته‌بندی‌ها' => 'menu.section.categories',
            '👥 مشتریان' => 'menu.section.customers',
            '📈 گزارش فروش' => 'menu.section.reports',
            '📉 گزارش موجودی' => 'menu.section.reports',
            '🏷 کدهای تخفیف' => 'menu.section.discounts',
            '⭐ نظرات محصولات' => 'menu.section.reviews',
            '💬 صندوق پشتیبانی' => 'menu.section.support',
            '✉️ پیام‌ها' => 'menu.section.messages',
            '⚙️ تنظیمات' => 'menu.section.settings',
            '🛒 فروش حضوری' => 'menu.section.pos',
            '👤 کاربران و دسترسی‌ها' => 'menu.section.staff',
            '🚀 انتشار نسخه سایت' => 'menu.section.deploy',
            '🔎 مشاهده و جست‌وجوی محصول' => 'products.search',
            '➕ افزودن محصول' => 'products.search',
            '✏️ ویرایش محصول' => 'products.search',
            '📦 اصلاح موجودی' => 'inventory.search',
            '🗂 مدیریت دسته‌بندی‌ها' => 'menu.section.categories',
            '📋 سفارش‌های در انتظار' => 'orders.pending',
            '🧾 رسیدهای پرداخت' => 'receipts.pending',
            '🗂 مشاهده دسته‌بندی‌ها' => 'menu.section.categories',
            '👥 مشاهده مشتریان' => 'menu.section.customers',
            '📊 گزارش امروز' => 'reports.today',
            '📉 گزارش تغییرات موجودی' => 'inventory.low',
            '🏷 مدیریت کدهای تخفیف' => 'menu.section.discounts',
            '⭐ مدیریت نظرات' => 'menu.section.reviews',
            '💬 مشاهده تیکت‌ها' => 'support.open',
            '✉️ مشاهده پیام‌ها' => 'menu.section.messages',
            '⚙️ تنظیمات فروشگاه' => 'menu.section.settings',
            '🎁 برنامه وفاداری' => 'menu.section.settings',
            '🛒 ثبت فروش جدید' => 'pos.start',
            '👤 مدیریت کارکنان و دسترسی‌ها' => 'staff.open',
            '📊 نمایش نمای کلی' => 'reports.today',
            '↩️ بازگشت به منوی اصلی' => 'menu.back',
            '❌ لغو عملیات' => 'menu.cancel',
            '🛍 محصولات فروشگاه' => 'customer.products',
            '📦 سفارش‌های من' => 'customer.orders',
            '💬 پشتیبانی' => 'customer.support',
        ];
        if ($action === '' && isset($keyboardActions[$text])) {
            $action = $keyboardActions[$text];
            $text = '';
        }
        $contact = data_get($message, 'contact');
        if ($contact) {
            $this->handleSharedContact((array) $contact, (string) $senderId, (string) $chatId, $bot);
            return;
        }

        $user = User::where('bale_user_id', (string) $senderId)->first();
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->first();

        if ($text === '/start' || $action === 'menu') {
            DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->update([
                'conversation_state' => null,
                'conversation_data' => null,
                'support_mode' => false,
                'updated_at' => now(),
            ]);

            if (!$user) {
                if ($subscriber && filled($subscriber->mobile)) $this->sendGuestMainMenu((string) $chatId, $bot);
                else $this->sendPhoneRequest((string) $chatId, $bot);
                return;
            }

            if (!$user->is_active) {
                $bot->sendMessage($chatId, 'حساب شما غیرفعال است. برای راهنمایی با پشتیبانی فروشگاه تماس بگیرید.');
                return;
            }

            if ($user->isStaffAccount()) $this->menu->send($bot, $user, $chatId);
            else $this->customerUpdate($bot, $user, $chatId, '/start', '', []);
            return;
        }

        if (!$user) {
            if (!$subscriber || !filled($subscriber->mobile)) {
                $this->sendPhoneRequest((string) $senderId, $bot);
            } elseif ($action === 'customer.products') {
                $this->sendCustomerProducts($bot, $chatId);
            } elseif ($action === 'customer.orders') {
                $bot->sendMessage($chatId, 'برای مشاهده سفارش‌ها، ابتدا در سایت ثبت‌نام یا وارد حساب کاربری‌ات شو.');
            } elseif ($action === 'customer.support') {
                DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)
                    ->update(['support_mode' => true, 'updated_at' => now()]);
                $bot->sendMessage($chatId, 'پیام خود را در یک پیام برای پشتیبانی بنویس. تیکت فقط برای مدیر فروشگاه ارسال می‌شود.');
            } elseif ($text !== '' && $subscriber && $subscriber->support_mode) {
                $ticket = $this->createTicket(
                    null,
                    (string) $senderId,
                    (string) ($subscriber->mobile ?? ''),
                    (string) data_get($message, 'from.first_name', 'مشتری بله'),
                    $text,
                    $bot
                );
                DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)
                    ->update(['support_mode' => false, 'updated_at' => now()]);
                $bot->sendMessage($chatId, 'تیکت پشتیبانی شما با شماره #'.$ticket->id.' ثبت شد. مدیر فروشگاه مطلع شد.');
            } else {
                $this->sendGuestMainMenu((string) $senderId, $bot);
            }
            return;
        }

        if (!$user->is_active) {
            $bot->sendMessage($chatId, 'حساب شما غیرفعال است. برای راهنمایی با پشتیبانی فروشگاه تماس بگیرید.');
            return;
        }

        try {
            if ($callback) $bot->answerCallback((string) data_get($callback, 'id'));

            if ($this->menu->refreshIfChanged($bot, $user, $chatId)) {
                return;
            }

            $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->first();
            $handledBeforeStaffDispatch = false;
            if ($action === 'menu.back' || $action === 'menu.cancel') {
                DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->update([
                    'conversation_state' => null, 'conversation_data' => null,
                    'support_mode' => false, 'updated_at' => now(),
                ]);
                $this->menu->send($bot, $user, $chatId);
                return;
            } elseif (preg_match('/^menu\\.section\\.(overview|orders|products|categories|customers|reports|discounts|reviews|support|messages|settings|pos|staff|deploy)$/', $action, $sectionMatch)) {
                $section = $sectionMatch[1];
                $permissionBySection = [
                    'overview' => 'reports.view', 'orders' => 'orders.view', 'products' => 'catalog.view',
                    'categories' => 'categories.view', 'customers' => 'orders.view', 'reports' => 'reports.view',
                    'discounts' => 'settings.manage', 'reviews' => 'reviews.manage', 'support' => 'support.manage',
                    'messages' => 'reports.view', 'settings' => 'settings.manage', 'pos' => 'sales.create',
                    'staff' => 'users.manage',
                ];
                if (isset($permissionBySection[$section])) abort_unless($user->hasPermission($permissionBySection[$section]), 403);
                if ($section === 'deploy') abort_unless($user->is_super_admin, 403);
                $this->menu->submenu($bot, $user, $chatId, $section);
                return;
            } elseif ($action === 'staff.open') {
                $handledBeforeStaffDispatch = true;
                $this->showStaffList($bot, $user, $chatId);
            } elseif (preg_match('/^staff\\.permissions\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->showStaffPermissions($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^staff\\.toggle\\.(\\d+)\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->toggleStaffPermission($bot, $user, $chatId, (int) $match[1], (int) $match[2]);
            } elseif ($action === 'superadmin.deploy') {
                $handledBeforeStaffDispatch = true;
                abort_unless($user->is_super_admin, 403);
                $bot->sendMessage($chatId, '⚠️ درخواست انتشار نسخه جدید سایت ثبت شود؟', [
                    'inline_keyboard' => [
                        [['text' => '✅ بله، ثبت درخواست انتشار', 'callback_data' => 'superadmin.deploy.confirm']],
                        [['text' => 'لغو', 'callback_data' => 'conversation.cancel']],
                    ],
                ]);
            } elseif ($action === 'superadmin.deploy.confirm') {
                $handledBeforeStaffDispatch = true;
                abort_unless($user->is_super_admin, 403);
                $this->requestDeploymentFromBale($bot, $user, $chatId);
            } elseif ($action === 'conversation.cancel') {
                DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->update([
                    'conversation_state' => null,
                    'conversation_data' => null,
                    'support_mode' => false,
                    'updated_at' => now(),
                ]);
                $this->menu->send($bot, $user, $chatId);
                return;
            }

            if ($user->isStaffAccount() && !$handledBeforeStaffDispatch) {
                if ($text !== '' && $subscriber && $subscriber->conversation_state === 'product.edit') {
                    $this->products->handleEditInput($bot, $user, $chatId, $text);
                } elseif ($text !== '' && $subscriber && str_starts_with((string) $subscriber->conversation_state, 'pos.')) {
                    $this->pos->handleInput($bot, $user, $chatId, $text);
                } elseif ($text !== '' && $subscriber && str_starts_with((string) $subscriber->conversation_state, 'inventory.')) {
                    $this->inventory->handleInput($bot, $user, $chatId, $text);
                } elseif (preg_match('/^inventory\\.adjust\\.(\\d+)\\.(\\d+)$/', $action, $match)) {
                    $this->inventory->startAdjustment($bot, $user, $chatId, (int) $match[1], (int) $match[2]);
                } elseif ($action === 'inventory.direction.add' || $action === 'inventory.direction.remove') {
                    $this->inventory->chooseDirection($bot, $user, $chatId, str_ends_with($action, '.add') ? 'add' : 'remove');
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'support.reply') {
                    $this->replyToTicketFromBale($bot, $user, $chatId, $text, (array) json_decode($subscriber->conversation_data ?: '{}', true));
                } elseif ($action === 'support.open') {
                    if ($subscriber && $subscriber->conversation_state === 'support.reply') {
                        DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->update([
                            'conversation_state' => null,
                            'conversation_data' => null,
                            'updated_at' => now(),
                        ]);
                    }
                    $this->showSupportInbox($bot, $user, $chatId);
                } elseif (preg_match('/^support.close\\.(\\d+)$/', $action, $match)) {
                    $this->closeTicketFromBale($bot, $user, $chatId, (int) $match[1]);
                } elseif (preg_match('/^support.reply\.(\d+)$/', $action, $match)) {
                    abort_unless($user->hasPermission('support.manage'), 403);
                    $ticket = SupportTicket::findOrFail((int) $match[1]);
                    DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->update([
                        'conversation_state' => 'support.reply',
                        'conversation_data' => json_encode(['ticket_id' => $ticket->id], JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
                    $bot->sendMessage($chatId, 'پاسخ تیکت #'.$ticket->id.' را ارسال کن:', [
                        'inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]],
                    ]);
                } elseif ($text === '/start' || $action === 'menu') {
                    $this->menu->send($bot, $user, $chatId);
                } elseif ($action === 'pos.start') {
                    $this->pos->start($bot, $user, $chatId);
                } elseif (preg_match('/^pos\\.select\\.(\\d+)\\.(\\d+)$/', $action, $match)) {
                    $this->pos->selectProduct($bot, $user, $chatId, (int) $match[1], (int) $match[2]);
                } elseif ($action === 'pos.price.website' || $action === 'pos.price.custom') {
                    $this->pos->choosePrice($bot, $user, $chatId, str_ends_with($action, '.website') ? 'website' : 'custom');
                } elseif ($action === 'pos.payment.cash' || $action === 'pos.payment.card') {
                    $this->pos->choosePayment($bot, $user, $chatId, str_ends_with($action, '.cash') ? 'cash' : 'card');
                } elseif ($action === 'orders.pending') {
                    $this->orders->pending($bot, $user, $chatId);
                } elseif (preg_match('/^orders\\.detail\\.(\\d+)$/', $action, $match)) {
                    $this->orders->detail($bot, $user, $chatId, (int) $match[1]);
                } elseif (preg_match('/^orders\\.status\\.(\\d+)\\.([a-z_]+)$/', $action, $match)) {
                    $this->orders->updateStatus($bot, $user, $chatId, (int) $match[1], $match[2], app(\App\Services\SmsService::class));
                } elseif ($action === 'receipts.pending') {
                    $this->receipts->pending($bot, $user, $chatId);
                } elseif (preg_match('/^receipts\\.(approve|reject)\\.(\\d+)$/', $action, $match)) {
                    $this->receipts->reviewFromBale($bot, $user, $chatId, (int) $match[2], $match[1] === 'approve' ? 'approve' : 'reject', app(\App\Services\OrderFulfillmentService::class));
                } elseif ($action === 'inventory.low') {
                    $this->inventory->lowStock($bot, $user, $chatId);
                } elseif ($action === 'inventory.search') {
                    $this->inventory->promptAdjustment($bot, $user, $chatId);
                } elseif ($action === 'reports.today') {
                    $this->reports->today($bot, $user, $chatId);
                } elseif ($action === 'products.search') {
                    $this->products->prompt($bot, $user, $chatId);
                } elseif (preg_match('/^products\\.edit\\.(\\d+)$/', $action, $match)) {
                    $this->products->startEdit($bot, $user, $chatId, (int) $match[1]);
                } elseif (preg_match('/^products\\.field\\.(\\d+)\\.([a-z_]+)$/', $action, $match)) {
                    $this->products->chooseField($bot, $user, $chatId, (int) $match[1], $match[2]);
                } elseif (preg_match('/^products\\.active\\.(\\d+)$/', $action, $match)) {
                    $this->products->toggleActive($bot, $user, $chatId, (int) $match[1]);
                } elseif ($action === 'link.pos') {
                    $bot->sendMessage($chatId, 'ثبت فروش حضوری:', ['inline_keyboard' => [[['text' => 'ورود به صفحه ثبت فروش', 'url' => route('admin.pos', [], true)]]]]);
                } elseif ($action === 'link.support') {
                    $this->showSupportInbox($bot, $user, $chatId);
                } elseif ($text !== '' && !str_starts_with($text, '/')) {
                    $this->products->search($bot, $user, $chatId, $text);
                } else {
                    $this->menu->send($bot, $user, $chatId);
                }
            } else {
                $this->menu->rememberCurrentAccess($user, $chatId);
                $this->customerUpdate($bot, $user, $chatId, $text, $action, $message ?? []);
            }

            AdminAuditLog::create([
                'user_id' => $user->id,
                'source' => 'bale',
                'action' => 'bot.command',
                'metadata' => ['action' => $action ?: ($text === '/start' ? 'start' : 'message')],
                'ip_address' => $ipAddress,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Bale bot command failed.', [
                'user_id' => $user->id,
                'exception' => get_class($exception),
            ]);
            try {
                $bot->sendMessage($chatId, 'در اجرای این فرمان مشکلی پیش آمد. لطفاً دوباره تلاش کن.');
            } catch (\Throwable $ignored) {
                // The queue records failed updates for later inspection.
            }
            throw $exception;
        }
    }

    private function manageableStaff(User $actor)
    {
        $query = User::query()
            ->with('roles')
            ->where('id', '!=', $actor->id)
            ->where('is_super_admin', false)
            ->where(function ($builder) {
                $builder->where('is_admin', true)
                    ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['admin', 'warehouse', 'seller']));
            });

        if (!$actor->is_super_admin) {
            $query->where('is_admin', false)
                ->whereHas('roles', fn ($roles) => $roles->whereIn('name', ['warehouse', 'seller']))
                ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin'));
        }

        return $query->orderBy('name')->limit(15)->get();
    }

    private function assertCanManageStaffMember(User $actor, User $target): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('users.manage'), 403);
        abort_if($target->is_super_admin || $target->is($actor), 403);

        if (!$actor->is_super_admin) {
            abort_if($target->is_admin || $target->hasRole('admin'), 403);
            abort_unless($target->hasRole('warehouse') || $target->hasRole('seller'), 403);
        } else {
            abort_unless($target->is_admin || $target->hasRole('admin') || $target->hasRole('warehouse') || $target->hasRole('seller'), 403);
        }
    }

    private function showStaffList(BaleBotService $bot, User $actor, string|int $chatId): void
    {
        abort_unless($actor->hasPermission('users.manage'), 403);
        $staff = $this->manageableStaff($actor);

        if ($staff->isEmpty()) {
            $bot->sendMessage($chatId, 'کارمند یا ادمینی برای مدیریت پیدا نشد.');
            return;
        }

        $buttons = [];
        $lines = [];
        foreach ($staff as $member) {
            $role = $member->is_admin || $member->hasRole('admin')
                ? 'ادمین'
                : ($member->roles->first()?->label ?? 'کارمند');
            $lines[] = '• '.$member->name.' | '.$role.' | '.($member->is_active ? 'فعال' : 'غیرفعال');
            $buttons[] = [[
                'text' => '🔐 دسترسی‌های '.$member->name,
                'callback_data' => 'staff.permissions.'.$member->id,
            ]];
        }
        $buttons[] = [['text' => '↩️ بازگشت به منوی اصلی', 'callback_data' => 'menu']];
        $bot->sendMessage($chatId, "مدیریت کارکنان و ادمین‌ها\nبرای تغییر دسترسی، یک حساب را انتخاب کن:\n\n".implode("\n", $lines), ['inline_keyboard' => $buttons]);
    }

    private function showStaffPermissions(BaleBotService $bot, User $actor, string|int $chatId, int $targetId): void
    {
        $target = User::with(['roles', 'permissions'])->findOrFail($targetId);
        $this->assertCanManageStaffMember($actor, $target);

        $query = Permission::query()->orderBy('id');
        if (!$actor->is_super_admin) {
            $query->whereNotIn('name', ['users.manage', 'security.manage'])
                ->whereIn('id', $actor->permissions()->pluck('permissions.id'));
        }
        $permissions = $query->get();

        if ($permissions->isEmpty()) {
            $bot->sendMessage($chatId, 'هیچ دسترسی قابل واگذاری برای حساب شما وجود ندارد.');
            return;
        }

        $buttons = [];
        foreach ($permissions as $permission) {
            $enabled = $target->permissions->contains('id', $permission->id);
            $buttons[] = [[
                'text' => ($enabled ? '✅ ' : '⬜ ').($permission->label ?: $permission->name),
                'callback_data' => 'staff.toggle.'.$target->id.'.'.$permission->id,
            ]];
        }
        $buttons[] = [['text' => '↩️ بازگشت به فهرست کارکنان', 'callback_data' => 'staff.open']];
        $bot->sendMessage($chatId, "دسترسی‌های «{$target->name}»\nبرای افزودن یا لغو هر دسترسی، روی آن بزن:", ['inline_keyboard' => $buttons]);
    }

    private function toggleStaffPermission(BaleBotService $bot, User $actor, string|int $chatId, int $targetId, int $permissionId): void
    {
        $target = User::with(['roles', 'permissions'])->findOrFail($targetId);
        $this->assertCanManageStaffMember($actor, $target);

        $permissionQuery = Permission::query()->whereKey($permissionId);
        if (!$actor->is_super_admin) {
            $permissionQuery->whereNotIn('name', ['users.manage', 'security.manage'])
                ->whereIn('id', $actor->permissions()->pluck('permissions.id'));
        }
        $permission = $permissionQuery->firstOrFail();

        if ($target->permissions->contains('id', $permission->id)) {
            $target->permissions()->detach($permission->id);
            $verb = 'لغو شد';
            $enabled = false;
        } else {
            $target->permissions()->attach($permission->id);
            $verb = 'اعطا شد';
            $enabled = true;
        }

        AdminAuditLog::create([
            'user_id' => $actor->id,
            'source' => 'bale',
            'action' => 'staff.permission.toggled',
            'subject_type' => User::class,
            'subject_id' => $target->id,
            'metadata' => ['permission' => $permission->name, 'enabled' => $enabled],
        ]);

        $bot->sendMessage($chatId, 'دسترسی «'.($permission->label ?: $permission->name).'» برای '.$target->name.' '.$verb.'.');
        $this->showStaffPermissions($bot, $actor, $chatId, $target->id);
    }

    private function requestDeploymentFromBale(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->is_active && $user->is_super_admin, 403);

        $requestFile = dirname(base_path()).DIRECTORY_SEPARATOR.'.cosmetic-deploy-request';
        $handle = @fopen($requestFile, 'x');
        if (!$handle) {
            $bot->sendMessage($chatId, 'درخواست انتشار دیگری در صف است یا فایل درخواست در دسترس نیست. پس از پایان عملیات قبلی دوباره تلاش کن.');
            return;
        }

        $written = false;
        try {
            $written = fwrite($handle, now()->toIso8601String()) !== false;
            if (!fclose($handle)) $written = false;
        } catch (\Throwable $exception) {
            fclose($handle);
            @unlink($requestFile);
            throw $exception;
        }

        if (!$written) {
            @unlink($requestFile);
            $bot->sendMessage($chatId, 'ثبت درخواست انتشار ناموفق بود. لطفاً بعداً دوباره تلاش کن.');
            return;
        }

        AdminAuditLog::create([
            'user_id' => $user->id,
            'source' => 'bale',
            'action' => 'deploy.requested',
            'metadata' => ['requested_at' => now()->toIso8601String()],
        ]);

        Log::info('Deployment requested from Bale by superadmin.', ['user_id' => $user->id]);
        $bot->sendMessage($chatId, 'درخواست انتشار نسخه جدید با موفقیت ثبت شد. اجرای انتشار توسط سرویس دیپلوی سرور انجام می‌شود. ✅');
    }

    private function sendPhoneRequest(string $baleUserId, BaleBotService $bot): void
    {
        DB::table('bale_subscribers')->updateOrInsert(
            ['bale_user_id' => $baleUserId],
            ['started_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );

        $bot->sendMessage(
            $baleUserId,
            "برای شروع، لطفاً شماره موبایل خودت رو با دکمه زیر ارسال کن. 📱",
            [
                'keyboard' => [[['text' => '📱 اشتراک‌گذاری شماره موبایل', 'request_contact' => true]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => false,
            ]
        );
    }

    private function sendGuestMainMenu(string $baleUserId, BaleBotService $bot): void
    {
        $bot->sendMessage(
            $baleUserId,
            "شماره موبایل شما ثبت شده است. 🌸\nاز منوی اصلی تها کازمتیک استفاده کن.",
            [
                'inline_keyboard' => [
                    [['text' => '🛍 مشاهده محصولات', 'callback_data' => 'customer.products']],
                    [['text' => '📦 سفارش‌های من', 'callback_data' => 'customer.orders']],
                    [['text' => '💬 پشتیبانی', 'callback_data' => 'customer.support']],
                    [['text' => '🔑 ورود به سایت', 'url' => route('customer.login', [], true)]],
                    [['text' => '📝 ثبت‌نام در سایت', 'url' => route('customer.register', [], true)]],
                ],
            ]
        );
    }

    private function handleSharedContact(array $contact, string $senderId, string $chatId, BaleBotService $bot): void
    {
        $contactUserId = data_get($contact, 'user_id');
        if (!$contactUserId || (string) $contactUserId !== $senderId) {
            $bot->sendMessage($chatId, 'لطفاً فقط شماره موبایل خودت را با دکمه «اشتراک‌گذاری شماره موبایل» ارسال کن؛ ارسال شماره مخاطب دیگر پذیرفته نمی‌شود.');
            return;
        }

        $mobile = preg_replace('/\D+/', '', (string) data_get($contact, 'phone_number', ''));
        if (str_starts_with($mobile, '0098')) {
            $mobile = '0'.substr($mobile, 4);
        } elseif (str_starts_with($mobile, '98')) {
            $mobile = '0'.substr($mobile, 2);
        } elseif (preg_match('/^9[0-9]{9}$/', $mobile)) {
            $mobile = '0'.$mobile;
        }

        if (!preg_match('/^09[0-9]{9}$/', $mobile)) {
            $bot->sendMessage($chatId, 'شماره موبایل معتبر نیست. لطفاً دوباره از دکمه اشتراک‌گذاری شماره موبایل استفاده کن.');
            return;
        }

        $conflict = DB::table('bale_subscribers')
            ->where('mobile', $mobile)
            ->where('bale_user_id', '!=', $senderId)
            ->exists();

        if ($conflict) {
            $bot->sendMessage($chatId, 'این شماره قبلاً به حساب دیگری در ربات متصل شده است. برای بررسی با پشتیبانی فروشگاه تماس بگیر.');
            return;
        }

        $account = User::where('mobile', $mobile)->first();
        if ($account && !$account->is_active) {
            $bot->sendMessage($chatId, 'حساب متصل به این شماره غیرفعال است. برای راهنمایی با پشتیبانی تماس بگیر.');
            return;
        }
        if ($account && filled($account->bale_user_id) && (string) $account->bale_user_id !== $senderId) {
            $bot->sendMessage($chatId, 'این حساب سایت قبلاً به یک حساب بله دیگر متصل شده است. برای بررسی با پشتیبانی تماس بگیر.');
            return;
        }

        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', $senderId)->first();
        if ($subscriber && $subscriber->user_id && (!$account || (int) $subscriber->user_id !== (int) $account->id)) {
            $bot->sendMessage($chatId, 'این ربات قبلاً به حساب دیگری متصل شده است یا شماره واردشده با شماره حساب متصل مطابقت ندارد. برای بررسی با پشتیبانی تماس بگیر.');
            return;
        }

        DB::transaction(function () use ($senderId, $mobile, $account, $subscriber): void {
            if ($account && !filled($account->bale_user_id)) {
                $account->forceFill(['bale_user_id' => $senderId])->save();
            }

            DB::table('bale_subscribers')->updateOrInsert(
                ['bale_user_id' => $senderId],
                [
                    'user_id' => $account?->id ?? $subscriber?->user_id,
                    'mobile' => $mobile,
                    'started_at' => now(),
                    'updated_at' => now(),
                    'created_at' => $subscriber?->created_at ?? now(),
                ]
            );
        });

        $bot->sendMessage($chatId, 'شماره موبایل شما ثبت شد. ✅', ['remove_keyboard' => true]);

        if ($account) {
            $account->refresh();
            if ($account->isStaffAccount()) {
                $this->menu->send($bot, $account, $chatId);
            } else {
                $this->customerUpdate($bot, $account, $chatId, '/start', '', []);
            }
        } else {
            $this->sendGuestMainMenu($chatId, $bot);
        }
    }

    private function customerUpdate(BaleBotService $bot, User $user, string|int $chatId, string $text, string $action, array $message = []): void
    {
        if ($text === '/start' || $action === 'customer.menu' || ($action === '' && $text === '')) {
            $bot->sendMessage($chatId, "سلام ".$user->name." عزیز 🌸\nبه ربات فروشگاه خوش آمدی. از منوی زیر استفاده کن.", [
                'inline_keyboard' => [
                    [['text' => '🛍 محصولات فروشگاه', 'callback_data' => 'customer.products']],
                    [['text' => '📦 سفارش‌های من', 'callback_data' => 'customer.orders']],
                    [['text' => '💬 پشتیبانی', 'callback_data' => 'customer.support']],
                    [['text' => '🔔 دریافت تخفیف‌ها و پیشنهادها', 'callback_data' => 'marketing.optin']],
                    [['text' => '🔕 لغو پیام‌های تبلیغاتی', 'callback_data' => 'marketing.optout']],
                ],
            ]);
            $this->menu->rememberCurrentAccess($user, $chatId);
            return;
        }

        if ($action === 'marketing.optin' || $action === 'marketing.optout') {
            $enabled = $action === 'marketing.optin';
            DB::table('bale_subscribers')->updateOrInsert(
                ['bale_user_id' => (string) $chatId],
                [
                    'user_id' => $user->id,
                    'marketing_opt_in' => $enabled,
                    'opted_in_at' => $enabled ? now() : null,
                    'opted_out_at' => $enabled ? null : now(),
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
            $bot->sendMessage($chatId, $enabled
                ? 'عضویت شما در اعلان تخفیف‌ها فعال شد. هر زمان بخواهید می‌توانید لغوش کنید.'
                : 'ارسال پیام‌های تبلیغاتی برای شما غیرفعال شد.');
            return;
        }

        if ($action === 'customer.support') {
            DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)
                ->update(['support_mode' => true, 'updated_at' => now()]);
            $bot->sendMessage($chatId, 'پیام خود را در یک پیام برای پشتیبانی بنویس. تیکت فقط برای مدیر فروشگاه ارسال می‌شود.');
            return;
        }

        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        if ($text !== '' && $subscriber && $subscriber->support_mode) {
            $ticket = $this->createTicket(
                $user->id,
                (string) $chatId,
                (string) $user->mobile,
                $user->name,
                $text,
                $bot
            );
            DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)
                ->update(['support_mode' => false, 'updated_at' => now()]);
            $bot->sendMessage($chatId, 'تیکت پشتیبانی شما با شماره #'.$ticket->id.' ثبت شد. مدیر فروشگاه مطلع شد.');
            return;
        }

        if ($action === 'customer.products') {
            $this->sendCustomerProducts($bot, $chatId);
            return;
        }

        if ($action === 'customer.orders') {
            $orders = Order::where('user_id', $user->id)->with('items')->latest()->limit(8)->get();
            if ($orders->isEmpty()) {
                $bot->sendMessage($chatId, 'هنوز سفارشی در حساب شما ثبت نشده است.');
                return;
            }
            $lines = $orders->map(fn ($order) => $order->order_number.' | '.number_format($order->total).' تومان | '.$order->status);
            $buttons = $orders->map(fn ($order) => [[
                'text' => 'جزئیات '.$order->order_number,
                'callback_data' => 'customer.order.detail.'.$order->id,
            ]])->all();
            $bot->sendMessage($chatId, "سفارش‌های شما (جدیدترین ابتدا):\n".implode("\n", $lines->all()), ['inline_keyboard' => $buttons]);
            return;
        }

        if (preg_match('/^customer\.order\.detail\.(\d+)$/', $action, $match)) {
            $order = Order::where('user_id', $user->id)->with('items')->findOrFail((int) $match[1]);
            $lines = $order->items->map(fn ($item) => $item->product_name.' × '.$item->quantity.' — '.number_format($item->line_total).' تومان');
            $bot->sendMessage($chatId,
                "سفارش ".$order->order_number."\nوضعیت: ".$order->status."\nمبلغ: ".number_format($order->total)." تومان\nاقلام:\n".implode("\n", $lines->all())
            );
            return;
        }

        if ($text !== '' && !str_starts_with($text, '/')) {
            $this->sendCustomerProducts($bot, $chatId, $text);
            return;
        }

        $this->customerUpdate($bot, $user, $chatId, '/start', '', []);
    }

    private function createTicket(?int $userId, string $baleUserId, string $mobile, string $name, string $message, BaleBotService $bot): SupportTicket
    {
        $ticket = SupportTicket::create([
            'user_id' => $userId,
            'source' => 'bale',
            'bale_user_id' => $baleUserId,
            'customer_name' => $name ?: 'مشتری بله',
            'mobile' => $mobile ?: null,
            'message' => mb_substr($message, 0, 5000),
            'status' => 'open',
        ]);

        $this->notifications->notifyStoreManager(
            "🎫 تیکت پشتیبانی جدید از بله ثبت شد.\nشماره: #{$ticket->id}\nنام: {$ticket->customer_name}\nموبایل: ".($ticket->mobile ?: 'ثبت نشده')
        );

        return $ticket;
    }

    private function showSupportInbox(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('support.manage'), 403);
        $tickets = SupportTicket::with('responder')->latest()->limit(5)->get();
        if ($tickets->isEmpty()) {
            $bot->sendMessage($chatId, 'هنوز تیکتی در صندوق پشتیبانی ثبت نشده است.');
            return;
        }

        $statusLabels = [
            'open' => 'باز',
            'in_progress' => 'در حال بررسی',
            'answered' => 'پاسخ داده‌شده',
            'closed' => 'بسته‌شده',
        ];
        $lines = [];
        $buttons = [];
        foreach ($tickets as $ticket) {
            $source = $ticket->source === 'bale' ? 'بله' : 'سایت';
            $lines[] = "🎫 #{$ticket->id} | {$ticket->customer_name} | {$source} | ".($statusLabels[$ticket->status] ?? $ticket->status);
            $lines[] = 'پیام: '.mb_substr($ticket->message, 0, 300);
            if ($ticket->reply) $lines[] = 'پاسخ: '.mb_substr($ticket->reply, 0, 200);
            $lines[] = '—';

            $row = [];
            if ($ticket->status !== 'closed') {
                $row[] = ['text' => 'پاسخ #'.$ticket->id, 'callback_data' => 'support.reply.'.$ticket->id];
                $row[] = ['text' => 'بستن #'.$ticket->id, 'callback_data' => 'support.close.'.$ticket->id];
            }
            if ($row) $buttons[] = $row;
        }

        $buttons[] = [['text' => '🔄 مشاهده دوباره فهرست تیکت‌ها', 'callback_data' => 'support.open']];
        $bot->sendMessage($chatId, "صندوق مشترک تیکت‌های سایت و بله (جدیدترین ابتدا):\n".implode("\n", $lines), ['inline_keyboard' => $buttons]);
    }

    private function closeTicketFromBale(BaleBotService $bot, User $user, string|int $chatId, int $ticketId): void
    {
        abort_unless($user->hasPermission('support.manage'), 403);
        $ticket = SupportTicket::findOrFail($ticketId);
        $ticket->update(['status' => 'closed']);
        AdminAuditLog::create([
            'user_id' => $user->id,
            'source' => 'bale',
            'action' => 'support.ticket.closed',
            'subject_type' => SupportTicket::class,
            'subject_id' => $ticket->id,
            'metadata' => ['source' => $ticket->source],
        ]);

        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        $data = (array) json_decode($subscriber->conversation_data ?? '{}', true);
        if (($data['ticket_id'] ?? null) == $ticket->id) {
            DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
                'conversation_state' => null,
                'conversation_data' => null,
                'updated_at' => now(),
            ]);
        }

        $bot->sendMessage($chatId, 'تیکت #'.$ticket->id.' بسته شد. برای دیدن فهرست تیکت‌ها از دکمه زیر استفاده کن.', [
            'inline_keyboard' => [[['text' => '📂 مشاهده تیکت‌ها', 'callback_data' => 'support.open']]],
        ]);
    }

    private function replyToTicketFromBale(BaleBotService $bot, User $user, string|int $chatId, string $reply, array $data): void
    {
        abort_unless($user->hasPermission('support.manage'), 403);
        $ticket = SupportTicket::findOrFail((int) ($data['ticket_id'] ?? 0));
        $ticket->update([
            'status' => 'answered',
            'reply' => mb_substr($reply, 0, 3000),
            'replied_by' => $user->id,
            'replied_at' => now(),
        ]);
        app(NotificationDispatcher::class)->dispatch(
            User::find($ticket->user_id),
            User::find($ticket->user_id)?->mobile ?: $ticket->mobile,
            'support-ticket:'.$ticket->id.':reply:'.optional($ticket->replied_at)->timestamp.':'.hash('sha256', $reply),
            "پاسخ پشتیبانی فروشگاه به تیکت #{$ticket->id}:\n".$reply,
            false,
            'bale',
            $ticket->mobile,
            $ticket->bale_user_id
        );
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => null,
            'conversation_data' => null,
            'updated_at' => now(),
        ]);
        AdminAuditLog::create([
            'user_id' => $user->id,
            'source' => 'bale',
            'action' => 'support.ticket.replied',
            'subject_type' => SupportTicket::class,
            'subject_id' => $ticket->id,
            'metadata' => ['source' => $ticket->source],
        ]);
        $bot->sendMessage($chatId, 'پاسخ تیکت #'.$ticket->id.' ثبت شد. برای مشاهده سایر تیکت‌ها از دکمه زیر استفاده کن.', [
            'inline_keyboard' => [[['text' => '📂 مشاهده تیکت‌ها', 'callback_data' => 'support.open']]],
        ]);
    }

    private function sendCustomerProducts(BaleBotService $bot, string|int $chatId, ?string $term = null): void
    {
        $query = Product::where('is_active', true)->with('category')->latest();
        if ($term) {
            $query->where(function ($builder) use ($term) {
                $builder->where('name', 'like', '%'.$term.'%')
                    ->orWhere('brand', 'like', '%'.$term.'%')
                    ->orWhere('sku', 'like', '%'.$term.'%');
            });
        }

        $products = $query->limit(8)->get();
        if ($products->isEmpty()) {
            $bot->sendMessage($chatId, 'محصولی با این مشخصات پیدا نشد.');
            return;
        }

        $lines = $products->map(fn ($product) =>
            $product->name.' | '.number_format($product->price).' تومان'.($product->stock > 0 ? ' | موجود' : ' | ناموجود')
        );
        $buttons = $products->map(fn ($product) => [[
            'text' => 'مشاهده '.$product->name,
            'url' => route('products.show', $product, true),
        ]])->all();
        $bot->sendMessage($chatId, "محصولات فروشگاه:\n".implode("\n", $lines->all())."\n\nبرای جست‌وجو، نام یا برند محصول را ارسال کن.", $buttons ? ['inline_keyboard' => $buttons] : []);
    }
}
