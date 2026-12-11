<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;\nuse App\Models\Order;\nuse App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\Log;

class BaleNotificationService
{
    public function __construct(private readonly BaleBotService $bot)
    {
    }

    public function notifyStoreManager(string $message): void
    {
        $managers = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', false)
            ->whereNotNull('bale_user_id')
            ->whereHas('roles', fn ($query) => $query->where('roles.name', 'admin'))
            ->get(['id', 'bale_user_id']);

        foreach ($managers as $manager) {
            try {
                $this->bot->sendMessage((string) $manager->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send manager Bale notification.', [
                    'user_id' => $manager->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }

    public function notifyOrderPaid(Order $order): void
    {
        if (AdminAuditLog::where('action', 'bale.order.paid.notified')
            ->where('subject_type', Order::class)->where('subject_id', $order->id)->exists()) {
            return;
        }

        $order->loadMissing('items');
        $items = $order->items->map(fn ($item) =>
            $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity
        )->implode("\n");
        $managerText = "🛒 سفارش جدید پرداخت و برای آماده‌سازی تأیید شد\nشماره: {$order->order_number}\nمشتری: {$order->customer_name}\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')."\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')."\nاقلام و قیمت‌ها:\n";
        $managerText .= $order->items->map(fn ($item) => $item->product_name.' × '.$item->quantity.' | '.number_format($item->line_total).' تومان')->implode("\n");
        $managerText .= "\nمبلغ کل: ".number_format($order->total)." تومان\nوضعیت: ".$order->status;
        $this->notifyStoreManager($managerText);

        $warehouseText = "📦 سفارش برای آماده‌سازی به انبار ارسال شد\nشماره: {$order->order_number}\nمشتری: {$order->customer_name}\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')."\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')."\nاقلام:\n".$items."\nوضعیت: ".$order->status;
        $warehouses = User::query()->where('is_active', true)->where('is_super_admin', false)
            ->whereNotNull('bale_user_id')->whereHas('roles', fn ($query) => $query->where('roles.name', 'warehouse'))
            ->get(['id', 'bale_user_id']);
        foreach ($warehouses as $warehouse) {
            try { $this->bot->sendMessage((string) $warehouse->bale_user_id, $warehouseText); }
            catch (\\Throwable $exception) {
                Log::warning('Could not send warehouse Bale notification.', ['user_id' => $warehouse->id, 'exception' => get_class($exception)]);
            }
        }

        $this->notifySuperAdmins('سفارش شماره '.$order->order_number.' پرداخت شد.');
        AdminAuditLog::create([
            'source' => 'system',
            'action' => 'bale.order.paid.notified',
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'metadata' => ['order_number' => $order->order_number],
        ]);
    }

    public function notifyReceiptUploaded(Order $order): void
    {
        $this->notifyStoreManager(
            "🧾 رسید کارت‌به‌کارت برای بررسی ارسال شد.\nسفارش: {$order->order_number}\nمشتری: {$order->customer_name}\nمبلغ: ".number_format($order->total)." تومان"
        );
    }

    public function notifySuperAdmins(string $message): void
    {
        $users = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', true)
            ->whereNotNull('bale_user_id')
            ->get(['id', 'bale_user_id']);

        foreach ($users as $user) {
            try {
                $this->bot->sendMessage((string) $user->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send super-admin Bale notification.', [
                    'user_id' => $user->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }
}
