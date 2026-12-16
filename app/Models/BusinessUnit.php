<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BusinessUnit extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function users(): BelongsToMany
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
