<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\BusinessUnitTransfer;
use App\Models\Order;
use App\Models\OrderItemFulfillment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class OrderUnitAllocationService
{
    /**
     * Reserve unit-scoped stock for an order.
     *
     * Shipping: prefer one unit for the complete order; otherwise split by
     * configured fulfillment priority.
     * Pickup: allocate from the selected destination first, then transfer
     * shortages from other units into that destination.
     *
     * Products without unit stock are intentionally left to the legacy
     * reservation flow during the compatibility rollout.
     */
    public function reserve(Order $order, ?int $pickupBusinessUnitId = null): array
    {
        return DB::transaction(function () use ($order, $pickupBusinessUnitId) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = OrderItemFulfillment::query()
                ->where('order_id', $order->id)
                ->with('transfer')
                ->get();

            if ($existing->isNotEmpty()) {
                return $existing->map(fn ($row) => $this->serialize($row))->all();
            }

            $isPickup = $order->shipping_method === 'pickup';
            if ($isPickup) {
                $pickupBusinessUnitId ??= $order->pickup_business_unit_id;
                if (!$pickupBusinessUnitId) {
                    throw new RuntimeException('برای تحویل حضوری باید شعبه مقصد انتخاب شود.');
                }
            }

            $items = $order->items()->orderBy('id')->get();
            if ($items->isEmpty()) {
                return [];
            }

            $allUnitStockKeys = DB::table('business_unit_stocks')
                ->whereIn('product_id', $items->pluck('product_id')->unique())
                ->get(['product_id', 'product_variant_id'])
                ->mapWithKeys(fn ($row) => [
                    $row->product_id.':'.($row->product_variant_id ?: 0) => true,
                ]);

            $managedItems = $items->filter(function ($item) use ($allUnitStockKeys) {
                $stockKey = $item->product_id.':'.($item->product_variant_id ?: 0);
                return $allUnitStockKeys->has($stockKey);
            })->values()->all();

            if (!$managedItems) {
                return [];
            }

            if (count($managedItems) !== $items->count()) {
                throw new RuntimeException('برای تخصیص واحدی، موجودی تمام اقلام سفارش باید در واحدها ثبت شده باشد.');
            }

            $units = BusinessUnit::query()
                ->where('is_active', true)
                ->orderBy('fulfillment_priority')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($units->isEmpty()) {
                throw new RuntimeException('هیچ واحد فعالی برای تأمین موجودی این کالا وجود ندارد؛ سفارش ثبت نشد.');
            }

            if ($isPickup && !$units->contains('id', $pickupBusinessUnitId)) {
                throw new RuntimeException('شعبه انتخاب‌شده برای تحویل حضوری فعال نیست.');
            }

            $stockRows = BusinessUnitStock::query()
                ->whereIn('business_unit_id', $units->pluck('id'))
                ->whereIn('product_id', $items->pluck('product_id')->unique())
                ->orderBy('business_unit_id')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            $unitStockKeys = $stockRows->map(fn ($row) => $row->product_id.':'.($row->product_variant_id ?: 0))->flip();
            $unitIds = $units->pluck('id')->all();

            $activeReservations = DB::table('stock_reservations')
                ->whereIn('business_unit_id', $unitIds)
                ->whereIn('product_id', $items->pluck('product_id')->unique())
                ->whereNull('released_at')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->get()
                ->groupBy(fn ($row) => $row->business_unit_id.':'.$row->product_id.':'.($row->product_variant_id ?: 0))
                ->map(fn ($rows) => (int) $rows->sum('quantity'));

            $pendingManualTransfers = DB::table('business_unit_transfer_items as items')
                ->join('business_unit_transfers as transfers', 'transfers.id', '=', 'items.business_unit_transfer_id')
                ->whereNull('transfers.order_id')
                ->where('transfers.status', 'pending')
                ->whereIn('transfers.source_business_unit_id', $unitIds)
                ->whereIn('items.product_id', $items->pluck('product_id')->unique())
                ->get([
                    'transfers.source_business_unit_id',
                    'items.product_id',
                    'items.product_variant_id',
                    'items.quantity',
                ]);

            foreach ($pendingManualTransfers as $pendingTransfer) {
                $key = $pendingTransfer->source_business_unit_id.':'.$pendingTransfer->product_id.':'.($pendingTransfer->product_variant_id ?: 0);
                $activeReservations[$key] = (int) ($activeReservations[$key] ?? 0) + (int) $pendingTransfer->quantity;
            }

            $available = [];
            foreach ($stockRows as $stock) {
                $key = $stock->business_unit_id.':'.$stock->product_id.':'.($stock->product_variant_id ?: 0);
                $available[$key] = max(0, (int) $stock->quantity - (int) ($activeReservations[$key] ?? 0));
            }

            $priorityIds = $units->pluck('id')->all();
            $allocations = [];

            if (!$isPickup) {
                $singleUnit = null;
                foreach ($priorityIds as $unitId) {
                    $canSupplyAll = true;
                    foreach ($managedItems as $item) {
                        $key = $unitId.':'.$item->product_id.':'.($item->product_variant_id ?: 0);
                        if (($available[$key] ?? 0) < (int) $item->quantity) {
                            $canSupplyAll = false;
                            break;
                        }
                    }
                    if ($canSupplyAll) {
                        $singleUnit = $unitId;
                        break;
                    }
                }

                foreach ($managedItems as $item) {
                    $remaining = (int) $item->quantity;
                    $candidateUnits = $singleUnit ? [$singleUnit] : $priorityIds;
                    foreach ($candidateUnits as $unitId) {
                        $key = $unitId.':'.$item->product_id.':'.($item->product_variant_id ?: 0);
                        $take = min($remaining, (int) ($available[$key] ?? 0));
                        if ($take > 0) {
                            $allocations[] = [
                                'item' => $item,
                                'source' => $unitId,
                                'destination' => null,
                                'quantity' => $take,
                                'transfer' => false,
                            ];
                            $available[$key] -= $take;
                            $remaining -= $take;
                        }
                        if ($remaining === 0) break;
                    }
                    if ($remaining > 0) {
                        throw new RuntimeException('موجودی آزاد کل واحدها برای '.$item->product_name.' کافی نیست؛ سفارش ثبت نشد.');
                    }
                }
            } else {
                foreach ($managedItems as $item) {
                    $remaining = (int) $item->quantity;
                    $candidateUnits = array_values(array_unique(array_merge([$pickupBusinessUnitId], $priorityIds)));
                    foreach ($candidateUnits as $unitId) {
                        $key = $unitId.':'.$item->product_id.':'.($item->product_variant_id ?: 0);
                        $take = min($remaining, (int) ($available[$key] ?? 0));
                        if ($take > 0) {
                            $allocations[] = [
                                'item' => $item,
                                'source' => $unitId,
                                'destination' => $pickupBusinessUnitId,
                                'quantity' => $take,
                                'transfer' => $unitId !== $pickupBusinessUnitId,
                            ];
                            $available[$key] -= $take;
                            $remaining -= $take;
                        }
                        if ($remaining === 0) break;
                    }
                    if ($remaining > 0) {
                        throw new RuntimeException('موجودی آزاد کل واحدها برای '.$item->product_name.' کافی نیست؛ سفارش ثبت نشد.');
                    }
                }
            }

            $transferGroups = collect($allocations)
                ->filter(fn ($row) => $row['transfer'])
                ->groupBy(fn ($row) => $row['source'].':'.$row['destination']);

            $transfers = [];
            foreach ($transferGroups as $groupKey => $group) {
                [$sourceId, $destinationId] = array_map('intval', explode(':', $groupKey));
                $transfer = BusinessUnitTransfer::create([
                    'transfer_number' => 'TR-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                    'order_id' => $order->id,
                    'source_business_unit_id' => $sourceId,
                    'destination_business_unit_id' => $destinationId,
                    'status' => 'pending',
                    'note' => 'انتقال داخلی بابت سفارش حضوری '.$order->order_number,
                ]);
                $transfers[$groupKey] = $transfer;
            }

            $expiresAt = now()->addMinutes(max(5, (int) config('services.inventory.reservation_minutes', 30)));
            $result = [];

            foreach ($allocations as $allocation) {
                $item = $allocation['item'];
                $groupKey = $allocation['source'].':'.$allocation['destination'];
                $transfer = $allocation['transfer'] ? $transfers[$groupKey] : null;

                $fulfillment = OrderItemFulfillment::create([
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'source_business_unit_id' => $allocation['source'],
                    'destination_business_unit_id' => $allocation['destination'],
                    'business_unit_transfer_id' => $transfer?->id,
                    'quantity' => $allocation['quantity'],
                    'status' => $allocation['transfer'] ? 'transfer_pending' : 'reserved',
                ]);

                DB::table('stock_reservations')->insert([
                    'order_id' => $order->id,
                    'business_unit_id' => $allocation['source'],
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'quantity' => $allocation['quantity'],
                    'expires_at' => $expiresAt,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($transfer) {
                    DB::table('business_unit_transfer_items')->insert([
                        'business_unit_transfer_id' => $transfer->id,
                        'order_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'quantity' => $allocation['quantity'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $result[] = $this->serialize($fulfillment);
            }

            if ($isPickup) {
                $order->update(['pickup_business_unit_id' => $pickupBusinessUnitId]);
            }

            return $result;
        }, 3);
    }

    private function serialize(OrderItemFulfillment $row): array
    {
        return [
            'order_item_id' => $row->order_item_id,
            'source_business_unit_id' => $row->source_business_unit_id,
            'destination_business_unit_id' => $row->destination_business_unit_id,
            'business_unit_transfer_id' => $row->business_unit_transfer_id,
            'quantity' => (int) $row->quantity,
            'status' => $row->status,
        ];
    }
}
