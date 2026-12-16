<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
class User extends Authenticatable {
 protected $attributes=['is_active'=>true];
 use HasFactory,Notifiable;
 protected $fillable=['name','email','mobile','password','is_admin','is_super_admin','bale_user_id','sms_marketing_opt_in','is_active','referral_code','referred_by_user_id'];
 protected $hidden=['password','remember_token','totp_secret'];
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','is_admin'=>'boolean','is_super_admin'=>'boolean','sms_marketing_opt_in'=>'boolean','is_active'=>'boolean','loyalty_points'=>'integer','totp_secret'=>'encrypted','totp_enabled_at'=>'datetime','totp_last_used_step'=>'integer']; }
 public function addresses(): HasMany { return $this->hasMany(CustomerAddress::class)->orderByDesc('is_default')->latest(); }
 public function referredBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(User::class, 'referred_by_user_id'); }
 public function referrals(): HasMany { return $this->hasMany(User::class, 'referred_by_user_id'); }
 public function loyaltyTransactions(): HasMany { return $this->hasMany(LoyaltyPointTransaction::class)->latest(); }
 public function roles(): BelongsToMany { return $this->belongsToMany(Role::class); }
 public function permissions(): BelongsToMany { return $this->belongsToMany(Permission::class); }
 public function businessUnits(): BelongsToMany { return $this->belongsToMany(BusinessUnit::class)->withTimestamps(); }
 public function businessUnitPermissions(BusinessUnit $unit): BelongsToMany {
  return $this->belongsToMany(Permission::class, 'business_unit_user_permission', 'user_id', 'permission_id')
   ->withPivot('business_unit_id')->wherePivot('business_unit_id', $unit->id)->withTimestamps();
 }
 public function businessUnitPermissionIds(BusinessUnit $unit) {
  return DB::table('business_unit_user_permission')
   ->where('business_unit_id',$unit->id)
   ->where('user_id',$this->id)
   ->pluck('permission_id');
 }
 public function hasPermissionInUnit(string $permission, BusinessUnit $unit): bool {
  if($this->is_super_admin)return true;
  if(!$this->is_active || !$unit->is_active || !$this->businessUnits()->whereKey($unit->id)->exists())return false;
  return DB::table('business_unit_user_permission')
   ->join('permissions','permissions.id','=','business_unit_user_permission.permission_id')
   ->where('business_unit_user_permission.business_unit_id',$unit->id)
   ->where('business_unit_user_permission.user_id',$this->id)
   ->where('permissions.name',$permission)
   ->exists();
 }
 public function isStaffAccount(): bool {
  return $this->is_admin || $this->is_super_admin || $this->roles()->exists();
 }
 public function hasPermission(string $permission): bool {
  if($this->is_super_admin)return true;
  if(!$this->is_active)return false;

  if($this->businessUnits()->exists()){
   $unitId=session('active_business_unit_id');
   if(!$unitId)return false;
   $unit=BusinessUnit::query()->whereKey($unitId)->where('is_active',true)->first();
   return $unit ? $this->hasPermissionInUnit($permission,$unit) : false;
  }

  return $this->permissions()->where('permissions.name',$permission)->exists();
 }
 public function verifiedMobile(): ?string {
  if(!filled($this->mobile))return null;
  $verified=\App\Models\PhoneVerification::query()->where('mobile',$this->mobile)->where('purpose','login')->whereNotNull('consumed_at')->exists();
  return $verified?$this->mobile:null;
 }
 public function hasRole(string $role): bool {
  return $this->roles()->where('name',$role)->exists();
 }
}