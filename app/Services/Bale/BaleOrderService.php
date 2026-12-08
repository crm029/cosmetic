<?php

namespace App\Services\Bale;

use App\Models\Order;
use App\Models\User;
use App\Services\BaleBotService;

class BaleOrderService
{
    public function pending(BaleBotService $bot, User $user, string|int $chatId): void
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
}
