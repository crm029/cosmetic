<?php

namespace App\Services\Bale;

use App\Models\User;
use App\Services\BaleBotService;

class BaleMenuService
{
    public function send(BaleBotService $bot, User $user, string|int $chatId): void
    {
        $buttons = [];
        if ($user->hasPermission('orders.view')) $buttons[] = [['text' => '📦 سفارش‌های عملیاتی', 'callback_data' => 'orders.pending']];
        if ($user->hasPermission('receipts.review')) $buttons[] = [['text' => '🧾 رسیدهای منتظر بررسی', 'callback_data' => 'receipts.pending']];
        if ($user->hasPermission('inventory.view')) $buttons[] = [['text' => '🏷 موجودی کم', 'callback_data' => 'inventory.low']];
        if ($user->hasPermission('reports.view')) $buttons[] = [['text' => '📊 گزارش فروش امروز', 'callback_data' => 'reports.today']];
        if ($user->hasPermission('sales.create')) $buttons[] = [['text' => '🛒 ثبت فروش حضوری', 'url' => route('admin.pos', [], true)]];
        if ($user->hasPermission('catalog.view')) $buttons[] = [['text' => '🔎 جست‌وجوی محصول', 'callback_data' => 'products.search']];
        if ($user->hasPermission('bot.manage')) $buttons[] = [['text' => '📣 مدیریت کمپین‌های بله', 'url' => route('admin.bale.campaigns', [], true)]];
        if ($user->hasPermission('support.manage')) $buttons[] = [['text' => '💬 صندوق پشتیبانی', 'url' => route('admin.bale.support', [], true)]];

        $bot->sendMessage(
            $chatId,
            'سلام '.$user->name.' عزیز؛ پنل عملیاتی فروشگاه فعال است. یکی از بخش‌های مجاز را انتخاب کن یا نام / کد محصول را بفرست.',
            ['inline_keyboard' => $buttons]
        );
    }
}
