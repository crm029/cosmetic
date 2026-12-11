<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Coupon;
use App\Models\LoyaltyProgramSetting;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Role;
use App\Models\StoreSetting;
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
            '📉 گزارش موجودی' => 'menu.section.inventory',
            '🏷 کدهای تخفیف' => 'menu.section.discounts',
            '⭐ نظرات محصولات' => 'menu.section.reviews',
            '💬 صندوق پشتیبانی' => 'menu.section.support',
            '✉️ پیام‌های تماس' => 'menu.section.messages',
            '⚙️ تنظیمات فروشگاه' => 'menu.section.settings',
            '🎁 برنامه وفاداری' => 'menu.section.loyalty',
            '🛒 فروش حضوری' => 'menu.section.pos',
            '👤 مدیریت کارکنان' => 'menu.section.staff',
            '🚀 انتشار نسخه سایت' => 'menu.section.deploy',
            '🚀 درخواست انتشار نسخه سایت' => 'superadmin.deploy',
            '🔎 جست‌وجو و مشاهده محصول' => 'products.search',
            '✏️ جست‌وجو برای ویرایش محصول' => 'products.search',
            '📦 اصلاح موجودی' => 'inventory.search',
            '📋 سفارش‌های در انتظار' => 'orders.pending',
            '🧾 رسیدهای پرداخت' => 'receipts.pending',
            '📂 فهرست دسته‌بندی‌ها' => 'categories.list',
            '➕ افزودن دسته‌بندی' => 'categories.create',
            '👥 فهرست مشتریان' => 'customers.list',
            '🔎 جست‌وجوی مشتری' => 'customers.search',
            '📊 گزارش فروش امروز' => 'reports.today',
            '📅 گزارش بازه دلخواه' => 'reports.range',
            '📉 گزارش موجودی' => 'inventory.low',
            '🏷 فهرست کدهای تخفیف' => 'discounts.list',
            '➕ ساخت کد تخفیف' => 'discounts.create',
            '⭐ نظرات در انتظار بررسی' => 'reviews.list',
            '💬 مشاهده صندوق تیکت‌ها' => 'support.open',
            '✉️ پیام‌های فرم تماس' => 'messages.list',
            '⚙️ خلاصه تنظیمات فروشگاه' => 'settings.summary',
            '🎁 وضعیت برنامه وفاداری' => 'loyalty.summary',
            '🛒 ثبت فروش جدید' => 'pos.start',
            '👤 انتخاب کارمند برای مدیریت' => 'staff.open',
            '➕ ایجاد کارمند' => 'staff.create',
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
            } elseif (preg_match('/^menu\\.section\\.(overview|orders|products|categories|customers|reports|inventory|discounts|reviews|support|messages|settings|loyalty|pos|staff|deploy)$/', $action, $sectionMatch)) {
                $section = $sectionMatch[1];
                $permissionBySection = [
                    'overview' => 'reports.view', 'orders' => 'orders.view', 'products' => 'catalog.view',
                    'categories' => 'categories.view', 'customers' => 'orders.view', 'reports' => 'reports.view',
                    'discounts' => 'settings.manage', 'reviews' => 'reviews.manage', 'support' => 'support.manage',
                    'messages' => 'reports.view', 'settings' => 'settings.manage', 'loyalty' => 'settings.manage', 'inventory' => 'inventory.view', 'pos' => 'sales.create',
                    'staff' => 'users.manage',
                ];
                if (isset($permissionBySection[$section])) abort_unless($user->hasPermission($permissionBySection[$section]), 403);
                if ($section === 'deploy') abort_unless($user->is_super_admin, 403);
                DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->update([
                    'conversation_state' => null, 'conversation_data' => null, 'support_mode' => false, 'updated_at' => now(),
                ]);
                $this->menu->submenu($bot, $user, $chatId, $section);
                return;
            } elseif ($action === 'categories.list') {
                $handledBeforeStaffDispatch = true;
                $this->showCategories($bot, $user, $chatId);
            } elseif ($action === 'categories.create') {
                $handledBeforeStaffDispatch = true;
                $this->promptCategoryCreate($bot, $user, $chatId);
            } elseif (preg_match('/^categories.rename.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->promptCategoryRename($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^categories.delete.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->deleteCategory($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^categories.move.(\\d+).(up|down)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->moveCategory($bot, $user, $chatId, (int) $match[1], $match[2]);
            } elseif (preg_match('/^categories\\.toggle\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->toggleCategory($bot, $user, $chatId, (int) $match[1]);
            } elseif ($action === 'customers.list') {
                $handledBeforeStaffDispatch = true;
                $this->showCustomers($bot, $user, $chatId);
            } elseif ($action === 'customers.search') {
                $handledBeforeStaffDispatch = true;
                $this->promptCustomerSearch($bot, $user, $chatId);
            } elseif (preg_match('/^customers\\.detail\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->showCustomerDetails($bot, $user, $chatId, (int) $match[1]);
            } elseif ($action === 'discounts.list') {
                $handledBeforeStaffDispatch = true;
                $this->showCoupons($bot, $user, $chatId);
            } elseif ($action === 'discounts.create') {
                $handledBeforeStaffDispatch = true;
                $this->promptCouponInput($bot, $user, $chatId, 'create');
            } elseif (preg_match('/^coupon.edit.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->promptCouponInput($bot, $user, $chatId, 'edit', (int) $match[1]);
            } elseif (preg_match('/^coupon.delete.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->deleteCoupon($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^coupon\\.toggle\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->toggleCoupon($bot, $user, $chatId, (int) $match[1]);
            } elseif ($action === 'reviews.list') {
                $handledBeforeStaffDispatch = true;
                $this->showReviews($bot, $user, $chatId);
            } elseif (preg_match('/^review\\.moderate\\.(\\d+)\\.(approved|rejected)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->moderateReview($bot, $user, $chatId, (int) $match[1], $match[2]);
            } elseif ($action === 'messages.list') {
                $handledBeforeStaffDispatch = true;
                $this->showContactMessages($bot, $user, $chatId);
            } elseif (preg_match('/^messages\\.detail\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->showContactMessageDetails($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^message\\.read\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->markContactMessageRead($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^messages\\.reply\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->promptContactMessageReply($bot, $user, $chatId, (int) $match[1]);
            } elseif ($action === 'reports.range') {
                $handledBeforeStaffDispatch = true;
                $this->promptSalesReportRange($bot, $user, $chatId);
            } elseif ($action === 'settings.summary') {
                $handledBeforeStaffDispatch = true;
                $this->showStoreSettings($bot, $user, $chatId);
            } elseif (preg_match('/^store\\.edit\\.(store_name|tagline|support_mobile|support_email|address|shipping_fee_toman|free_shipping_threshold_toman|ink_color|accent_color)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->promptStoreSetting($bot, $user, $chatId, $match[1]);
            } elseif (preg_match('/^loyalty\\.toggle\\.(login_enabled|bale_enabled|referral_new_enabled|referral_owner_enabled|purchase_enabled)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->toggleLoyaltySetting($bot, $user, $chatId, $match[1]);
            } elseif (preg_match('/^loyalty\\.edit\\.(login_points|bale_points|referral_new_points|referral_owner_points|purchase_amount_per_point)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->promptLoyaltySetting($bot, $user, $chatId, $match[1]);
            } elseif ($action === 'loyalty.summary') {
                $handledBeforeStaffDispatch = true;
                $this->showLoyaltySettings($bot, $user, $chatId);
            } elseif ($action === 'inventory.low') {
                $handledBeforeStaffDispatch = true;
                $this->inventory->lowStock($bot, $user, $chatId);
            } elseif ($action === 'staff.open') {
                $handledBeforeStaffDispatch = true;
                $this->showStaffList($bot, $user, $chatId);
            } elseif ($action === 'staff.create') {
                $handledBeforeStaffDispatch = true;
                $this->promptStaffCreate($bot, $user, $chatId);
            } elseif (preg_match('/^staff\\.create\\.role\\.(admin|warehouse|seller)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->startStaffCreate($bot, $user, $chatId, $match[1], (string) $senderId);
            } elseif (preg_match('/^staff\\.permissions\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->showStaffPermissions($bot, $user, $chatId, (int) $match[1]);
            } elseif (preg_match('/^staff\\.toggle\\.(\\d+)\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->toggleStaffPermission($bot, $user, $chatId, (int) $match[1], (int) $match[2]);
            } elseif (preg_match('/^staff\\.active\\.(\\d+)$/', $action, $match)) {
                $handledBeforeStaffDispatch = true;
                $this->toggleStaffActive($bot, $user, $chatId, (int) $match[1]);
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

            if ($user->isStaffAccount()) {
                if (!$handledBeforeStaffDispatch) {
                if ($text !== '' && $subscriber && $subscriber->conversation_state === 'orders.shipment') {
                    $this->orders->handleShipmentInput($bot, $user, $chatId, $text, app(\App\Services\SmsService::class));
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'staff.create.input') {
                    $this->handleStaffCreateInput($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && in_array($subscriber->conversation_state, ['category.create', 'category.rename'], true)) {
                    $this->handleCategoryInput($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'reports.range') {
                    $this->handleSalesReportRange($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'coupon.edit') {
                    $this->handleCouponInput($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'customer.search') {
                    $this->showCustomers($bot, $user, $chatId, $text);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'contact.reply') {
                    $this->handleContactMessageReply($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && in_array($subscriber->conversation_state, ['store.setting', 'loyalty.setting'], true)) {
                    $this->handleAdminSettingInput($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'product.create') {
                    $this->handleProductCreate($bot, $user, $chatId, $text, $subscriber);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'product.edit') {
                    $this->products->handleEditInput($bot, $user, $chatId, $text);
                } elseif ($text !== '' && $subscriber && $subscriber->conversation_state === 'product.search') {
                    $this->products->search($bot, $user, $chatId, $text);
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
                } elseif (preg_match('/^orders\\.stock\\.retry\\.(\\d+)$/', $action, $match)) {
                    $this->orders->retryStock($bot, $user, $chatId, (int) $match[1], app(\App\Services\OrderFulfillmentService::class), app(\App\Services\StockReservationService::class), app(\App\Services\SmsService::class));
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
                    $bot->sendMessage($chatId, 'این متن به هیچ عملیات فعالی متصل نیست. لطفاً یکی از دکمه‌های منو را انتخاب کن.');
                } else {
                    $bot->sendMessage($chatId, 'برای شروع، یکی از بخش‌های منوی مدیریت را انتخاب کن.');
                }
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


    private function promptProductCreate(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('catalog.manage'), 403);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'product.create', 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId,
            "افزودن محصول جدید به‌صورت پیش‌نویس:\n".
            "نام|قیمت تومان|موجودی|SKU یا خالی|برند یا خالی\n".
            "مثال: کرم آبرسان|250000|12|CRM-100|برند نمونه\n".
            "محصول پس از ایجاد غیرفعال می‌ماند تا تصویر و جزئیاتش را در سایت تکمیل و منتشر کنی."
        );
    }

    private function handleProductCreate(BaleBotService $bot, User $user, string|int $chatId, string $value, object $subscriber): void
    {
        abort_unless($user->hasPermission('catalog.manage'), 403);
        $parts = array_map('trim', explode('|', $value));
        if (count($parts) !== 5) {
            $bot->sendMessage($chatId, 'فرمت صحیح نیست. پنج مقدار را با | جدا کن: نام|قیمت|موجودی|SKU|برند');
            return;
        }
        [$name, $rawPrice, $rawStock, $sku, $brand] = $parts;
        $normalized = strtr($rawPrice.'|'.$rawStock, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        [$rawPrice, $rawStock] = explode('|', $normalized);
        $price = filter_var($rawPrice, FILTER_VALIDATE_INT);
        $stock = filter_var($rawStock, FILTER_VALIDATE_INT);
        if ($name === '' || mb_strlen($name) > 180 || $price === false || $price < 0 || $price > 1000000000000
            || $stock === false || $stock < 0 || $stock > 1000000
            || mb_strlen($sku) > 80 || mb_strlen($brand) > 120) {
            $bot->sendMessage($chatId, 'اطلاعات محصول معتبر نیست. نام، قیمت و موجودی را بررسی و دوباره ارسال کن.');
            return;
        }
        if ($sku !== '' && Product::where('sku', $sku)->exists()) {
            $bot->sendMessage($chatId, 'این SKU قبلاً برای محصول دیگری ثبت شده است. یک کد دیگر وارد کن.');
            return;
        }

        $product = Product::create([
            'name' => $name,
            'slug' => 'product-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(12)),
            'sku' => $sku !== '' ? $sku : null,
            'brand' => $brand !== '' ? $brand : null,
            'price' => $price,
            'stock' => $stock,
            'is_active' => false,
            'is_featured' => false,
        ]);
        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'product.created_as_draft',
            'subject_type' => Product::class, 'subject_id' => $product->id,
            'metadata' => ['name' => $name, 'sku' => $sku ?: null, 'price' => $price, 'stock' => $stock],
        ]);
        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null, 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'پیش‌نویس محصول «'.$product->name.'» ساخته شد. برای انتشار، تصویر و توضیحات را در سایت تکمیل کن. ✅');
        $this->products->prompt($bot, $user, $chatId);
    }

    private function showCategories(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('categories.view'), 403);
        $categories = Category::withCount('products')->orderBy('sort_order')->orderBy('name')->limit(30)->get();
        if ($categories->isEmpty()) { $bot->sendMessage($chatId, 'هنوز دسته‌بندی‌ای ثبت نشده است.'); return; }
        $lines = []; $buttons = [];
        foreach ($categories as $category) {
            $lines[] = '• '.$category->name.' | محصولات: '.$category->products_count.' | '.($category->is_active ? 'فعال' : 'غیرفعال');
            if ($user->hasPermission('categories.manage')) {
                $buttons[] = [
                    ['text' => ($category->is_active ? '⏸ ' : '▶️ ').$category->name, 'callback_data' => 'categories.toggle.'.$category->id],
                    ['text' => '✏️ ویرایش', 'callback_data' => 'categories.rename.'.$category->id],
                    ['text' => '🗑 حذف', 'callback_data' => 'categories.delete.'.$category->id],
                    ['text' => '⬆️', 'callback_data' => 'categories.move.'.$category->id.'.up'],
                    ['text' => '⬇️', 'callback_data' => 'categories.move.'.$category->id.'.down'],
                ];
            }
        }
        $bot->sendMessage($chatId, "دسته‌بندی‌های فروشگاه:\n".implode("\n", $lines), $buttons ? ['inline_keyboard' => $buttons] : []);
    }

    private function toggleCategory(BaleBotService $bot, User $user, string|int $chatId, int $categoryId): void
    {
        abort_unless($user->hasPermission('categories.manage'), 403);
        $category = Category::findOrFail($categoryId);
        $category->update(['is_active' => !$category->is_active]);
        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'category.visibility.toggled',
            'subject_type' => Category::class, 'subject_id' => $category->id,
            'metadata' => ['is_active' => (bool) $category->is_active],
        ]);
        $bot->sendMessage($chatId, 'وضعیت دسته‌بندی «'.$category->name.'» تغییر کرد. ✅');
        $this->showCategories($bot, $user, $chatId);
    }

    private function promptCategoryCreate(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('categories.manage'), 403);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'category.create', 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'نام دسته‌بندی جدید را ارسال کن:');
    }

    private function promptCategoryRename(BaleBotService $bot, User $user, string|int $chatId, int $categoryId): void
    {
        abort_unless($user->hasPermission('categories.manage'), 403);
        $category = Category::findOrFail($categoryId);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'category.rename',
            'conversation_data' => json_encode(['category_id' => $category->id], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'نام جدید دسته‌بندی «'.$category->name.'» را ارسال کن:');
    }

    private function handleCategoryInput(BaleBotService $bot, User $user, string|int $chatId, string $value, object $subscriber): void
    {
        abort_unless($user->hasPermission('categories.manage'), 403);
        $name = trim($value);
        if ($name === '' || mb_strlen($name) > 120) {
            $bot->sendMessage($chatId, 'نام دسته‌بندی باید بین ۱ تا ۱۲۰ نویسه باشد. دوباره ارسال کن:');
            return;
        }

        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        if ($subscriber->conversation_state === 'category.create') {
            $category = Category::create([
                'name' => $name,
                'slug' => 'category-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10)),
                'is_active' => true,
                'sort_order' => ((int) Category::max('sort_order')) + 1,
            ]);
            $action = 'category.created';
        } else {
            $category = Category::findOrFail((int) ($data['category_id'] ?? 0));
            $category->update(['name' => $name]);
            $action = 'category.renamed';
        }

        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => $action,
            'subject_type' => Category::class, 'subject_id' => $category->id,
            'metadata' => ['name' => $name],
        ]);
        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null, 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'دسته‌بندی ذخیره شد. ✅');
        $this->showCategories($bot, $user, $chatId);
    }

    private function moveCategory(BaleBotService $bot, User $user, string|int $chatId, int $categoryId, string $direction): void
    {
        abort_unless($user->hasPermission('categories.manage'), 403);
        abort_unless(in_array($direction, ['up', 'down'], true), 422);
        DB::transaction(function () use ($categoryId, $direction) {
            $category = Category::whereKey($categoryId)->lockForUpdate()->firstOrFail();
            $neighborQuery = Category::query()->where('id', '<>', $category->id);
            if ($direction === 'up') {
                $neighbor = $neighborQuery->where('sort_order', '<', $category->sort_order)->orderByDesc('sort_order')->first();
            } else {
                $neighbor = $neighborQuery->where('sort_order', '>', $category->sort_order)->orderBy('sort_order')->first();
            }
            if (!$neighbor) return;
            $currentOrder = $category->sort_order;
            $category->update(['sort_order' => $neighbor->sort_order]);
            $neighbor->update(['sort_order' => $currentOrder]);
        });

        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'category.order.changed',
            'subject_type' => Category::class, 'subject_id' => $categoryId,
            'metadata' => ['direction' => $direction],
        ]);
        $bot->sendMessage($chatId, 'ترتیب دسته‌بندی به‌روزرسانی شد. ✅');
        $this->showCategories($bot, $user, $chatId);
    }

    private function deleteCategory(BaleBotService $bot, User $user, string|int $chatId, int $categoryId): void
    {
        abort_unless($user->hasPermission('categories.manage'), 403);
        $category = Category::withCount('products')->findOrFail($categoryId);
        abort_unless($category->products_count === 0, 409, 'ابتدا محصولات این دسته‌بندی را به دسته دیگری منتقل کن.');
        $name = $category->name;
        $id = $category->id;
        $category->delete();
        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'category.deleted',
            'subject_type' => Category::class, 'subject_id' => $id,
            'metadata' => ['name' => $name],
        ]);
        $bot->sendMessage($chatId, 'دسته‌بندی «'.$name.'» حذف شد. ✅');
        $this->showCategories($bot, $user, $chatId);
    }

    private function showCustomers(BaleBotService $bot, User $user, string|int $chatId, ?string $term = null): void
    {
        abort_unless($user->hasPermission('orders.view'), 403);
        $query = User::query()
            ->where('is_admin', false)->where('is_super_admin', false)
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin', 'warehouse', 'seller']));
        if (filled($term)) {
            $term = mb_substr(trim($term), 0, 100);
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('mobile', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'));
        }
        $customers = $query->latest()->limit(15)->get();
        if ($customers->isEmpty()) {
            $bot->sendMessage($chatId, filled($term) ? 'مشتری‌ای با این مشخصات پیدا نشد.' : 'مشتری‌ای برای نمایش پیدا نشد.');
            return;
        }
        $lines = []; $buttons = [];
        foreach ($customers as $customer) {
            $lines[] = '• '.$customer->name.' | '.($customer->mobile ?: 'بدون موبایل');
            $buttons[] = [['text' => 'جزئیات '.$customer->name, 'callback_data' => 'customers.detail.'.$customer->id]];
        }
        $bot->sendMessage($chatId, (filled($term) ? "نتایج جست‌وجوی مشتری:\n" : "آخرین مشتریان ثبت‌شده:\n").implode("\n", $lines), ['inline_keyboard' => $buttons]);
    }

    private function promptCustomerSearch(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('orders.view'), 403);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'customer.search', 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'نام، شماره موبایل یا ایمیل مشتری را ارسال کن:');
    }

    private function showCustomerDetails(BaleBotService $bot, User $user, string|int $chatId, int $customerId): void
    {
        abort_unless($user->hasPermission('orders.view'), 403);
        $customer = User::where('is_admin', false)->where('is_super_admin', false)
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin','warehouse','seller']))
            ->findOrFail($customerId);
        $orders = Order::where('user_id', $customer->id)->latest()->limit(10)->get();
        $text = "👤 مشتری: {$customer->name}\nموبایل: ".($customer->mobile ?: 'ثبت نشده')."\nایمیل: ".($customer->email ?: 'ثبت نشده')."\nتعداد سفارش‌ها: ".Order::where('user_id',$customer->id)->count()."\n\n";
        $text .= $orders->isEmpty() ? 'هنوز سفارشی ثبت نکرده است.' : $orders->map(fn($o) => $o->order_number.' | '.number_format($o->total).' تومان | '.$o->status)->implode("\n");
        $bot->sendMessage($chatId, $text, ['inline_keyboard' => [[['text'=>'↩️ فهرست مشتریان','callback_data'=>'customers.list']]]]);
    }

    private function showCoupons(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $coupons = Coupon::latest()->limit(15)->get();
        if ($coupons->isEmpty()) {
            $bot->sendMessage($chatId, 'کد تخفیفی ثبت نشده است.');
            return;
        }
        $lines = [];
        $buttons = [];
        foreach ($coupons as $coupon) {
            $value = $coupon->type === 'percent' ? $coupon->value.'٪' : number_format($coupon->value).' تومان';
            $lines[] = '• '.$coupon->code.' | '.$value.' | استفاده: '.$coupon->used_count.' | '.($coupon->is_active ? 'فعال' : 'غیرفعال');
            $buttons[] = [
                ['text' => ($coupon->is_active ? '⏸ ' : '▶️ ').$coupon->code, 'callback_data' => 'coupon.toggle.'.$coupon->id],
                ['text' => '✏️ ویرایش', 'callback_data' => 'coupon.edit.'.$coupon->id],
                ['text' => '🗑 حذف', 'callback_data' => 'coupon.delete.'.$coupon->id],
            ];
        }
        $bot->sendMessage($chatId, "کدهای تخفیف:\n".implode("\n", $lines), ['inline_keyboard' => $buttons]);
    }

    private function promptCouponInput(BaleBotService $bot, User $user, string|int $chatId, string $mode, ?int $couponId = null): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        abort_unless(in_array($mode, ['create', 'edit'], true), 422);
        if ($mode === 'edit') Coupon::findOrFail((int) $couponId);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'coupon.edit',
            'conversation_data' => json_encode(['mode' => $mode, 'coupon_id' => $couponId], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId,
            ($mode === 'create' ? 'ساخت کد تخفیف جدید' : 'ویرایش کد تخفیف')."\n".
            "اطلاعات را در یک خط و با | جدا کن:\n".
            "کد|نوع(percent یا fixed)|مقدار|حداقل خرید|سقف استفاده|حداکثر تخفیف تومان\n".
            "مثال: YALDA20|percent|20|500000|100|200000\n".
            "برای حداقل خرید یا سقف استفاده اختیاری، عدد ۰ بگذار."
        );
    }

    private function handleCouponInput(BaleBotService $bot, User $user, string|int $chatId, string $value, object $subscriber): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $parts = array_map('trim', explode('|', $value));
        if (!in_array(count($parts), [5, 6], true)) {
            $bot->sendMessage($chatId, 'فرمت صحیح نیست. شش مقدار را با | جدا کن: کد|نوع|مقدار|حداقل خرید|سقف استفاده|حداکثر تخفیف');
            return;
        }
        [$code, $type, $rawValue, $rawMinimum, $rawLimit] = array_slice($parts, 0, 5);
        $rawMaximumDiscount = $parts[5] ?? '0';
        $code = mb_strtoupper($code);
        $normalized = strtr($rawValue.'|'.$rawMinimum.'|'.$rawLimit.'|'.$rawMaximumDiscount, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        [$rawValue, $rawMinimum, $rawLimit, $rawMaximumDiscount] = explode('|', $normalized);
        $amount = filter_var($rawValue, FILTER_VALIDATE_INT);
        $minimum = filter_var($rawMinimum, FILTER_VALIDATE_INT);
        $limit = filter_var($rawLimit, FILTER_VALIDATE_INT);
        $maximumDiscount = filter_var($rawMaximumDiscount, FILTER_VALIDATE_INT);
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code) || !in_array($type, ['percent', 'fixed'], true)
            || $amount === false || $amount < 1 || ($type === 'percent' && $amount > 100)
            || $minimum === false || $minimum < 0 || $minimum > 1000000000
            || $limit === false || $limit < 0 || $limit > 1000000
            || $maximumDiscount === false || $maximumDiscount < 0 || $maximumDiscount > 1000000000) {
            $bot->sendMessage($chatId, 'اطلاعات واردشده معتبر نیست. نوع باید percent یا fixed باشد و مقادیر عددی صحیح باشند.');
            return;
        }

        $mode = $data['mode'] ?? 'create';
        $couponId = (int) ($data['coupon_id'] ?? 0);
        $coupon = $mode === 'edit' ? Coupon::findOrFail($couponId) : new Coupon();
        $duplicate = Coupon::where('code', $code)->when($coupon->exists, fn ($q) => $q->where('id', '<>', $coupon->id))->exists();
        if ($duplicate) {
            $bot->sendMessage($chatId, 'این کد تخفیف قبلاً ثبت شده است. کد دیگری انتخاب کن.');
            return;
        }
        $coupon->fill([
            'code' => $code, 'type' => $type, 'value' => $amount,
            'minimum_order_toman' => $minimum,
            'maximum_discount_toman' => $maximumDiscount > 0 ? $maximumDiscount : null,
            'usage_limit' => $limit > 0 ? $limit : null,
        ]);
        if (!$coupon->exists) $coupon->used_count = 0;
        $coupon->save();

        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale',
            'action' => $mode === 'edit' ? 'coupon.updated' : 'coupon.created',
            'subject_type' => Coupon::class, 'subject_id' => $coupon->id,
            'metadata' => ['code' => $code, 'type' => $type, 'value' => $amount],
        ]);
        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null, 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'کد تخفیف ذخیره شد. ✅');
        $this->showCoupons($bot, $user, $chatId);
    }

    private function deleteCoupon(BaleBotService $bot, User $user, string|int $chatId, int $couponId): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $coupon = Coupon::findOrFail($couponId);
        abort_unless((int) $coupon->used_count === 0 && !$coupon->orders()->exists(), 409, 'کدی که استفاده شده یا به سفارش متصل است قابل حذف نیست؛ آن را غیرفعال کن.');
        $code = $coupon->code;
        $id = $coupon->id;
        $coupon->delete();
        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'coupon.deleted',
            'subject_type' => Coupon::class, 'subject_id' => $id,
            'metadata' => ['code' => $code],
        ]);
        $bot->sendMessage($chatId, 'کد تخفیف '.$code.' حذف شد. ✅');
        $this->showCoupons($bot, $user, $chatId);
    }

    private function toggleCoupon(BaleBotService $bot, User $user, string|int $chatId, int $couponId): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $coupon = Coupon::findOrFail($couponId);
        $coupon->update(['is_active' => !$coupon->is_active]);
        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'coupon.toggled',
            'subject_type' => Coupon::class, 'subject_id' => $coupon->id,
            'metadata' => ['is_active' => (bool) $coupon->is_active],
        ]);
        $bot->sendMessage($chatId, 'وضعیت کد '.$coupon->code.' به '.($coupon->is_active ? 'فعال' : 'غیرفعال').' تغییر کرد. ✅');
        $this->showCoupons($bot, $user, $chatId);
    }

    private function showReviews(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('reviews.manage'), 403);
        $reviews = ProductReview::with(['product', 'user'])->where('status', 'pending')->latest()->limit(8)->get();
        if ($reviews->isEmpty()) {
            $bot->sendMessage($chatId, 'نظر در انتظار بررسی وجود ندارد.');
            return;
        }
        $lines = [];
        $buttons = [];
        foreach ($reviews as $review) {
            $lines[] = "⭐ نظر #{$review->id} | ".($review->product?->name ?: 'محصول حذف‌شده')." | ".($review->user?->name ?: 'کاربر')."\n".mb_substr($review->body, 0, 350);
            $buttons[] = [
                ['text' => '✅ تأیید #'.$review->id, 'callback_data' => 'review.moderate.'.$review->id.'.approved'],
                ['text' => '❌ رد #'.$review->id, 'callback_data' => 'review.moderate.'.$review->id.'.rejected'],
            ];
        }
        $bot->sendMessage($chatId, implode("\n\n—\n\n", $lines), ['inline_keyboard' => $buttons]);
    }

    private function moderateReview(BaleBotService $bot, User $user, string|int $chatId, int $reviewId, string $status): void
    {
        abort_unless($user->hasPermission('reviews.manage'), 403);
        abort_unless(in_array($status, ['approved', 'rejected'], true), 422);
        $review = ProductReview::findOrFail($reviewId);
        $review->update(['status' => $status]);
        AdminAuditLog::create([
            'user_id' => $user->id, 'source' => 'bale', 'action' => 'review.moderated',
            'subject_type' => ProductReview::class, 'subject_id' => $review->id,
            'metadata' => ['status' => $status],
        ]);
        $bot->sendMessage($chatId, 'نظر #'.$review->id.' '.($status === 'approved' ? 'تأیید' : 'رد').' شد. ✅');
        $this->showReviews($bot, $user, $chatId);
    }

    private function promptSalesReportRange(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'reports.range', 'conversation_data' => null, 'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'بازه گزارش را به این شکل ارسال کن:\n2026-12-01|2026-12-11\nحداکثر بازه مجاز ۳۶۶ روز است.');
    }

    private function handleSalesReportRange(BaleBotService $bot, User $user, string|int $chatId, string $value, object $subscriber): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $parts = array_map('trim', explode('|', $value));
        if (count($parts) !== 2) {
            $bot->sendMessage($chatId, 'فرمت تاریخ درست نیست. نمونه: 2026-12-01|2026-12-11');
            return;
        }
        [$from, $to] = $parts;
        $this->reports->range($bot, $user, $chatId, $from, $to);
        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null, 'conversation_data' => null, 'updated_at' => now(),
        ]);
    }

    private function showContactMessages(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $messages = ContactMessage::latest()->limit(10)->get();
        if ($messages->isEmpty()) {
            $bot->sendMessage($chatId, 'پیامی از فرم تماس ثبت نشده است.');
            return;
        }
        $lines = [];
        $buttons = [];
        foreach ($messages as $message) {
            $lines[] = "✉️ #{$message->id} | {$message->name} | ".($message->mobile ?: $message->email ?: 'راه ارتباطی ثبت نشده')." | ".($message->is_read ? 'خوانده‌شده' : 'خوانده‌نشده').' | '.($message->replied_at ? 'پاسخ داده شده' : 'بدون پاسخ')."\nموضوع: {$message->subject}\n".mb_substr($message->message, 0, 250);
            $buttons[] = [['text' => 'مشاهده کامل پیام #'.$message->id, 'callback_data' => 'messages.detail.'.$message->id]];
        }
        if ($buttons) {
            $bot->sendMessage($chatId, implode("\n\n—\n\n", $lines), ['inline_keyboard' => $buttons]);
        } else {
            $bot->sendMessage($chatId, implode("\n\n—\n\n", $lines));
        }
    }

    private function showContactMessageDetails(BaleBotService $bot, User $user, string|int $chatId, int $messageId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $message = ContactMessage::findOrFail($messageId);
        if (!$message->is_read) $message->update(['is_read' => true]);
        $body = "✉️ پیام فرم تماس #{$message->id}\nنام: {$message->name}\nموبایل: ".($message->mobile ?: 'ثبت نشده')."\nایمیل: ".($message->email ?: 'ثبت نشده')."\nموضوع: {$message->subject}\nوضعیت پاسخ: ".($message->replied_at ? 'پاسخ داده شده' : 'بدون پاسخ')."\n\nمتن کامل پیام:\n".$message->message;
        $buttons = [];
        if (filled($message->mobile)) $buttons[] = [['text' => '✍️ پاسخ به پیام', 'callback_data' => 'messages.reply.'.$message->id]];
        $buttons[] = [['text'=>'↩️ بازگشت به پیام‌های تماس','callback_data'=>'messages.list']];
        $bot->sendMessage($chatId, $body, ['inline_keyboard' => $buttons]);
    }

    private function promptContactMessageReply(BaleBotService $bot, User $user, string|int $chatId, int $messageId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $message = ContactMessage::findOrFail($messageId);
        abort_unless(filled($message->mobile), 422, 'برای این پیام شماره موبایل ثبت نشده است.');

        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'contact.reply',
            'conversation_data' => json_encode(['message_id' => $message->id], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        $bot->sendMessage($chatId, 'پاسخ پیام #'.$message->id.' را بنویس و ارسال کن. برای لغو، دکمه لغو عملیات را بزن.');
    }

    private function handleContactMessageReply(BaleBotService $bot, User $user, string|int $chatId, string $reply, object $subscriber): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $reply = trim($reply);
        if ($reply === '' || mb_strlen($reply) > 2000) {
            $bot->sendMessage($chatId, 'متن پاسخ باید بین ۱ تا ۲۰۰۰ نویسه باشد. دوباره ارسال کن.');
            return;
        }

        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $message = ContactMessage::findOrFail((int) ($data['message_id'] ?? 0));
        abort_unless(filled($message->mobile), 422, 'شماره موبایل پیام موجود نیست.');

        $delivery = app(NotificationDispatcher::class)->dispatch(
            null,
            $message->mobile,
            'contact-message-reply-'.$message->id,
            "پاسخ فروشگاه به پیام شما:\n".$reply
        );

        if (!$delivery['sent']) {
            $bot->sendMessage($chatId, 'ارسال پاسخ موفق نبود. وضعیت ارسال را بررسی کن و دوباره تلاش کن.');
            return;
        }

        $message->update([
            'admin_reply' => $reply,
            'replied_by' => $user->id,
            'replied_at' => now(),
            'is_read' => true,
        ]);

        AdminAuditLog::create([
            'user_id' => $user->id,
            'source' => 'bale',
            'action' => 'contact_message.replied',
            'subject_type' => ContactMessage::class,
            'subject_id' => $message->id,
            'metadata' => ['delivery_channel' => $delivery['channel']],
        ]);

        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null,
            'conversation_data' => null,
            'updated_at' => now(),
        ]);

        $bot->sendMessage($chatId, 'پاسخ ثبت شد و از مسیر '.($delivery['channel'] === 'bale' ? 'بله' : 'پیامک/صف ارسال').' ارسال شد. ✅');
        $this->showContactMessageDetails($bot, $user, $chatId, $message->id);
    }

    private function markContactMessageRead(BaleBotService $bot, User $user, string|int $chatId, int $messageId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $message = ContactMessage::findOrFail($messageId);
        $message->update(['is_read' => true]);
        $bot->sendMessage($chatId, 'پیام #'.$message->id.' خوانده‌شده علامت خورد. ✅');
        $this->showContactMessages($bot, $user, $chatId);
    }

    private function showStoreSettings(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $s = StoreSetting::current();
        $labels = [
            'store_name' => 'نام فروشگاه', 'tagline' => 'شعار فروشگاه', 'support_mobile' => 'موبایل پشتیبانی',
            'support_email' => 'ایمیل پشتیبانی', 'address' => 'نشانی فروشگاه',
            'shipping_fee_toman' => 'هزینه ارسال', 'free_shipping_threshold_toman' => 'حد ارسال رایگان', 'ink_color' => 'رنگ اصلی (HEX)', 'accent_color' => 'رنگ تأکیدی (HEX)',
        ];
        $values = [
            'store_name' => $s->store_name, 'support_mobile' => $s->support_mobile ?: 'ثبت نشده',
            'support_email' => $s->support_email ?: 'ثبت نشده', 'address' => $s->address ?: 'ثبت نشده',
            'shipping_fee_toman' => number_format((int) $s->shipping_fee_toman).' تومان',
            'free_shipping_threshold_toman' => number_format((int) $s->free_shipping_threshold_toman).' تومان',
            'tagline' => $s->tagline ?: 'ثبت نشده', 'ink_color' => $s->ink_color, 'accent_color' => $s->accent_color,
        ];
        $buttons = [];
        foreach ($labels as $field => $label) $buttons[] = [['text' => '✏️ '.$label, 'callback_data' => 'store.edit.'.$field]];
        $bot->sendMessage($chatId, "⚙️ تنظیمات واقعی فروشگاه\n".collect($labels)->map(fn ($label, $field) => $label.': '.$values[$field])->implode("\n")."\n\nبرای تغییر هر مورد، دکمه مربوط را بزن.", ['inline_keyboard' => $buttons]);
    }

    private function promptStoreSetting(BaleBotService $bot, User $user, string|int $chatId, string $field): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $labels = ['store_name'=>'نام فروشگاه','tagline'=>'شعار فروشگاه','ink_color'=>'رنگ اصلی HEX','accent_color'=>'رنگ تأکیدی HEX','support_mobile'=>'موبایل پشتیبانی','support_email'=>'ایمیل پشتیبانی','address'=>'نشانی فروشگاه','shipping_fee_toman'=>'هزینه ارسال به تومان','free_shipping_threshold_toman'=>'حد ارسال رایگان به تومان'];
        abort_unless(isset($labels[$field]), 422);
        DB::table('bale_subscribers')->where('bale_user_id',(string)$chatId)->update([
            'conversation_state'=>'store.setting','conversation_data'=>json_encode(['field'=>$field],JSON_UNESCAPED_UNICODE),'updated_at'=>now()
        ]);
        $bot->sendMessage($chatId, 'مقدار جدید «'.$labels[$field].'» را ارسال کن. برای لغو، دکمه لغو عملیات را بزن.');
    }

    private function showLoyaltySettings(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $s = LoyaltyProgramSetting::current();
        $items = [
            'login' => ['ورود', 'login_enabled', 'login_points'],
            'bale' => ['عضویت بله', 'bale_enabled', 'bale_points'],
            'referral_new' => ['دعوت‌شده جدید', 'referral_new_enabled', 'referral_new_points'],
            'referral_owner' => ['دعوت‌کننده', 'referral_owner_enabled', 'referral_owner_points'],
            'purchase' => ['خرید', 'purchase_enabled', 'purchase_amount_per_point'],
        ];
        $lines = []; $buttons = [];
        foreach ($items as $key => [$label, $enabledField, $valueField]) {
            $enabled = (bool) $s->{$enabledField};
            $value = $key === 'purchase' ? 'هر '.number_format((int)$s->{$valueField}).' تومان یک امتیاز' : number_format((int)$s->{$valueField}).' امتیاز';
            $lines[] = $label.': '.($enabled ? $value : 'غیرفعال');
            $buttons[] = [['text' => ($enabled ? '⏸ غیرفعال‌کردن ' : '▶️ فعال‌کردن ').$label, 'callback_data' => 'loyalty.toggle.'.$enabledField]];
            $buttons[] = [['text' => '✏️ تغییر '.($key === 'purchase' ? 'مبلغ هر امتیاز خرید' : 'امتیاز '.$label), 'callback_data' => 'loyalty.edit.'.$valueField]];
        }
        $bot->sendMessage($chatId, "🎁 تنظیمات برنامه وفاداری\n".implode("\n", $lines)."\n\nبرای تغییر وضعیت یا مقدار، دکمه مربوط را انتخاب کن.", ['inline_keyboard' => $buttons]);
    }

    private function toggleLoyaltySetting(BaleBotService $bot, User $user, string|int $chatId, string $field): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        abort_unless(in_array($field, ['login_enabled','bale_enabled','referral_new_enabled','referral_owner_enabled','purchase_enabled'], true), 422);
        $s = LoyaltyProgramSetting::current();
        $s->update([$field => !$s->{$field}]);
        AdminAuditLog::create(['user_id'=>$user->id,'source'=>'bale','action'=>'loyalty.setting.toggled','subject_type'=>LoyaltyProgramSetting::class,'subject_id'=>$s->id,'metadata'=>['field'=>$field,'value'=>(bool)$s->{$field}]]);
        $bot->sendMessage($chatId, 'وضعیت این قانون وفاداری تغییر کرد. ✅');
        $this->showLoyaltySettings($bot, $user, $chatId);
    }

    private function promptLoyaltySetting(BaleBotService $bot, User $user, string|int $chatId, string $field): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        abort_unless(in_array($field, ['login_points','bale_points','referral_new_points','referral_owner_points','purchase_amount_per_point'], true), 422);
        DB::table('bale_subscribers')->where('bale_user_id',(string)$chatId)->update([
            'conversation_state'=>'loyalty.setting','conversation_data'=>json_encode(['field'=>$field],JSON_UNESCAPED_UNICODE),'updated_at'=>now()
        ]);
        $label = $field === 'purchase_amount_per_point' ? 'مبلغ خرید به تومان برای هر امتیاز' : 'تعداد امتیاز';
        $bot->sendMessage($chatId, $label.' جدید را فقط به‌صورت عدد ارسال کن.');
    }

    private function handleAdminSettingInput(BaleBotService $bot, User $user, string|int $chatId, string $value, object $subscriber): void
    {
        abort_unless($user->hasPermission('settings.manage'), 403);
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $field = (string) ($data['field'] ?? '');
        $normalized = strtr(trim($value), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        if ($subscriber->conversation_state === 'loyalty.setting') {
            $allowed = ['login_points','bale_points','referral_new_points','referral_owner_points','purchase_amount_per_point'];
            abort_unless(in_array($field, $allowed, true), 422);
            $digits = preg_replace('/[^0-9]/', '', $normalized);
            $max = $field === 'purchase_amount_per_point' ? 1000000000 : 100000;
            if ($digits === '' || (int)$digits > $max || ($field === 'purchase_amount_per_point' && (int)$digits < 1)) {
                $bot->sendMessage($chatId, 'عدد واردشده معتبر نیست. دوباره مقدار را ارسال کن.');
                return;
            }
            $s = LoyaltyProgramSetting::current(); $s->update([$field => (int)$digits]);
            $model = LoyaltyProgramSetting::class;
        } else {
            $allowed = ['store_name','tagline','ink_color','accent_color','support_mobile','support_email','address','shipping_fee_toman','free_shipping_threshold_toman'];
            abort_unless(in_array($field, $allowed, true), 422);
            $clean = trim($value);
            if (in_array($field, ['shipping_fee_toman','free_shipping_threshold_toman'], true)) {
                $digits = preg_replace('/[^0-9]/', '', $normalized);
                if ($digits === '' || (int)$digits > 100000000) { $bot->sendMessage($chatId, 'مبلغ معتبر نیست؛ دوباره به تومان ارسال کن.'); return; }
                $clean = (int)$digits;
            } elseif ($field === 'support_mobile' && $clean !== '' && !preg_match('/^09[0-9]{9}$/', $clean)) {
                $bot->sendMessage($chatId, 'شماره موبایل باید با 09 و ۱۱ رقم باشد. دوباره ارسال کن.'); return;
            } elseif ($field === 'support_email' && $clean !== '' && !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $bot->sendMessage($chatId, 'ایمیل معتبر نیست. دوباره ارسال کن.'); return;
            } elseif (in_array($field, ['ink_color', 'accent_color'], true) && !preg_match('/^#[0-9A-Fa-f]{6}$/', $clean)) {
                $bot->sendMessage($chatId, 'رنگ باید با فرمت HEX شش‌رقمی مانند #AABBCC باشد. دوباره ارسال کن.'); return;
            } elseif ($field === 'tagline' && mb_strlen($clean) > 250) {
                $bot->sendMessage($chatId, 'شعار فروشگاه نباید بیشتر از ۲۵۰ نویسه باشد. دوباره ارسال کن.'); return;
            } elseif ($field === 'store_name' && ($clean === '' || mb_strlen($clean) > 150)) {
                $bot->sendMessage($chatId, 'نام فروشگاه باید بین ۱ تا ۱۵۰ نویسه باشد. دوباره ارسال کن.'); return;
            } elseif ($field === 'address' && mb_strlen($clean) > 1500) {
                $bot->sendMessage($chatId, 'نشانی بیش از حد طولانی است. دوباره ارسال کن.'); return;
            }
            $s = StoreSetting::current(); $s->update([$field => $clean === '' ? null : $clean]);
            $model = StoreSetting::class;
        }
        DB::table('bale_subscribers')->where('bale_user_id',(string)$chatId)->update(['conversation_state'=>null,'conversation_data'=>null,'updated_at'=>now()]);
        AdminAuditLog::create(['user_id'=>$user->id,'source'=>'bale','action'=>'store_or_loyalty.setting.updated','subject_type'=>$model,'subject_id'=>$s->id,'metadata'=>['field'=>$field,'value'=>$clean ?? (int)$digits]]);
        $bot->sendMessage($chatId, 'تنظیمات ذخیره شد و در سایت هم اعمال شد. ✅');
        if ($model === StoreSetting::class) $this->showStoreSettings($bot, $user, $chatId); else $this->showLoyaltySettings($bot, $user, $chatId);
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

    private function promptStaffCreate(BaleBotService $bot, User $actor, string|int $chatId): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('users.manage'), 403);
        $roles = $actor->is_super_admin
            ? ['admin' => 'مدیر فروشگاه', 'warehouse' => 'انباردار', 'seller' => 'فروشنده']
            : ['warehouse' => 'انباردار', 'seller' => 'فروشنده'];

        $buttons = [];
        foreach ($roles as $name => $label) {
            $buttons[] = [['text' => $label, 'callback_data' => 'staff.create.role.'.$name]];
        }
        $buttons[] = [['text' => '❌ لغو عملیات', 'callback_data' => 'conversation.cancel']];
        $bot->sendMessage($chatId, 'سمت کارمند جدید را انتخاب کن:', ['inline_keyboard' => $buttons]);
    }

    private function startStaffCreate(BaleBotService $bot, User $actor, string|int $chatId, string $role, string $senderId): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('users.manage'), 403);
        $allowedRoles = $actor->is_super_admin ? ['admin', 'warehouse', 'seller'] : ['warehouse', 'seller'];
        if (!in_array($role, $allowedRoles, true)) {
            $bot->sendMessage($chatId, 'اجازه ایجاد حساب با این سمت را نداری. فقط نقش‌های مجاز خودت را انتخاب کن.');
            return;
        }
        $roleModel = Role::where('name', $role)->firstOrFail();

        DB::table('bale_subscribers')->where('bale_user_id', $senderId)->update([
            'conversation_state' => 'staff.create.input',
            'conversation_data' => json_encode(['step' => 'name', 'role_id' => $roleModel->id], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'نام و نام خانوادگی کارمند را ارسال کن:', [
            'inline_keyboard' => [[['text' => '❌ لغو عملیات', 'callback_data' => 'conversation.cancel']]],
        ]);
    }

    private function handleStaffCreateInput(BaleBotService $bot, User $actor, string|int $chatId, string $value, object $subscriber): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('users.manage'), 403);
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $role = Role::findOrFail((int) ($data['role_id'] ?? 0));
        $allowedRoles = $actor->is_super_admin ? ['admin', 'warehouse', 'seller'] : ['warehouse', 'seller'];
        abort_unless(in_array($role->name, $allowedRoles, true), 403);

        if (($data['step'] ?? null) === 'name') {
            $name = trim($value);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
                $bot->sendMessage($chatId, 'نام باید بین ۲ تا ۱۲۰ نویسه باشد. دوباره ارسال کن:');
                return;
            }
            $data['name'] = $name;
            $data['step'] = 'mobile';
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            $bot->sendMessage($chatId, 'شماره موبایل کارمند را وارد کن (مثال: 09123456789):');
            return;
        }

        if (($data['step'] ?? null) !== 'mobile') {
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_state' => null, 'conversation_data' => null, 'updated_at' => now(),
            ]);
            $bot->sendMessage($chatId, 'فرایند ایجاد کارمند نامعتبر بود؛ دوباره از منوی کارکنان شروع کن.');
            return;
        }

        $mobile = preg_replace('/[\s\-()]+/u', '', trim($value));
        $mobile = strtr($mobile, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
        if (!preg_match('/^09[0-9]{9}$/', $mobile)) {
            $bot->sendMessage($chatId, 'شماره موبایل معتبر نیست. شماره را با ۰۹ و ۱۱ رقم وارد کن:');
            return;
        }

        if (User::where('mobile', $mobile)->exists()) {
            $bot->sendMessage($chatId, 'این شماره قبلاً در سایت حساب کاربری دارد. برای جلوگیری از ساخت حساب تکراری، نقش همان حساب را از پنل کارکنان سایت تغییر بده یا شماره دیگری وارد کن.');
            return;
        }

        $rolePermissionIds = DB::table('permission_role')
            ->where('role_id', $role->id)
            ->pluck('permission_id');

        if (!$actor->is_super_admin) {
            $allowedIds = $actor->permissions()->pluck('permissions.id');
            $rolePermissionIds = $rolePermissionIds->intersect($allowedIds)->values();
            $forbiddenIds = Permission::whereIn('name', ['users.manage', 'security.manage'])->pluck('id');
            $rolePermissionIds = $rolePermissionIds->diff($forbiddenIds)->values();
        }

        if ($rolePermissionIds->isEmpty()) {
            $bot->sendMessage($chatId, 'حساب شما هیچ دسترسی عملیاتی قابل واگذاری برای این سمت ندارد. ابتدا دسترسی‌های مجاز خودت را تکمیل کن.');
            return;
        }

        $temporaryPassword = \Illuminate\Support\Str::random(24);
        $newStaff = DB::transaction(function () use ($actor, $data, $mobile, $role, $rolePermissionIds, $temporaryPassword) {
            $staff = User::create([
                'name' => $data['name'],
                'mobile' => $mobile,
                'password' => $temporaryPassword,
                'is_admin' => false,
                'is_super_admin' => false,
                'is_active' => true,
            ]);
            $staff->roles()->sync([$role->id]);
            $staff->permissions()->sync($rolePermissionIds->all());

            AdminAuditLog::create([
                'user_id' => $actor->id,
                'source' => 'bale',
                'action' => 'staff.created',
                'subject_type' => User::class,
                'subject_id' => $staff->id,
                'metadata' => [
                    'role' => $role->name,
                    'mobile' => $mobile,
                    'permission_ids' => $rolePermissionIds->all(),
                ],
            ]);

            return $staff;
        });

        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null, 'conversation_data' => null, 'updated_at' => now(),
        ]);

        $bot->sendMessage($chatId,
            "✅ حساب کارمند ساخته شد.\n\nنام: {$newStaff->name}\nسمت: ".($role->label ?: $role->name)."\nموبایل: {$mobile}\n\nرمز عبور موقت (فقط همین بار نمایش داده می‌شود):\n{$temporaryPassword}\n\nاین رمز را فقط از راه امن به خود کارمند تحویل بده. کارمند با موبایل و رمز وارد سایت شود، رمز را از بخش پروفایل مدیریت تغییر دهد و تأیید دومرحله‌ای را فعال کند.",
            ['inline_keyboard' => [
                [['text' => '👤 مدیریت همین کارمند', 'callback_data' => 'staff.permissions.'.$newStaff->id]],
                [['text' => '↩️ فهرست کارکنان', 'callback_data' => 'staff.open']],
            ]]
        );
        $this->showStaffList($bot, $actor, $chatId);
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

        $buttons = [[['text' => '➕ ایجاد کارمند جدید', 'callback_data' => 'staff.create']]];
        if ($staff->isEmpty()) {
            $bot->sendMessage($chatId, 'هنوز کارمند یا ادمینی برای مدیریت ثبت نشده است.', [
                'inline_keyboard' => array_merge($buttons, [[['text' => '↩️ منوی اصلی', 'callback_data' => 'menu']]]),
            ]);
            return;
        }


        $lines = [];
        foreach ($staff as $member) {
            $role = $member->is_admin || $member->hasRole('admin')
                ? 'ادمین'
                : ($member->roles->first()?->label ?? 'کارمند');
            $lines[] = '• '.$member->name.' | '.$role.' | '.($member->is_active ? 'فعال' : 'غیرفعال');
            $buttons[] = [[
                'text' => '🔐 '.$member->name.' · '.$role,
                'callback_data' => 'staff.permissions.'.$member->id,
            ]];
        }
        $buttons[] = [
            ['text' => '🔄 تازه‌سازی', 'callback_data' => 'staff.open'],
            ['text' => '↩️ منوی اصلی', 'callback_data' => 'menu'],
        ];
        $bot->sendMessage($chatId,
            "👤 مدیریت کارکنان\nیک حساب را برای مشاهده و تغییر دسترسی‌ها انتخاب کن:\n\n".implode("\n", $lines),
            ['inline_keyboard' => $buttons]
        );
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

        $buttons = [[['text' => ($target->is_active ? '⏸ غیرفعال‌کردن حساب' : '▶️ فعال‌کردن حساب'), 'callback_data' => 'staff.active.'.$target->id]]];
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

    private function toggleStaffActive(BaleBotService $bot, User $actor, string|int $chatId, int $targetId): void
    {
        $target = User::with('roles')->findOrFail($targetId);
        $this->assertCanManageStaffMember($actor, $target);
        $target->update(['is_active' => !$target->is_active]);

        AdminAuditLog::create([
            'user_id' => $actor->id,
            'source' => 'bale',
            'action' => 'staff.active.toggled',
            'subject_type' => User::class,
            'subject_id' => $target->id,
            'metadata' => ['is_active' => (bool) $target->is_active],
        ]);

        $bot->sendMessage($chatId, 'حساب '.$target->name.' '.($target->is_active ? 'فعال' : 'غیرفعال').' شد. ✅');
        $this->showStaffPermissions($bot, $actor, $chatId, $target->id);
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

        $mobile = preg_replace('/\\D+/', '', (string) data_get($contact, 'phone_number', ''));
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

        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', $senderId)->first();
        $account = User::where('mobile', $mobile)->first();

        if ($account && !$account->is_active) {
            $bot->sendMessage($chatId, 'حساب متصل به این شماره غیرفعال است. برای راهنمایی با پشتیبانی تماس بگیر.');
            return;
        }

        if ($account && filled($account->bale_user_id) && (string) $account->bale_user_id !== $senderId) {
            $bot->sendMessage($chatId, 'این حساب سایت قبلاً به یک حساب بله دیگر متصل شده است. برای بررسی با پشتیبانی تماس بگیر.');
            return;
        }

        if ($subscriber && $subscriber->user_id) {
            $linkedUser = User::find((int) $subscriber->user_id);
            if (!$linkedUser || !$account || (int) $linkedUser->id !== (int) $account->id) {
                $bot->sendMessage($chatId, 'این ربات قبلاً به حساب دیگری متصل شده است یا شماره با حساب متصل مطابقت ندارد. برای بررسی با پشتیبانی تماس بگیر.');
                return;
            }
        }

        // Sharing a phone number proves control of the Bale account, not ownership
        // of a website account. Existing website accounts must use the one-time
        // authenticated link flow in BaleLinkController before they are linked.
        if ($account && (string) ($account->bale_user_id ?? '') !== $senderId) {
            DB::table('bale_subscribers')->updateOrInsert(
                ['bale_user_id' => $senderId],
                [
                    'user_id' => null,
                    'mobile' => $mobile,
                    'started_at' => $subscriber?->started_at ?? now(),
                    'updated_at' => now(),
                    'created_at' => $subscriber?->created_at ?? now(),
                ]
            );

            DB::table('bale_link_tokens')
                ->where('bale_user_id', $senderId)
                ->whereNull('consumed_at')
                ->update(['expires_at' => now(), 'updated_at' => now()]);

            $plainToken = \Illuminate\Support\Str::random(64);
            DB::table('bale_link_tokens')->insert([
                'bale_user_id' => $senderId,
                'token_hash' => hash('sha256', $plainToken),
                'expires_at' => now()->addMinutes(15),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $link = route('bale.connect.show', ['token' => $plainToken], true);
            $bot->sendMessage($chatId,
                'شماره ثبت شد؛ اما برای حفظ امنیت، حساب سایت هنوز متصل نشده است. وارد حساب خودت شو و لینک یک‌بارمصرف زیر را تأیید کن. این لینک تا ۱۵ دقیقه معتبر است و اشتراک‌گذاری شماره به‌تنهایی حساب را متصل نمی‌کند.',
                ['inline_keyboard' => [[['text' => '🔐 ورود و اتصال امن حساب سایت', 'url' => $link]]]]
            );
            return;
        }

        DB::table('bale_subscribers')->updateOrInsert(
            ['bale_user_id' => $senderId],
            [
                'user_id' => $account?->id ?? $subscriber?->user_id,
                'mobile' => $mobile,
                'started_at' => $subscriber?->started_at ?? now(),
                'updated_at' => now(),
                'created_at' => $subscriber?->created_at ?? now(),
            ]
        );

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
