<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\IntegrationSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\PosSale;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BaleWebhookController extends Controller
{
    public function register(BaleBotService $bot)
    {
        $settings = IntegrationSetting::current();
        abort_unless(
            filled($settings->bale_webhook_secret) && filled($settings->bale_bot_token),
            422,
            'ابتدا توکن و کلید محرمانه ربات را ذخیره کنید.'
        );

        $webhookUrl = route('integrations.bale.webhook', ['secret' => $settings->bale_webhook_secret], true);
        abort_unless(str_starts_with($webhookUrl, 'https://'), 422, 'نشانی وب‌هوک باید HTTPS باشد.');

        $bot->setWebhook($webhookUrl);

        return back()->with('success', 'وب‌هوک بله با موفقیت ثبت شد.');
    }

    public function handle(Request $request, string $secret, BaleBotService $bot)
    {
        $settings = IntegrationSetting::current();
        abort_unless(
            $settings->bale_bot_enabled
            && filled($settings->bale_webhook_secret)
            && hash_equals((string) $settings->bale_webhook_secret, $secret),
            404
        );

        $update = $request->validate([
            'update_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'array'],
            'callback_query' => ['nullable', 'array'],
        ]);

        $message = $update['message'] ?? null;
        $callback = $update['callback_query'] ?? null;
        $senderId = data_get($message, 'from.id', data_get($callback, 'from.id'));
        $chatId = data_get($message, 'chat.id', data_get($callback, 'message.chat.id'));

        if (!$senderId || !$chatId) {
            return response()->json(['ok' => true]);
        }

        // Operational information must only be sent to the linked user's private chat.
        // Group chats can expose customer orders, receipts and sales figures to unrelated members.
        $chatType = data_get($message, 'chat.type', data_get($callback, 'message.chat.type'));
        if ($chatType !== 'private' || (string) $chatId !== (string) $senderId) {
            return response()->json(['ok' => true]);
        }

        $user = User::where('bale_user_id', (string) $senderId)->first();
        if (!$user || !$user->is_active) {
            try {
                $bot->sendMessage($chatId, 'حساب شما به پنل فروشگاه متصل نیست یا غیرفعال است. برای دسترسی با مدیر سیستم تماس بگیرید.');
            } catch (\Throwable $exception) {
                Log::warning('Bale bot could not reply to an unlinked user.');
            }
            return response()->json(['ok' => true]);
        }

        $text = trim((string) data_get($message, 'text', ''));
        $action = (string) data_get($callback, 'data', '');

        try {
            if ($callback) {
                $bot->answerCallback((string) data_get($callback, 'id'));
            }

            if ($text === '/start' || $action === 'menu') {
                $this->sendMenu($bot, $user, $chatId);
            } elseif ($action === 'orders.pending') {
                $this->pendingOrders($bot, $user, $chatId);
            } elseif ($action === 'receipts.pending') {
                $this->pendingReceipts($bot, $user, $chatId);
            } elseif ($action === 'inventory.low') {
                $this->lowStock($bot, $user, $chatId);
            } elseif ($action === 'reports.today') {
                $this->dailyReport($bot, $user, $chatId);
            } elseif ($action === 'products.search') {
                abort_unless($user->hasPermission('catalog.view'), 403);
                $bot->sendMessage($chatId, 'نام محصول یا کد SKU را ارسال کن تا جست‌وجو کنم.');
            } elseif ($text !== '' && !str_starts_with($text, '/')) {
                $this->searchProducts($bot, $user, $chatId, $text);
            } else {
                $this->sendMenu($bot, $user, $chatId);
            }

            AdminAuditLog::create([
                'user_id' => $user->id,
                'source' => 'bale',
                'action' => 'bot.command',
                'metadata' => ['action' => $action ?: ($text === '/start' ? 'start' : 'message')],
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Bale bot command failed.', [
                'user_id' => $user->id,
                'exception' => get_class($exception),
            ]);
            return response()->json(['ok' => true]);
        }

        return response()->json(['ok' => true]);
    }

    private function sendMenu(BaleBotService $bot, User $user, string|int $chatId): void
    {
        $buttons = [];
        if ($user->hasPermission('orders.view')) {
            $buttons[] = [['text' => '📦 سفارش‌های عملیاتی', 'callback_data' => 'orders.pending']];
        }
        if ($user->hasPermission('receipts.review')) {
            $buttons[] = [['text' => '🧾 رسیدهای منتظر بررسی', 'callback_data' => 'receipts.pending']];
        }
        if ($user->hasPermission('inventory.view')) {
            $buttons[] = [['text' => '🏷 موجودی کم', 'callback_data' => 'inventory.low']];
        }
        if ($user->hasPermission('reports.view')) {
            $buttons[] = [['text' => '📊 گزارش فروش امروز', 'callback_data' => 'reports.today']];
        }
        if ($user->hasPermission('sales.create')) {
            $buttons[] = [['text' => '🛒 ثبت فروش حضوری', 'url' => route('admin.pos', [], true)]];
        }
        if ($user->hasPermission('catalog.view')) {
            $buttons[] = [['text' => '🔎 جست‌وجوی محصول', 'callback_data' => 'products.search']];
        }

        $bot->sendMessage(
            $chatId,
            'سلام '.$user->name.' عزیز؛ پنل عملیاتی فروشگاه فعال است. یکی از بخش‌های مجاز را انتخاب کن یا نام / کد محصول را بفرست.',
            ['inline_keyboard' => $buttons]
        );
    }

    private function pendingOrders(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('orders.view'), 403);
        $orders = Order::where('payment_status', 'paid')
            ->whereIn('status', ['processing', 'handed_to_shipping', 'paid_stock_issue'])
            ->latest()->limit(10)->get();

        $lines = $orders->map(fn (Order $order) =>
            $order->order_number.' | '.$order->customer_name.' | '.number_format($order->total).' تومان | '.$order->status
        );
        $buttons = $orders->map(fn (Order $order) => [[
            'text' => 'جزئیات '.$order->order_number,
            'url' => route('admin.orders.show', $order, true),
        ]])->all();
        $bot->sendMessage($chatId, $lines->isEmpty() ? 'سفارش آماده‌سازی یا ارسال در صف وجود ندارد.' : "سفارش‌های عملیاتی:\n".implode("\n", $lines->all()), $buttons ? ['inline_keyboard' => $buttons] : []);
    }

    private function pendingReceipts(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('receipts.review'), 403);
        $orders = Order::where('payment_method', 'card_to_card')
            ->where('payment_status', 'unpaid')
            ->where('receipt_status', 'pending')
            ->latest()->limit(10)->get();

        if ($orders->isEmpty()) {
            $bot->sendMessage($chatId, 'رسید پرداختی در صف بررسی وجود ندارد.');
            return;
        }

        $lines = $orders->map(fn (Order $order) =>
            $order->order_number.' | '.$order->customer_name.' | '.number_format($order->total).' تومان'
        );
        $buttons = $orders->map(fn (Order $order) => [[
            'text' => 'بررسی '.$order->order_number,
            'url' => route('admin.orders.show', $order, true),
        ]])->all();

        $bot->sendMessage($chatId, "رسیدهای منتظر بررسی:\n".implode("\n", $lines->all()), [
            'inline_keyboard' => $buttons,
        ]);
    }

    private function lowStock(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('inventory.view'), 403);
        $products = Product::where('is_active', true)
            ->where(fn ($query) => $query->where(fn ($base) => $base->whereDoesntHave('variants', fn ($variant) => $variant->where('is_active', true))->where('stock', '<=', 5))
                ->orWhereHas('variants', fn ($variant) => $variant->where('is_active', true)->where('stock', '<=', 5)))
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->where('stock', '<=', 5)])
            ->orderBy('name')->limit(15)->get();
        $lines = $products->flatMap(function (Product $product) {
            if ($product->variants->isNotEmpty()) {
                return $product->variants->map(fn ($variant) => $product->name.' · '.$variant->name.' | موجودی: '.(int) $variant->stock);
            }
            return [$product->name.' | '.($product->sku ?: 'بدون SKU').' | موجودی: '.(int) $product->stock];
        });
        $buttons = $user->hasPermission('inventory.manage') ? $products->map(fn (Product $product) => [[
            'text' => 'اصلاح موجودی '.$product->name,
            'url' => route('admin.products.stock', $product, true),
        ]])->all() : [];
        $bot->sendMessage($chatId, $lines->isEmpty() ? 'محصولی با موجودی ۵ یا کمتر پیدا نشد.' : "هشدار موجودی کم:\n".implode("\n", $lines->all()), $buttons ? ['inline_keyboard' => $buttons] : []);
    }

    private function dailyReport(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $orders = Order::where('payment_status', 'paid')->whereDate('paid_at', today());
        $posSales = PosSale::where('status', 'completed')->whereDate('created_at', today());
        $onlineCount = (clone $orders)->count();
        $posCount = (clone $posSales)->count();
        $revenue = (int) (clone $orders)->sum('total') + (int) (clone $posSales)->sum('total');
        $bot->sendMessage($chatId, 'گزارش فروش امروز'."\nسفارش‌های آنلاین: ".$onlineCount."\nفاکتورهای حضوری: ".$posCount."\nمجموع فروش: ".number_format($revenue).' تومان');
    }

    private function searchProducts(BaleBotService $bot, User $user, string|int $chatId, string $term): void
    {
        abort_unless($user->hasPermission('catalog.view'), 403);
        $term = mb_substr($term, 0, 100);
        $products = Product::where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%'))
            ->limit(8)->get();

        $lines = $products->map(fn (Product $product) =>
            $product->name.' | '.($product->sku ?: 'بدون SKU').' | '.($product->price === null ? 'استعلام قیمت' : number_format($product->price).' تومان').' | موجودی: '.(int) $product->stock
        );
        $buttons = $products->map(fn (Product $product) => [[
            'text' => ($user->hasPermission('catalog.manage') ? 'ویرایش ' : 'مشاهده ').$product->name,
            'url' => $user->hasPermission('catalog.manage')
                ? route('admin.products.edit', $product, true)
                : route('products.show', $product, true),
        ]])->all();
        $bot->sendMessage($chatId, $lines->isEmpty() ? 'محصولی با این نام یا کد پیدا نشد.' : "نتیجه جست‌وجو:\n".implode("\n", $lines->all()), $buttons ? ['inline_keyboard' => $buttons] : []);
    }
}