<?php
namespace App\Http\Controllers;
use App\Models\Category;
use App\Models\BusinessUnit;
use App\Services\UnitInventoryService;
use App\Models\Product;
use App\Models\StoreSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
class ProductController extends Controller {
 public function index(Request $request): View {
  $filters=$request->validate([
   'q'=>['nullable','string','max:100'],
   'category'=>['nullable','string','max:150'],
   'brand'=>['nullable','string','max:150'],
   'min_price'=>['nullable','integer','min:0'],
   'max_price'=>['nullable','integer','min:0',function($attribute,$value,$fail)use($request){if($request->filled('min_price')&&(int)$value<(int)$request->input('min_price'))$fail('حداکثر قیمت باید بزرگ‌تر یا مساوی حداقل قیمت باشد.');}],
   'sort'=>['nullable','in:latest,price_asc,price_desc'],
   'in_stock'=>['nullable','boolean'],
  ]);
  $products=Product::with(['category','variants'])->where('is_active',true)
   ->when(!empty($filters['category']),fn($q)=>$q->whereHas('category',fn($c)=>$c->where('slug',$filters['category'])))
   ->when(!empty($filters['brand']),fn($q)=>$q->where('brand',$filters['brand']))
   ->when(!empty($filters['q']),function($q)use($filters){$term='%'.$filters['q'].'%';$q->where(function($search)use($term){$search->where('name','like',$term)->orWhere('brand','like',$term)->orWhere('short_description','like',$term)->orWhere('sku','like',$term);});})
   ->when(isset($filters['min_price']),fn($q)=>$q->where(function($s)use($filters){$s->where('price','>=',$filters['min_price'])->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->where('price','>=',$filters['min_price']));}))
   ->when(isset($filters['max_price']),fn($q)=>$q->where(function($s)use($filters){$s->where('price','<=',$filters['max_price'])->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->where('price','<=',$filters['max_price']));}))
   ->when(!empty($filters['in_stock']),fn($q)=>$q->where(function($stock){$stock->whereRaw('products.stock > (SELECT COALESCE(SUM(stock_reservations.quantity),0) FROM stock_reservations WHERE stock_reservations.product_id = products.id AND stock_reservations.product_variant_id IS NULL AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?)',[now()])->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->whereRaw('product_variants.stock > (SELECT COALESCE(SUM(stock_reservations.quantity),0) FROM stock_reservations WHERE stock_reservations.product_variant_id = product_variants.id AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?)',[now()]));}))
   ->when(($filters['sort']??'latest')==='price_asc',fn($q)=>$q->orderByRaw('COALESCE(price,(SELECT MIN(price) FROM product_variants WHERE product_variants.product_id=products.id AND product_variants.is_active=1)) ASC'))
   ->when(($filters['sort']??'latest')==='price_desc',fn($q)=>$q->orderByRaw('COALESCE(price,(SELECT MIN(price) FROM product_variants WHERE product_variants.product_id=products.id AND product_variants.is_active=1)) DESC'))
   ->when(($filters['sort']??'latest')==='latest',fn($q)=>$q->latest())
   ->paginate(12)->withQueryString();
  $this->attachAvailability($products->getCollection());
  return view('shop.index',['products'=>$products,'categories'=>Category::where('is_active',true)->orderBy('sort_order')->get(),'brands'=>Product::where('is_active',true)->whereNotNull('brand')->where('brand','!=','')->distinct()->orderBy('brand')->pluck('brand'),'seoTitle'=>'فروشگاه محصولات زیبایی | '.StoreSetting::current()->store_name,'seoDescription'=>'محصولات مراقبت پوست، مو و زیبایی را بررسی کنید.']);
 }
 public function suggestions(Request $request) {
  $data=$request->validate([
   'q'=>['required','string','min:1','max:100'],
   'category'=>['nullable','string','max:150'],
   'brand'=>['nullable','string','max:150'],
   'min_price'=>['nullable','integer','min:0'],
   'max_price'=>['nullable','integer','min:0'],
   'in_stock'=>['nullable','boolean'],
  ]);
  $term='%'.$data['q'].'%';
  $query=Product::with(['category','variants'])->where('is_active',true)
   ->when(!empty($data['category']),fn($q)=>$q->whereHas('category',fn($cat)=>$cat->where('slug',$data['category'])))
   ->when(!empty($data['brand']),fn($q)=>$q->where('brand',$data['brand']))
   ->when(isset($data['min_price']),fn($q)=>$q->where(function($s)use($data){$s->where('price','>=',$data['min_price'])->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->where('price','>=',$data['min_price']));}))
   ->when(isset($data['max_price']),fn($q)=>$q->where(function($s)use($data){$s->where('price','<=',$data['max_price'])->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->where('price','<=',$data['max_price']));}))
   ->when(!empty($data['in_stock']),fn($q)=>$q->where(function($stock){$stock->where('stock','>',0)->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->where('stock','>',0));}))
   ->where(function($query)use($term){
   $query->where('name','like',$term)->orWhere('brand','like',$term)->orWhere('sku','like',$term)->orWhere('short_description','like',$term);
  });
  $count=(clone $query)->count();
  $products=(clone $query)->latest()->take(12)->get();
  $this->attachAvailability($products);
  return response()->json([
   'count'=>$count,
   'html'=>view('shop.partials.product-grid',['products'=>$products])->render(),
   'results'=>$products->take(7)->map(fn($product)=>[
    'name'=>$product->name,
    'brand'=>$product->brand,
    'category'=>$product->category?->name,
    'price'=>$product->price,
    'url'=>route('products.show',$product),
    'image'=>$product->image?asset('storage/'.$product->image):null,
   ])->values(),
  ]);
 }
 public function category(Category $category): View {
  abort_unless($category->is_active,404);
  $products=$category->products()->with('variants')->where('is_active',true)->latest()->paginate(12)->withQueryString();
  $this->attachAvailability($products->getCollection());
  return view('shop.category',['category'=>$category,'products'=>$products,'seoTitle'=>$category->seo_title ?: $category->name.' | '.config('app.name'),'seoDescription'=>$category->seo_description ?: ($category->description ?: 'مشاهده محصولات '.$category->name)]);
 }
 private function attachAvailability($products): void {
  $inventory = app(UnitInventoryService::class);
  foreach ($products as $product) {
   $product->setAttribute('available_stock', $inventory->availableAcrossUnits($product));
   foreach ($product->variants as $variant) {
    $variant->setAttribute('available_stock', $inventory->availableAcrossUnits($product, $variant));
   }
  }
 }
 public function show(Product $product): View {
  abort_unless($product->is_active,404);
  $inventory = app(UnitInventoryService::class);
  $businessUnits = BusinessUnit::query()->where('is_active', true)->orderBy('fulfillment_priority')->orderBy('id')->get();
  $variants=$product->variants()->where('is_active',true)->get();
  foreach($variants as $variant){
   $variant->setAttribute('available_stock', $inventory->availableAcrossUnits($product, $variant));
   $variant->setAttribute('unit_managed', $inventory->hasUnitStock($product, $variant));
   $variant->setAttribute('unit_stock_breakdown', $inventory->hasUnitStock($product, $variant)
    ? $businessUnits->map(fn ($unit) => ['id' => $unit->id, 'name' => $unit->name, 'available' => $inventory->availableInUnit($unit->id, $product, $variant)])->values()->all()
    : []);
  }
  $availableStock = $inventory->availableAcrossUnits($product);
  $productUnitManaged = $inventory->hasUnitStock($product);
  $businessUnitAvailability = $productUnitManaged
   ? $businessUnits->map(fn ($unit) => ['id' => $unit->id, 'name' => $unit->name, 'available' => $inventory->availableInUnit($unit->id, $product)])->values()
   : collect();
  $images=[];if($product->image)$images[]=asset('storage/'.$product->image);foreach($product->gallery??[] as $image)$images[]=asset('storage/'.$image);
  $pricedVariants=$variants->whereNotNull('price');
  $productSchema=['@context'=>'https://schema.org','@type'=>'Product','name'=>$product->name,'brand'=>$product->brand?['@type'=>'Brand','name'=>$product->brand]:null,'url'=>route('products.show',$product),'description'=>$product->short_description ?: $product->description,'sku'=>$product->sku,'category'=>$product->category?->name];
  if($images)$productSchema['image']=$images;
  if($pricedVariants->isNotEmpty()){
   $prices=$pricedVariants->pluck('price')->map(fn($price)=>(int)$price*10);
   $productSchema['offers']=['@type'=>'AggregateOffer','priceCurrency'=>'IRR','lowPrice'=>$prices->min(),'highPrice'=>$prices->max(),'offerCount'=>$pricedVariants->count(),'availability'=>$variants->contains(fn($v)=>$v->available_stock>0&&$v->price!==null)?'https://schema.org/InStock':'https://schema.org/OutOfStock','url'=>url()->current()];
  } elseif($product->price!==null){
   $productSchema['offers']=['@type'=>'Offer','priceCurrency'=>'IRR','price'=>(int)$product->price*10,'availability'=>$availableStock>0?'https://schema.org/InStock':'https://schema.org/OutOfStock','url'=>url()->current()];
  }
  $breadcrumbSchema=['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[
   ['@type'=>'ListItem','position'=>1,'name'=>'خانه','item'=>route('home')],
   ['@type'=>'ListItem','position'=>2,'name'=>'فروشگاه','item'=>route('shop')],
   ['@type'=>'ListItem','position'=>3,'name'=>$product->name,'item'=>url()->current()],
  ]];
  $relatedProducts=Product::with(['category','variants'])->where('is_active',true)->where('id','!=',$product->id)->when($product->category_id,fn($q)=>$q->where('category_id',$product->category_id))->latest()->take(4)->get();
  $this->attachAvailability($relatedProducts);
  $approvedReviews=$product->approvedReviews()->with('user')->latest()->paginate(10);
  $reviewStats=$product->approvedReviews()->selectRaw('COUNT(*) as count, AVG(rating) as average')->first();
  if((int)$reviewStats->count>0)$productSchema['aggregateRating']=['@type'=>'AggregateRating','ratingValue'=>round((float)$reviewStats->average,1),'reviewCount'=>(int)$reviewStats->count,'bestRating'=>5,'worstRating'=>1];
  return view('shop.show',['approvedReviews'=>$approvedReviews,'reviewStats'=>$reviewStats,'product'=>$product,'variants'=>$variants,'availableStock'=>$availableStock,'businessUnits'=>$businessUnits,'productUnitManaged'=>$productUnitManaged,'businessUnitAvailability'=>$businessUnitAvailability,'relatedProducts'=>$relatedProducts,'productSchema'=>$productSchema,'breadcrumbSchema'=>$breadcrumbSchema,'seoTitle'=>$product->seo_title ?: trim(($product->brand?$product->brand.' ':'').$product->name.' | خرید آنلاین از '.StoreSetting::current()->store_name),'seoDescription'=>$product->seo_description ?: ($product->short_description ?: 'خرید '.($product->brand?$product->brand.' ':'').$product->name.' از فروشگاه '.StoreSetting::current()->store_name)]);
 }
}