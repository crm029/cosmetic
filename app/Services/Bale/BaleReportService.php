<?php

namespace App\Services\Bale;

use App\Models\Order;
use App\Models\PosSale;
use App\Models\User;
use App\Services\BaleBotService;

class BaleReportService
{
    public function range(BaleBotService $bot, User $user, string|int $chatId, string $from, string $to): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        try {
            $start = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $from);
            $end = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $to);
        } catch (\Throwable $exception) {
            $start = $end = null;
        }
        if (!$start || !$end || $start->format('Y-m-d') !== $from || $end->format('Y-m-d') !== $to || $end->lt($start)) {
            $bot->sendMessage($chatId, 'تاریخ‌ها معتبر نیستند. فرمت درست: YYYY-MM-DD|YYYY-MM-DD');
            return;
        }
        if ($start->diffInDays($end) > 366) {
            $bot->sendMessage($chatId, 'بازه گزارش حداکثر می‌تواند ۳۶۶ روز باشد.');
            return;
        }

        $orders = Order::where(function ($query) {
                $query->whereNull('payment_channel')->orWhere('payment_channel', '!=', 'in_person');
            })
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
        $posSales = PosSale::where('status', 'completed')
            ->whereBetween('created_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);

        $onlineCount = (clone $orders)->count();
        $posCount = (clone $posSales)->count();
        $onlineRevenue = (int) (clone $orders)->sum('total');
        $posRevenue = (int) (clone $posSales)->sum('total');
        $revenue = $onlineRevenue + $posRevenue;

        $bot->sendMessage($chatId,
            "📊 گزارش فروش از {$from} تا {$to}\n".
            "سفارش‌های آنلاین: {$onlineCount}\n".
            "فاکتورهای حضوری: {$posCount}\n".
            "فروش آنلاین: ".number_format($onlineRevenue)." تومان\n".
            "فروش حضوری: ".number_format($posRevenue)." تومان\n".
            "مجموع فروش: ".number_format($revenue)." تومان"
        );
    }

    public function today(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('reports.view'), 403);
        $orders = Order::where(function ($query) { $query->whereNull('payment_channel')->orWhere('payment_channel', '!=', 'in_person'); })
            ->where('payment_status', 'paid')->whereDate('paid_at', today());
        $posSales = PosSale::where('status', 'completed')->whereDate('created_at', today());

        $onlineCount = (clone $orders)->count();
        $posCount = (clone $posSales)->count();
        $revenue = (int) (clone $orders)->sum('total') + (int) (clone $posSales)->sum('total');

        $bot->sendMessage($chatId, 'گزارش فروش امروز'."\nسفارش‌های آنلاین: ".$onlineCount."\nفاکتورهای حضوری: ".$posCount."\nمجموع فروش: ".number_format($revenue).' تومان');
    }
}
