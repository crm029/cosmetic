<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BaleUpdateDispatcher
{
    public function __construct(
        private readonly BaleMenuService $menu,
        private readonly BaleOrderService $orders,
        private readonly BaleReceiptService $receipts,
        private readonly BaleInventoryService $inventory,
        private readonly BaleReportService $reports,
        private readonly BaleProductService $products,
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
        $contact = data_get($message, 'contact');
        if ($contact) {
            $this->handleSharedContact((array) $contact, (string) $senderId, (string) $chatId, $bot);
            return;
        }

        $user = User::where('bale_user_id', (string) $senderId)->first();

        if (!$user) {
            $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $senderId)->first();

            if (!$subscriber || !filled($subscriber->mobile)) {
                $this->sendPhoneRequest((string) $senderId, $bot);
            } elseif ($action === 'customer.products') {
                $this->sendCustomerProducts($bot, $chatId);
            } elseif ($action === 'customer.orders') {
                $bot->sendMessage($chatId, 'برای مشاهده سفارش‌ها، ابتدا در سایت ثبت‌نام یا وارد حساب کاربری‌ات شو.');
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

            if ($user->isStaffAccount() && ($callback || $text !== '') && $this->menu->refreshIfChanged($bot, $user, $chatId)) {
                return;
            }

            if (!$user->isStaffAccount()) {
                $this->menu->rememberCurrentAccess($user, $chatId);
                $this->customerUpdate($bot, $user, $chatId, $text, $action);
            } elseif ($text === '/start' || $action === 'menu') {
                $this->menu->send($bot, $user, $chatId);
            } elseif ($action === 'orders.pending') {
                $this->orders->pending($bot, $user, $chatId);
            } elseif ($action === 'receipts.pending') {
                $this->receipts->pending($bot, $user, $chatId);
            } elseif ($action === 'inventory.low') {
                $this->inventory->lowStock($bot, $user, $chatId);
            } elseif ($action === 'reports.today') {
                $this->reports->today($bot, $user, $chatId);
            } elseif ($action === 'products.search') {
                $this->products->prompt($bot, $user, $chatId);
            } elseif ($text !== '' && !str_starts_with($text, '/')) {
                $this->products->search($bot, $user, $chatId, $text);
            } else {
                $this->menu->send($bot, $user, $chatId);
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
                    [['text' => '🔑 ورود به حساب', 'url' => route('customer.login', [], true)]],
                    [['text' => '📝 ثبت‌نام در سایت', 'url' => route('customer.register', [], true)]],
                ],
            ]
        );
    }

    private function sendLinkInstructions(string $baleUserId, BaleBotService $bot): void
    {
        $existing = DB::table('bale_link_tokens')
            ->where('bale_user_id', $baleUserId)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($existing && filled($existing->token_encrypted)) {
            $token = Crypt::decryptString($existing->token_encrypted);
        } else {
            $token = Str::random(64);
            DB::table('bale_link_tokens')->insert([
                'bale_user_id' => $baleUserId,
                'token_hash' => hash('sha256', $token),
                'token_encrypted' => Crypt::encryptString($token),
                'expires_at' => now()->addMinutes(20),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('bale_subscribers')->updateOrInsert(
            ['bale_user_id' => $baleUserId],
            ['started_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );

        $url = route('bale.connect.show', ['token' => $token], true);
        $bot->sendMessage(
            $baleUserId,
            "سلام! 🌸\nبرای اینکه بتوانیم از ساعت ۱۰ شب تا ۸ صبح کد ورود و ثبت‌نام را در همین ربات برایت بفرستیم، لطفاً دکمه «اشتراک‌گذاری شماره موبایل» را بزن و شماره متعلق به خودت را ارسال کن.\n\nاگر قبلاً در سایت حساب داری و می‌خواهی منوی حساب هم فعال شود، لینک اتصال حساب را نیز می‌توانی باز کنی:\n".$url,
            [
                'keyboard' => [[['text' => '📱 اشتراک‌گذاری شماره موبایل', 'request_contact' => true]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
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
                $this->customerUpdate($bot, $account, $chatId, '/start', '');
            }
        } else {
            $this->sendGuestMainMenu($chatId, $bot);
        }
    }

    private function customerUpdate(BaleBotService $bot, User $user, string|int $chatId, string $text, string $action): void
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
            $bot->sendMessage($chatId, 'پیام خود را در یک پیام برای پشتیبانی بنویس. همکاران ما از طریق همین ربات پاسخ می‌دهند.');
            return;
        }

        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        if ($text !== '' && $subscriber && $subscriber->support_mode) {
            DB::table('bale_support_tickets')->insert([
                'user_id' => $user->id,
                'bale_user_id' => (string) $chatId,
                'customer_name' => $user->name,
                'mobile' => $user->mobile,
                'message' => mb_substr($text, 0, 5000),
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)
                ->update(['support_mode' => false, 'updated_at' => now()]);
            $bot->sendMessage($chatId, 'پیام شما برای پشتیبانی ثبت شد. پس از پاسخ همکاران، پیام را همین‌جا دریافت می‌کنی.');
            return;
        }

        if ($action === 'customer.products') {
            $this->sendCustomerProducts($bot, $chatId);
            return;
        }

        if ($action === 'customer.orders') {
            $orders = Order::where('user_id', $user->id)->latest()->limit(8)->get();
            $lines = $orders->map(fn ($order) => $order->order_number.' | '.number_format($order->total).' تومان | '.$order->status);
            $bot->sendMessage($chatId, $lines->isEmpty()
                ? 'هنوز سفارشی در حساب شما ثبت نشده است.'
                : "سفارش‌های شما:\n".implode("\n", $lines->all()));
            return;
        }

        if ($text !== '' && !str_starts_with($text, '/')) {
            $this->sendCustomerProducts($bot, $chatId, $text);
            return;
        }

        $this->customerUpdate($bot, $user, $chatId, '/start', '');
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
        $bot->sendMessage($chatId, "محصولات فروشگاه:\n".implode("\n", $lines->all())."\n\nبرای جست‌وجو، نام یا برند محصول را ارسال کن.\n".route('shop', [], true));
    }
}
