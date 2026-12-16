<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OrderItemFulfillment extends Model
{
    protected $fillable = [
        'order_id',
        'order_item_id',
        'source_business_unit_id',
        'destination_business_unit_id',
        'business_unit_transfer_id',
        'quantity',
        'status',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'source_business_unit_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'destination_business_unit_id');
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(BusinessUnitTransfer::class, 'business_unit_transfer_id');
    }
}
