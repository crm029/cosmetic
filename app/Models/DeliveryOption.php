<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;

class DeliveryOption extends Model
{
    protected $fillable = [
        'name',
        'type',
        'description',
        'price_toman',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_toman' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
