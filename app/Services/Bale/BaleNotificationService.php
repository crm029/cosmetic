<?php

namespace App\\Services\\Bale;

use App\\Models\\AdminAuditLog;
use App\\Models\\Order;
use App\\Models\\User;
use App\\Services\\BaleBotService;
use Illuminate\\Support\\Facades\\Log;

class BaleNotificationService
{
    public function __construct(private readonly BaleBotService $bot)
    {
    }

    /**
     * Send operational notifications to every active admin and super-admin
     * that has linked a Bale chat. A failure for one recipient must not stop
     * delivery to the others.
     */
    public function notifyAdminsAndSuperAdmins(string $message): void
    {
        $admins = User::query()
            ->where('is_active', true)
            ->whereNotNull('bale_user_id')
            ->where('bale_user_id', '<>', '')
            ->where(function ($query) {
                $query->where('is_admin', true)
                    ->orWhere('is_super_admin', true)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('roles.name', 'admin'));
            })
            ->get(['id', 'name', 'bale_user_id']);

        if ($admins->isEmpty()) {
            Log::warning('No active admin or super-admin has a Bale chat linked.');
            return;
        }

        foreach ($admins as $admin) {
            try {
                $this->bot->sendMessage((string) $admin->bale_user_id, $message);
                Log::info('Bale admin notification delivered.', [
                    'user_id' => $admin->id,
                    'chat_id' => (string) $admin->bale_user_id,
                ]);
            } catch (\\Throwable $exception) {
                Log::warning('Could not send admin Bale notification.', [
                    'user_id' => $admin->id,
                    'chat_id' => (string) $admin->bale_user_id,
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    // Backward-compatible method names used by existing notification flows.
    public function notifyStoreManager(string $message): void
    {
        $this->notifyAdminsAndSuperAdmins($message);
    }

    public function notifySuperAdmins(string $message): void
    {
        $this->notifyAdminsAndSuperAdmins($message);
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
        )->implode("\\n");
        $managerText = "🛒 سفارش جدید پرداخت و برای آماده‌سازی تأیید شد\\nشماره: {$order->order_number}\\nمشتری: {$order->customer_name}\\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')."\\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')."\\nاقلام و قیمت‌ها:\\n";
        $managerText .= $order->items->map(fn ($item) => $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity.' | '.number_format($item->line_total).' تومان')->implode("\\n");
        $managerText .= "\\nمبلغ کل: ".number_format($order->total)." تومان\\nوضعیت: ".$order->status;
        $this->notifyAdminsAndSuperAdmins($managerText);

        $warehouseText = "📦 سفارش برای آماده‌سازی به انبار ارسال شد\\nشماره: {$order->order_number}\\nمشتری: {$order->customer_name}\\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')."\\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')."\\nاقلام:\\n".$items."\\nوضعیت: ".$order->status;
        $warehouses = User::query()->where('is_active', true)->where('is_super_admin', false)
            ->whereNotNull('bale_user_id')->where('bale_user_id', '<>', '')
            ->whereHas('roles', fn ($query) => $query->where('roles.name', 'warehouse'))
            ->get(['id', 'bale_user_id']);
        foreach ($warehouses as $warehouse) {
            try {
                $this->bot->sendMessage((string) $warehouse->bale_user_id, $warehouseText);
            } catch (\\Throwable $exception) {
                Log::warning('Could not send warehouse Bale notification.', [
                    'user_id' => $warehouse->id,
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                ]);
            }
        }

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
        $this->notifyAdminsAndSuperAdmins(
            "🧾 رسید کارت‌به‌کارت برای بررسی ارسال شد.\\nسفارش: {$order->order_number}\\nمشتری: {$order->customer_name}\\nمبلغ: ".number_format($order->total)." تومان"
        );
    }
}
