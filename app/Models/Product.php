<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Product extends Model {
 protected $fillable=['category_id','name','brand','slug','sku','short_description','description','image_alt','price','compare_price','stock','image','gallery','model_3d','is_active','is_featured','seo_title','seo_description','canonical_url'];
 protected function casts(): array { return ['price'=>'integer','compare_price'=>'integer','stock'=>'integer','gallery'=>'array','is_active'=>'boolean','is_featured'=>'boolean']; }
 public function category(): BelongsTo { return $this->belongsTo(Category::class); }
 public function variants(): HasMany { return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id'); }
 public function reviews(): HasMany { return $this->hasMany(ProductReview::class); }
 public function approvedReviews(): HasMany { return $this->reviews()->where('status','approved'); }
}