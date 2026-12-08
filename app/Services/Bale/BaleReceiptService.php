<?php

namespace App\Services\Bale;

use App\Models\Order;
use App\Models\User;
use App\Services\BaleBotService;

class BaleReceiptService
{
    public function pending(BaleBotService $bot, User $user, string|int $chatId): void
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

        $bot->sendMessage($chatId, "رسیدهای منتظر بررسی:\n".implode("\n", $lines->all()), ['inline_keyboard' => $buttons]);
    }
}
