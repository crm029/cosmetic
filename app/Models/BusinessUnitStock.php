<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class BusinessUnitStock extends Model
{
    protected $fillable = [
        'business_unit_id',
        'product_id',
        'product_variant_id',
        'stockable_key',
        'quantity',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public static function keyFor(int $productId, ?int $variantId = null): string
    {
        return $variantId === null ? 'product:'.$productId : 'variant:'.$variantId;
    }
}
