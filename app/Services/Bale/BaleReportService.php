<?php

namespace App\Services\Bale;

use App\Models\Order;
use App\Models\PosSale;
use App\Models\User;
use App\Services\BaleBotService;

class BaleReportService
{
    public function today(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $orders = Order::where('payment_status', 'paid')->whereDate('paid_at', today());
        $posSales = PosSale::where('status', 'completed')->whereDate('created_at', today());

        $onlineCount = (clone $orders)->count();
        $posCount = (clone $posSales)->count();
        $revenue = (int) (clone $orders)->sum('total') + (int) (clone $posSales)->sum('total');

        $bot->sendMessage($chatId, 'گزارش فروش امروز'."\nسفارش‌های آنلاین: ".$onlineCount."\nفاکتورهای حضوری: ".$posCount."\nمجموع فروش: ".number_format($revenue).' تومان');
    }
}
