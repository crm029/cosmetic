<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessUnit extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'code', 'unit_type', 'fulfillment_priority', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'fulfillment_priority' => 'integer'];
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(BusinessUnitStock::class);
    }

    public function transfersOut(): HasMany\n    {\n        return $this->hasMany(BusinessUnitTransfer::class, 'source_business_unit_id');\n    }\n\n    public function transfersIn(): HasMany\n    {\n        return $this->hasMany(BusinessUnitTransfer::class, 'destination_business_unit_id');\n    }\n\n    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function permissionsFor(User $user): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'business_unit_user_permission', 'business_unit_id', 'permission_id')
            ->withPivot('user_id')
            ->wherePivot('user_id', $user->id)
            ->withTimestamps();
    }
}
