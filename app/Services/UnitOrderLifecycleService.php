<?php

namespace App\Services;

use App\Models\BusinessUnitStock;
use App\Models\BusinessUnitTransfer;
use App\Models\Order;
use App\Models\OrderItemFulfillment;
use App\Models\OrderStatusHistory;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UnitOrderLifecycleService
{
    /**
     * Returns null when the order still uses legacy global inventory.
     */
    public function deductPaidOrder(Order $order): ?bool
    {
        $fulfillments = OrderItemFulfillment::query()
            ->where('order_id', $order->id)
            ->with('orderItem')
            ->get();

        if ($fulfillments->isEmpty()) {
            return null;
        }

        $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

        if ($order->stock_deducted_at) {
            return true;
        }

        if ($order->payment_status !== 'paid' || $order->status === 'refund_required') {
            return false;
        }

        $isPickup = $order->shipping_method === 'pickup';
        if ($isPickup) {
            $pendingTransfers = BusinessUnitTransfer::query()
                ->where('order_id', $order->id)
                ->whereNotIn('status', ['received', 'cancelled'])
                ->exists();

            if ($pendingTransfers) {
                $this->changeStatus(
                    $order,
                    'awaiting_transfer',
                    'پرداخت تأیید شد؛ سفارش حضوری تا تکمیل انتقال کالا به شعبه مقصد در انتظار تأمین است.'
                );

                DB::afterCommit(function () use ($order) {
                    $freshOrder = Order::with(['items', 'unitFulfillments.orderItem', 'unitFulfillments.source', 'unitFulfillments.destination'])->find($order->id);
                    if ($freshOrder) {
                        app(\App\Services\Bale\BaleNotificationService::class)->notifyOrderPaid($freshOrder);
                    }
                });

                return false;
            }
        }

        $grouped = $fulfillments->groupBy(function ($row) use ($isPickup) {
            $unitId = $isPickup
                ? $row->destination_business_unit_id
                : $row->source_business_unit_id;

            return $unitId.':'.$row->orderItem->product_id.':'.($row->orderItem->product_variant_id ?: 0);
        });

        foreach ($grouped as $group) {
            $first = $group->first();
            $item = $first->orderItem;
            $unitId = $isPickup
                ? (int) $first->destination_business_unit_id
                : (int) $first->source_business_unit_id;
            $quantity = (int) $group->sum('quantity');
            $stockableKey = BusinessUnitStock::keyFor(
                (int) $item->product_id,
                $item->product_variant_id ? (int) $item->product_variant_id : null
            );

            $stock = BusinessUnitStock::query()
                ->where('business_unit_id', $unitId)
                ->where('stockable_key', $stockableKey)
                ->lockForUpdate()
                ->first();

            $reservedByOthers = (int) DB::table('stock_reservations')
                ->where('business_unit_id', $unitId)
                ->where('product_id', $item->product_id)
                ->when(
                    $item->product_variant_id,
                    fn ($query) => $query->where('product_variant_id', $item->product_variant_id),
                    fn ($query) => $query->whereNull('product_variant_id')
                )
                ->where('order_id', '!=', $order->id)
                ->whereNull('released_at')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->sum('quantity');

            if (!$stock || (int) $stock->quantity - $reservedByOthers < $quantity) {
                $this->changeStatus(
                    $order,
                    'paid_stock_issue',
                    'موجودی آزاد واحد مقصد برای تکمیل سفارش کافی نیست و نیاز به بررسی مدیر دارد.'
                );

                return false;
            }

            $previous = (int) $stock->quantity;
            $next = $previous - $quantity;
            $stock->update(['quantity' => $next]);

            StockMovement::create([
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'order_id' => $order->id,
                'business_unit_id' => $unitId,
                'type' => 'sale',
                'quantity' => -$quantity,
                'previous_stock' => $previous,
                'new_stock' => $next,
                'note' => 'کسر موجودی واحد بابت سفارش '.$order->order_number,
            ]);
        }

        DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->whereNull('released_at')
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'updated_at' => now()]);

        OrderItemFulfillment::query()
            ->where('order_id', $order->id)
            ->update(['status' => 'completed', 'updated_at' => now()]);

        $order->update(['stock_deducted_at' => now()]);
        $this->changeStatus($order, 'processing', 'پرداخت و کسر موجودی واحدهای تأمین‌کننده با موفقیت تأیید شد.');

        return true;
    }

    public function dispatchTransfer(BusinessUnitTransfer $transfer, ?int $actorId = null): BusinessUnitTransfer
    {
        return DB::transaction(function () use ($transfer, $actorId) {
            $locked = BusinessUnitTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new RuntimeException('این حواله قبلاً از وضعیت انتظار خارج شده است.');
            }

            $order = $locked->order;
            if ($order && $order->payment_status !== 'paid') {
                throw new RuntimeException('انتقال سفارش تا تأیید پرداخت مجاز نیست.');
            }

            $items = DB::table('business_unit_transfer_items')
                ->where('business_unit_transfer_id', $locked->id)
                ->orderBy('id')
                ->get();

            foreach ($items as $item) {
                $stockableKey = BusinessUnitStock::keyFor(
                    (int) $item->product_id,
                    $item->product_variant_id ? (int) $item->product_variant_id : null
                );
                $stock = BusinessUnitStock::query()
                    ->where('business_unit_id', $locked->source_business_unit_id)
                    ->where('stockable_key', $stockableKey)
                    ->lockForUpdate()
                    ->first();

                $reservedByOthers = (int) DB::table('stock_reservations')
                    ->where('business_unit_id', $locked->source_business_unit_id)
                    ->where('product_id', $item->product_id)
                    ->when(
                        $item->product_variant_id,
                        fn ($query) => $query->where('product_variant_id', $item->product_variant_id),
                        fn ($query) => $query->whereNull('product_variant_id')
                    )
                    ->when($locked->order_id, fn ($query) => $query->where('order_id', '!=', $locked->order_id))
                    ->whereNull('released_at')
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', now())
                    ->sum('quantity');

                $otherPendingTransfers = (int) DB::table('business_unit_transfer_items as items')
                    ->join('business_unit_transfers as transfers', 'transfers.id', '=', 'items.business_unit_transfer_id')
                    ->whereNull('transfers.order_id')
                    ->where('transfers.source_business_unit_id', $locked->source_business_unit_id)
                    ->where('transfers.status', 'pending')
                    ->where('transfers.id', '!=', $locked->id)
                    ->where('items.product_id', $item->product_id)
                    ->when(
                        $item->product_variant_id,
                        fn ($query) => $query->where('items.product_variant_id', $item->product_variant_id),
                        fn ($query) => $query->whereNull('items.product_variant_id')
                    )
                    ->sum('items.quantity');

                if (!$stock || (int) $stock->quantity - $reservedByOthers - $otherPendingTransfers < (int) $item->quantity) {
                    throw new RuntimeException('موجودی آزاد مبدأ برای ارسال کامل حواله کافی نیست.');
                }

                $previous = (int) $stock->quantity;
                $next = $previous - (int) $item->quantity;
                $stock->update(['quantity' => $next]);

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'order_id' => $locked->order_id,
                    'business_unit_id' => $locked->source_business_unit_id,
                    'business_unit_transfer_id' => $locked->id,
                    'type' => 'transfer_out',
                    'source' => 'system',
                    'quantity' => -(int) $item->quantity,
                    'previous_stock' => $previous,
                    'new_stock' => $next,
                    'admin_user_id' => $actorId,
                    'note' => 'ارسال حواله داخلی '.$locked->transfer_number,
                ]);

                if ($locked->order_id) {
                    DB::table('stock_reservations')
                        ->where('order_id', $locked->order_id)
                        ->where('business_unit_id', $locked->source_business_unit_id)
                        ->where('product_id', $item->product_id)
                        ->when(
                            $item->product_variant_id,
                            fn ($query) => $query->where('product_variant_id', $item->product_variant_id),
                            fn ($query) => $query->whereNull('product_variant_id')
                        )
                        ->whereNull('released_at')
                        ->whereNull('consumed_at')
                        ->update(['consumed_at' => now(), 'updated_at' => now()]);
                }
            }

            $locked->update([
                'status' => 'in_transit',
                'created_by' => $locked->created_by ?: $actorId,
                'dispatched_at' => now(),
            ]);

            OrderItemFulfillment::query()
                ->where('business_unit_transfer_id', $locked->id)
                ->update(['status' => 'in_transit', 'updated_at' => now()]);

            return $locked->fresh();
        }, 3);
    }

    public function receiveTransfer(BusinessUnitTransfer $transfer, ?int $actorId = null): BusinessUnitTransfer
    {
        return DB::transaction(function () use ($transfer, $actorId) {
            $locked = BusinessUnitTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'in_transit') {
                throw new RuntimeException('فقط حواله در حال انتقال قابل دریافت است.');
            }

            $items = DB::table('business_unit_transfer_items')
                ->where('business_unit_transfer_id', $locked->id)
                ->orderBy('id')
                ->get();

            foreach ($items as $item) {
                $stockableKey = BusinessUnitStock::keyFor(
                    (int) $item->product_id,
                    $item->product_variant_id ? (int) $item->product_variant_id : null
                );

                $stock = BusinessUnitStock::query()
                    ->where('business_unit_id', $locked->destination_business_unit_id)
                    ->where('stockable_key', $stockableKey)
                    ->lockForUpdate()
                    ->first();

                if (!$stock) {
                    $stock = BusinessUnitStock::create([
                        'business_unit_id' => $locked->destination_business_unit_id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'stockable_key' => $stockableKey,
                        'quantity' => 0,
                    ]);
                }

                $previous = (int) $stock->quantity;
                $next = $previous + (int) $item->quantity;
                $stock->update(['quantity' => $next]);

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'order_id' => $locked->order_id,
                    'business_unit_id' => $locked->destination_business_unit_id,
                    'business_unit_transfer_id' => $locked->id,
                    'type' => 'transfer_in',
                    'source' => 'system',
                    'quantity' => (int) $item->quantity,
                    'previous_stock' => $previous,
                    'new_stock' => $next,
                    'admin_user_id' => $actorId,
                    'note' => 'دریافت حواله داخلی '.$locked->transfer_number,
                ]);
            }

            $locked->update([
                'status' => 'received',
                'received_by' => $actorId,
                'received_at' => now(),
            ]);

            OrderItemFulfillment::query()
                ->where('business_unit_transfer_id', $locked->id)
                ->update(['status' => 'transferred', 'updated_at' => now()]);

            $fresh = $locked->fresh();
            if ($fresh->order_id) {
                $order = Order::query()->whereKey($fresh->order_id)->lockForUpdate()->first();
                if ($order && $order->payment_status === 'paid' && !$order->stock_deducted_at) {
                    $deducted = $this->deductPaidOrder($order);
                    if ($deducted) {
                        DB::afterCommit(function () use ($order) {
                            $freshOrder = Order::with('items')->find($order->id);
                            if ($freshOrder) {
                                app(\App\Services\Bale\BaleNotificationService::class)->notifyOrderPaid($freshOrder);
                            }
                        });
                    }
                }
            }

            return $fresh;
        }, 3);
    }

    private function changeStatus(Order $order, string $status, string $note): void
    {
        $previous = $order->status;
        if ($previous === $status) {
            return;
        }

        $order->update(['status' => $status]);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $previous,
            'to_status' => $status,
            'actor_type' => 'system',
            'note' => $note,
        ]);
    }
}
