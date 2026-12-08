<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Http\Request;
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
    ) {
    }

    public function dispatch(Request $request, array $update, BaleBotService $bot): void
    {
        $message = $update['message'] ?? null;
        $callback = $update['callback_query'] ?? null;
        $senderId = data_get($message, 'from.id', data_get($callback, 'from.id'));
        $chatId = data_get($message, 'chat.id', data_get($callback, 'message.chat.id'));

        if (!$senderId || !$chatId) return;

        $chatType = data_get($message, 'chat.type', data_get($callback, 'message.chat.type'));
        if ($chatType !== 'private' || (string) $chatId !== (string) $senderId) return;

        $user = User::where('bale_user_id', (string) $senderId)->first();
        if (!$user || !$user->is_active) {
            try {
                $bot->sendMessage($chatId, 'حساب شما هنوز به پنل فروشگاه متصل نشده یا غیرفعال است.\nشناسه عددی بله شما: '.(string) $senderId.'\nاین شناسه را برای سوپرادمین فروشگاه بفرستید تا در بخش مدیریت کارکنان به حساب شما متصل کند.');
            } catch (\Throwable $exception) {
                Log::warning('Bale bot could not reply to an unlinked user.');
            }
            return;
        }

        $text = trim((string) data_get($message, 'text', ''));
        $action = (string) data_get($callback, 'data', '');

        try {
            if ($callback) $bot->answerCallback((string) data_get($callback, 'id'));

            if ($text === '/start' || $action === 'menu') {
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
                app(BaleMenuService::class)->send($bot, $user, $chatId);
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
            try {
                $bot->sendMessage($chatId, 'در اجرای این فرمان مشکلی پیش آمد. لطفاً دوباره تلاش کن.');
            } catch (\Throwable $ignored) {
                // Keep webhook response successful so Bale does not retry indefinitely.
            }
        }
    }
}
