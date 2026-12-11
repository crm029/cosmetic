<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoyaltyProgramSetting extends Model
{
    protected $table = 'loyalty_program_settings';

    protected $fillable = [
        'login_enabled', 'login_points', 'bale_enabled', 'bale_points',
        'referral_new_enabled', 'referral_new_points',
        'referral_owner_enabled', 'referral_owner_points',
        'purchase_enabled', 'purchase_amount_per_point', 'bale_bot_url',
    ];

    protected function casts(): array
    {
        return [
            'login_enabled' => 'boolean',
            'bale_enabled' => 'boolean',
            'referral_new_enabled' => 'boolean',
            'referral_owner_enabled' => 'boolean',
            'purchase_enabled' => 'boolean',
            'login_points' => 'integer',
            'bale_points' => 'integer',
            'referral_new_points' => 'integer',
            'referral_owner_points' => 'integer',
            'purchase_amount_per_point' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => 1]);
    }
}
