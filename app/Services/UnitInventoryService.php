<?php

namespace App\\Services;

use App\\Models\\BusinessUnitStock;
use App\\Models\\Product;
use App\\Models\\ProductVariant;
use Illuminate\\Support\\Facades\\DB;

class UnitInventoryService
{
    public function __construct(
        private readonly StockReservationService $legacyReservations
    ) {
    }

    /**
     * Returns the total free stock across active business units.
     * Products not yet migrated to unit stock retain the legacy stock behavior.
     */
    public function availableAcrossUnits(Product $product, ?ProductVariant $variant = null): int
    {
        $stocks = BusinessUnitStock::query()
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id')
            )
            ->whereHas('businessUnit', fn ($query) => $query->where('is_active', true))
            ->get();

        if ($stocks->isEmpty()) {
            return $this->legacyReservations->availableQuantity($product, $variant);
        }

        $total = 0;

        foreach ($stocks as $stock) {
            $reserved = (int) DB::table('stock_reservations')
                ->where('business_unit_id', $stock->business_unit_id)
                ->where('product_id', $product->id)
                ->when(
                    $variant,
                    fn ($query) => $query->where('product_variant_id', $variant->id),
                    fn ($query) => $query->whereNull('product_variant_id')
                )
                ->whereNull('released_at')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->sum('quantity');

            $total += max(0, (int) $stock->quantity - $reserved);
        }

        return $total;
    }

    public function availableInUnit(
        int $businessUnitId,
        Product $product,
        ?ProductVariant $variant = null
    ): int {
        $stock = BusinessUnitStock::query()
            ->where('business_unit_id', $businessUnitId)
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id')
            )
            ->first();

        if (!$stock) {
            return 0;
        }

        $reserved = (int) DB::table('stock_reservations')
            ->where('business_unit_id', $businessUnitId)
            ->where('product_id', $product->id)
            ->when(
                $variant,
                fn ($query) => $query->where('product_variant_id', $variant->id),
                fn ($query) => $query->whereNull('product_variant_id')
            )
            ->whereNull('released_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->sum('quantity');

        return max(0, (int) $stock->quantity - $reserved);
    }
}
