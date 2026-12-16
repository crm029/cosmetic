<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\BusinessUnit;
use App\Models\BusinessUnitTransfer;
use App\Models\OrderItemFulfillment;
use App\Models\Order;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BaleNotificationService
{
    public function __construct(private readonly BaleBotService $bot)
    {
    }

    /**
     * Send notifications to all active admins and super-admins with a linked Bale chat.
     * Each recipient is handled independently so one failure never blocks the others.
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
            ->get(['id', 'bale_user_id']);

        $this->sendToUsers($admins, $message, 'admin');
    }

    public function notifyStoreManager(string $message): void
    {
        $managers = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', false)
            ->whereNotNull('bale_user_id')
            ->where('bale_user_id', '<>', '')
            ->where(function ($query) {
                $query->where('is_admin', true)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('roles.name', 'admin'));
            })
            ->get(['id', 'bale_user_id']);

        $this->sendToUsers($managers, $message, 'store-manager');
    }

    public function notifySuperAdmins(string $message): void
    {
        $superAdmins = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', true)
            ->whereNotNull('bale_user_id')
            ->where('bale_user_id', '<>', '')
            ->get(['id', 'bale_user_id']);

        $this->sendToUsers($superAdmins, $message, 'super-admin');
    }

    private function sendToUsers($users, string $message, string $recipientType): void
    {
        if ($users->isEmpty()) {
            Log::warning('No active '.$recipientType.' users have a Bale chat linked.');
            return;
        }

        foreach ($users as $recipient) {
            try {
                $this->bot->sendMessage((string) $recipient->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send '.$recipientType.' Bale notification.', [
                    'user_id' => $recipient->id,
                    'chat_id' => (string) $recipient->bale_user_id,
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }

    // Keep existing method names compatible with other notification flows.
    public function notifyOrderPaid(Order $order): void
    {
        if (AdminAuditLog::where('action', 'bale.order.paid.notified')
            ->where('subject_type', Order::class)->where('subject_id', $order->id)->exists()) {
            return;
        }

        $order->loadMissing([
            'items',
            'unitFulfillments.orderItem',
            'unitFulfillments.source',
            'unitFulfillments.destination',
        ]);

        $allocations = $order->unitFulfillments;
        $totalOrdered = (int) $order->items->sum('quantity');
        $totalAllocated = (int) $allocations->sum('quantity');
        $sourceCount = $allocations->pluck('source_business_unit_id')->unique()->count();

        if ($allocations->isEmpty()) {
            $supplyStatus = 'تأمین از موجودی قدیمی';
        } elseif ($totalAllocated < $totalOrdered) {
            $supplyStatus = 'سفارش دارای کسری تأمین';
        } elseif ($sourceCount > 1) {
            $supplyStatus = 'تأمین کامل سفارش از چند واحد';
        } else {
            $supplyStatus = 'تأمین کامل سفارش';
        }

        $managerLines = [];
        if ($allocations->isNotEmpty()) {
            foreach ($allocations as $allocation) {
                $item = $allocation->orderItem;
                $sourceName = $allocation->source?->name ?: 'واحد نامشخص';
                $destinationName = $allocation->destination?->name;
                $line = ($item?->product_name ?: 'کالا').' × '.$allocation->quantity.' | مبدأ: '.$sourceName;
                if ($destinationName) $line .= ' | مقصد: '.$destinationName;
                $managerLines[] = $line;
            }
        } else {
            $managerLines = $order->items->map(fn ($item) =>
                $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity.' | '.number_format($item->line_total).' تومان'
            )->all();
        }

        $managerText = "🛒 سفارش جدید پرداخت و برای آماده‌سازی تأیید شد\nشماره: {$order->order_number}\nمشتری: {$order->customer_name}\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')."\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')."\nوضعیت تأمین: {$supplyStatus}\nاقلام و محل تأمین:\n";
        $managerText .= implode("\n", $managerLines);
        $managerText .= "\nمبلغ کل: ".number_format($order->total)." تومان\nوضعیت سفارش: ".$order->status;
        $this->notifyAdminsAndSuperAdmins($managerText);

        if ($allocations->isEmpty()) {
            $warehouseText = "📦 سفارش برای آماده‌سازی به انبار ارسال شد\nشماره: {$order->order_number}\nمشتری: {$order->customer_name}\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')."\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')."\nاقلام:\n".$order->items->map(fn ($item) =>
                $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity
            )->implode("\n")."\nوضعیت تأمین: {$supplyStatus}";
            $warehouses = User::query()
                ->where('is_active', true)
                ->where('is_super_admin', false)
                ->whereNotNull('bale_user_id')
                ->where('bale_user_id', '<>', '')
                ->whereHas('roles', fn ($query) => $query->where('roles.name', 'warehouse'))
                ->get(['id', 'bale_user_id']);

            foreach ($warehouses as $warehouse) {
                try {
                    $this->bot->sendMessage((string) $warehouse->bale_user_id, $warehouseText);
                } catch (\Throwable $exception) {
                    Log::warning('Could not send warehouse Bale notification.', [
                        'user_id' => $warehouse->id,
                        'exception' => get_class($exception),
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
        } else {
            foreach ($allocations->groupBy('source_business_unit_id') as $unitId => $unitAllocations) {
                $unit = $unitAllocations->first()->source;
                if (!$unit) continue;

                $destination = $unitAllocations->first()->destination;
                $isTransfer = $order->shipping_method === 'pickup'
                    && $destination
                    && (int) $destination->id !== (int) $unit->id;

                $lines = $unitAllocations->map(function ($allocation) {
                    $item = $allocation->orderItem;
                    return ($item?->product_name ?: 'کالا')
                        .($item?->variant_name ? ' · '.$item->variant_name : '')
                        .' × '.$allocation->quantity;
                })->implode("\n");

                $heading = $isTransfer
                    ? '🔁 درخواست انتقال کالا برای سفارش حضوری'
                    : ($order->shipping_method === 'pickup' ? '📦 اقلام شعبه برای سفارش حضوری' : '📦 اقلام این واحد برای ارسال');

                $message = "{$heading}\nشماره سفارش: {$order->order_number}\nواحد مبدأ: {$unit->name}";
                if ($isTransfer) $message .= "\nشعبه مقصد: ".$destination->name;
                $message .= "\nاقلام مربوط به واحد شما:\n{$lines}\nوضعیت تأمین: {$supplyStatus}";

                foreach ($this->warehouseUsersForUnit((int) $unitId) as $warehouse) {
                    try {
                        $this->bot->sendMessage((string) $warehouse->bale_user_id, $message);
                    } catch (\Throwable $exception) {
                        Log::warning('Could not send unit warehouse Bale notification.', [
                            'user_id' => $warehouse->id,
                            'business_unit_id' => (int) $unitId,
                            'exception' => get_class($exception),
                        ]);
                    }
                }
            }

            if ($order->shipping_method === 'pickup') {
                foreach ($allocations
                    ->filter(fn ($allocation) => $allocation->destination_business_unit_id
                        && (int) $allocation->source_business_unit_id !== (int) $allocation->destination_business_unit_id)
                    ->groupBy('destination_business_unit_id') as $destinationId => $incomingAllocations) {
                    $destination = $incomingAllocations->first()->destination;
                    if (!$destination) continue;

                    $lines = $incomingAllocations->map(function ($allocation) {
                        $item = $allocation->orderItem;
                        return ($item?->product_name ?: 'کالا').' × '.$allocation->quantity.' (از '.$allocation->source?->name.')';
                    })->implode("\n");

                    $message = "🚚 اقلام سفارش حضوری در راه شعبه شما هستند\nشماره سفارش: {$order->order_number}\nشعبه مقصد: {$destination->name}\nاقلام در راه:\n{$lines}";
                    foreach ($this->warehouseUsersForUnit((int) $destinationId) as $warehouse) {
                        try {
                            $this->bot->sendMessage((string) $warehouse->bale_user_id, $message);
                        } catch (\Throwable $exception) {
                            Log::warning('Could not send pickup destination Bale notification.', [
                                'user_id' => $warehouse->id,
                                'business_unit_id' => (int) $destinationId,
                                'exception' => get_class($exception),
                            ]);
                        }
                    }
                }
            }
        }

        AdminAuditLog::create([
            'source' => 'system',
            'action' => 'bale.order.paid.notified',
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'metadata' => [
                'order_number' => $order->order_number,
                'supply_status' => $supplyStatus,
                'source_unit_count' => $sourceCount,
            ],
        ]);
    }

    public function notifyTransferDispatched(BusinessUnitTransfer $transfer): void
    {
        $transfer->loadMissing(['source', 'destination', 'items.product', 'items.variant']);
        $lines = $transfer->items->map(fn ($item) =>
            ($item->product?->name ?: 'کالا').($item->variant ? ' · '.$item->variant->name : '').' × '.$item->quantity
        )->implode("\n");
        $message = "🚚 حواله انتقال داخلی ارسال شد\nشماره حواله: {$transfer->transfer_number}\nمبدأ: {$transfer->source?->name}\nمقصد: {$transfer->destination?->name}\nاقلام:\n{$lines}\nلطفاً پس از رسیدن کالا، دریافت حواله را در پنل ثبت کنید.";

        foreach ($this->warehouseUsersForUnit((int) $transfer->destination_business_unit_id) as $warehouse) {
            try {
                $this->bot->sendMessage((string) $warehouse->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send transfer arrival Bale notification.', [
                    'user_id' => $warehouse->id,
                    'transfer_id' => $transfer->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }

    public function notifyTransferReceived(BusinessUnitTransfer $transfer): void
    {
        $transfer->loadMissing(['source', 'destination', 'items.product', 'items.variant']);
        $lines = $transfer->items->map(fn ($item) =>
            ($item->product?->name ?: 'کالا').($item->variant ? ' · '.$item->variant->name : '').' × '.$item->quantity
        )->implode("\n");
        $message = "✅ حواله انتقال داخلی دریافت شد\nشماره حواله: {$transfer->transfer_number}\nمبدأ: {$transfer->source?->name}\nمقصد: {$transfer->destination?->name}\nاقلام دریافت‌شده:\n{$lines}";

        foreach ($this->warehouseUsersForUnit((int) $transfer->source_business_unit_id) as $warehouse) {
            try {
                $this->bot->sendMessage((string) $warehouse->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send transfer receipt Bale notification.', [
                    'user_id' => $warehouse->id,
                    'transfer_id' => $transfer->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }

    private function warehouseUsersForUnit(int $unitId)
    {
        $unit = BusinessUnit::find($unitId);
        if (!$unit) return collect();

        $authorizedUserIds = DB::table('business_unit_user_permission')
            ->join('permissions', 'permissions.id', '=', 'business_unit_user_permission.permission_id')
            ->where('business_unit_user_permission.business_unit_id', $unitId)
            ->where('permissions.name', 'inventory.manage')
            ->pluck('business_unit_user_permission.user_id');

        return User::query()
            ->whereIn('id', $authorizedUserIds)
            ->where('is_active', true)
            ->where('is_super_admin', false)
            ->whereNotNull('bale_user_id')
            ->where('bale_user_id', '<>', '')
            ->whereHas('roles', fn ($query) => $query->where('roles.name', 'warehouse'))
            ->get(['id', 'bale_user_id'])
            ->values();
    }

    public function notifyReceiptUploaded(Order $order): void
    {
        $this->notifyAdminsAndSuperAdmins(
            "🧾 رسید کارت‌به‌کارت برای بررسی ارسال شد.\nسفارش: {$order->order_number}\nمشتری: {$order->customer_name}\nمبلغ: ".number_format($order->total)." تومان"
        );
    }
}
