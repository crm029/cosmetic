<?php
namespace App\Http\Controllers;
use App\Models\Category;
use App\Models\Product;
use App\Services\UnitInventoryService;
use App\Models\StoreSetting;
use Illuminate\View\View;
class HomeController extends Controller {
 public function index(): View {
  $store=StoreSetting::current();
  $inventory = app(UnitInventoryService::class);
  $products = Product::with(['category','variants'])->where('is_active',true)->latest()->take(8)->get();
  foreach ($products as $product) {
   $product->setAttribute('available_stock', $inventory->availableAcrossUnits($product));
   foreach ($product->variants as $variant) $variant->setAttribute('available_stock', $inventory->availableAcrossUnits($product, $variant));
  }
  $featuredProduct = Product::where('is_active',true)->where('is_featured',true)->latest()->first();
  if ($featuredProduct) $featuredProduct->setAttribute('available_stock', $inventory->availableAcrossUnits($featuredProduct));
  return view('home',[
   'categories'=>Category::where('is_active',true)->orderBy('sort_order')->take(6)->get(),
   'products'=>$products,
   'featuredProduct'=>$featuredProduct,
   'seoTitle'=>$store->store_name.' | زیبایی، فراتر از انتظار',
   'seoDescription'=>'طاها کازمتیک؛ مجموعه‌ای از محصولات آرایشی و بهداشتی و مراقبت پوست و مو با تجربه‌ای متفاوت از خرید آنلاین.'
  ]);
 }
}