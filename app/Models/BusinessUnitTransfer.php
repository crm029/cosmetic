<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessUnitTransfer extends Model
{
    protected $fillable = [
        'transfer_number',
        'order_id',
        'source_business_unit_id',
        'destination_business_unit_id',
        'status',
        'created_by',
        'received_by',
        'dispatched_at',
        'received_at',
        'note',
    ];

    protected function casts(): array
    {
        return ['dispatched_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'source_business_unit_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'destination_business_unit_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BusinessUnitTransferItem::class);
    }
}
