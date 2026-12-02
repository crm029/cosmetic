<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class ProductVariant extends Model {
 protected $fillable=['product_id','name','attributes','sku','price','compare_price','stock','is_active','sort_order'];
 protected function casts(): array { return ['attributes'=>'array','price'=>'integer','compare_price'=>'integer','stock'=>'integer','is_active'=>'boolean','sort_order'=>'integer']; }
 public function product(): BelongsTo { return $this->belongsTo(Product::class); }
 public function stockReservations(): HasMany { return $this->hasMany(StockReservation::class); }
}