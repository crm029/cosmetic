<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class User extends Authenticatable {
 protected $attributes=['is_active'=>true];
 use HasFactory,Notifiable;
 protected $fillable=['name','email','mobile','password','is_admin','is_super_admin','bale_user_id','is_active'];
 protected $hidden=['password','remember_token','totp_secret'];
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','is_admin'=>'boolean','is_super_admin'=>'boolean','is_active'=>'boolean','loyalty_points'=>'integer','totp_secret'=>'encrypted','totp_enabled_at'=>'datetime','totp_last_used_step'=>'integer']; }
 public function loyaltyTransactions(): HasMany { return $this->hasMany(LoyaltyPointTransaction::class)->latest(); }
 public function roles(): BelongsToMany { return $this->belongsToMany(Role::class); }
 public function isStaffAccount(): bool {\n  return $this->is_admin || $this->is_super_admin || $this->roles()->exists();\n }\n public function hasPermission(string $permission): bool {
  if($this->is_super_admin)return true;
  return $this->roles()->whereHas('permissions',fn($q)=>$q->where('permissions.name',$permission))->exists();
 }
 public function hasRole(string $role): bool {
  return $this->roles()->where('name',$role)->exists();
 }
}