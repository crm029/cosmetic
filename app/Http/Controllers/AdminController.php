<?php
namespace App\Http\Controllers;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\AdminAuditLog;
use App\Models\PosSale;
use App\Models\StoreSetting;
use App\Models\DeliveryOption;
use App\Models\IntegrationSetting;
use App\Models\StockMovement;
use App\Services\OrderFulfillmentService;
use App\Services\ProductVariantManager;
use App\Services\StockReservationService;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Illuminate\View\View;
class AdminController extends Controller {
 public function dashboard(): View {
  $today=now()->startOfDay();
  $chartRows=Order::query()->selectRaw('DATE(created_at) as day, SUM(total) as revenue, COUNT(*) as orders_count')
   ->where('payment_status','paid')->whereBetween('created_at',[$today->copy()->subDays(6),now()])
   ->groupBy('day')->orderBy('day')->get()->keyBy('day');
  $salesChart=collect();
  for($day=$today->copy()->subDays(6);$day<=$today;$day->addDay()){
   $key=$day->toDateString();$row=$chartRows->get($key);
   $salesChart->push(['label'=>$day->format('m/d'),'revenue'=>(int)($row->revenue??0),'orders'=>(int)($row->orders_count??0)]);
  }
  return view('admin.dashboard',[
   'products'=>Product::count(),'categories'=>Category::count(),
   'customerCount'=>Order::distinct('mobile')->count('mobile'),'orderCount'=>Order::count(),
   'paidRevenue'=>(int)Order::where('payment_status','paid')->sum('total'),
   'pendingCount'=>Order::where('payment_status','unpaid')->count(),
   'awaitingShipmentCount'=>Order::where('status','processing')->where('payment_status','paid')->count(),
   'attentionCount'=>Order::whereIn('status',['pending','paid_stock_issue','refund_required'])->count(),
   'lowStockCount'=>Product::where('is_active',true)->where(function($q){$q->where(function($base){$base->whereDoesntHave('variants',fn($v)=>$v->where('is_active',true))->whereRaw('products.stock - COALESCE((SELECT SUM(quantity) FROM stock_reservations WHERE stock_reservations.product_id = products.id AND stock_reservations.product_variant_id IS NULL AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?), 0) BETWEEN 1 AND 5',[now()]);})->orWhereHas('variants',fn($v)=>$v->where('is_active',true)->whereRaw('product_variants.stock - COALESCE((SELECT SUM(quantity) FROM stock_reservations WHERE stock_reservations.product_variant_id = product_variants.id AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?), 0) BETWEEN 1 AND 5',[now()]));})->count(),
   'unreadMessages'=>ContactMessage::where('is_read',false)->count(),
   'orders'=>Order::latest()->take(8)->get(),'salesChart'=>$salesChart,
   'maxDailyRevenue'=>max(1,(int)$salesChart->max('revenue')),
  ]);
 }
 public function products(Request $request): View {
  $filters=$request->validate(['q'=>['nullable','string','max:100'],'category_id'=>['nullable','integer','exists:categories,id'],'visibility'=>['nullable','in:active,inactive'],'stock_status'=>['nullable','in:low,out']]);
  $reservedQuery=DB::table('stock_reservations')->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('product_id','products.id')->whereNull('product_variant_id')->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now());
  $availableExpression="products.stock - (SELECT COALESCE(SUM(quantity), 0) FROM stock_reservations WHERE stock_reservations.product_id = products.id AND stock_reservations.product_variant_id IS NULL AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?)";
  $products=Product::with(['category','variants'])->select('products.*')->selectSub($reservedQuery,'reserved_stock')
   ->when(!empty($filters['q']),function($q)use($filters){$term='%'.$filters['q'].'%';$q->where(function($s)use($term){$s->where('name','like',$term)->orWhere('sku','like',$term)->orWhere('slug','like',$term);});})
   ->when(!empty($filters['category_id']),fn($q)=>$q->where('category_id',$filters['category_id']))
   ->when(($filters['visibility']??null)==='active',fn($q)=>$q->where('is_active',true))
   ->when(($filters['visibility']??null)==='inactive',fn($q)=>$q->where('is_active',false))
   ->when(($filters['stock_status']??null)==='low',function($q)use($availableExpression){
    $q->where(function($stock)use($availableExpression){
     $stock->whereHas('variants',fn($v)=>$v->where('is_active',true)->whereRaw('product_variants.stock - (SELECT COALESCE(SUM(quantity),0) FROM stock_reservations WHERE stock_reservations.product_variant_id = product_variants.id AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?) BETWEEN 1 AND 5',[now()]))
      ->orWhere(function($base)use($availableExpression){$base->whereDoesntHave('variants',fn($v)=>$v->where('is_active',true))->whereRaw("($availableExpression) BETWEEN 1 AND 5",[now()]);});
    });
   })
   ->when(($filters['stock_status']??null)==='out',function($q)use($availableExpression){
    $q->where(function($stock)use($availableExpression){
     $stock->where(function($variantProducts){
      $variantProducts->whereHas('variants',fn($v)=>$v->where('is_active',true))
       ->whereDoesntHave('variants',fn($v)=>$v->where('is_active',true)->whereRaw('product_variants.stock - (SELECT COALESCE(SUM(quantity),0) FROM stock_reservations WHERE stock_reservations.product_variant_id = product_variants.id AND stock_reservations.released_at IS NULL AND stock_reservations.consumed_at IS NULL AND stock_reservations.expires_at > ?) > 0',[now()]));
     })->orWhere(function($base)use($availableExpression){$base->whereDoesntHave('variants',fn($v)=>$v->where('is_active',true))->whereRaw("($availableExpression) <= 0",[now()]);});
    });
   })
   ->latest()->paginate(20)->withQueryString();
  return view('admin.products.index',['products'=>$products,'categories'=>Category::orderBy('name')->get()]);
 }
 public function createProduct(): View { return view('admin.products.form',['product'=>new Product(),'categories'=>Category::orderBy('name')->get()]); }
 public function storeProduct(Request $request) {
  $data=$this->validatedProduct($request);
  $variantRows=$data['variants']??[];unset($data['variants'],$data['variants_present']);
  if(!auth()->user()->hasPermission('inventory.manage')){
   $data['stock']=0;
   foreach($variantRows as &$variantRow)$variantRow['stock']=0;
   unset($variantRow);
  }
  $hasVariants=$request->boolean('variants_present')&&count($variantRows)>0;
  if($hasVariants){$data['price']=null;$data['compare_price']=null;$data['stock']=0;}
  $galleryFiles=$request->file('gallery_images',[]);
  unset($data['gallery_images'],$data['remove_gallery'],$data['remove_image'],$data['remove_model_3d']);
  $newFiles=[];
  try {
   if($galleryFiles){$data['gallery']=[];foreach($galleryFiles as $file){$stored=$file->store('products/gallery','public');$data['gallery'][]=$stored;$newFiles[]=$stored;}}
   if($request->hasFile('image')){$data['image']=$request->file('image')->store('products','public');$newFiles[]=$data['image'];}
   if($request->hasFile('model_3d')){$data['model_3d']=$request->file('model_3d')->store('models','public');$newFiles[]=$data['model_3d'];}
   if(empty($data['slug']))$data['slug']=$this->uniqueProductSlug($data['name'],null,(string)($data['brand']??''),(string)($data['sku']??''));
   $data=$this->applyProductSeoDefaults($data);
   DB::transaction(function()use($data,$variantRows,$hasVariants){
    $product=Product::create($data);
    if($hasVariants)app(ProductVariantManager::class)->sync($product,$variantRows);
    elseif($product->stock>0)StockMovement::create(['product_id'=>$product->id,'admin_user_id'=>auth()->id(),'type'=>'initial','quantity'=>$product->stock,'previous_stock'=>0,'new_stock'=>$product->stock,'note'=>'موجودی اولیه هنگام ثبت محصول']);
   });
  } catch(\Throwable $e) {
   foreach($newFiles as $file)Storage::disk('public')->delete($file);
   throw $e;
  }
  return redirect()->route('admin.products')->with('success','محصول ثبت شد.');
 }
 public function editProduct(Product $product): View { return view('admin.products.form',['product'=>$product,'categories'=>Category::orderBy('name')->get()]); }
 public function updateProduct(Request $request,Product $product) {
  $data=$this->validatedProduct($request,$product);
  $variantRows=$data['variants']??[];unset($data['variants'],$data['variants_present']);
  $hasVariants=$request->boolean('variants_present')&&count($variantRows)>0;
  if(!auth()->user()->hasPermission('inventory.manage')){
   $existingVariants=$product->variants()->get()->keyBy('id');
   abort_unless($hasVariants===$existingVariants->isNotEmpty(),403,'برای تغییر ساختار تنوع‌ها باید دسترسی مدیریت موجودی داشته باشی.');
   if($existingVariants->isNotEmpty()){
    $submittedIds=collect($variantRows)->pluck('id')->map(fn($id)=>(int)$id)->sort()->values()->all();
    $existingIds=$existingVariants->keys()->map(fn($id)=>(int)$id)->sort()->values()->all();
    abort_unless($submittedIds===$existingIds,403,'برای افزودن یا حذف تنوع محصول باید دسترسی مدیریت موجودی داشته باشی.');
    foreach($variantRows as &$variantRow){
     $variantRow['stock']=(int)$existingVariants->get((int)$variantRow['id'])->stock;
    }
    unset($variantRow);
   }
   $data['stock']=(int)$product->stock;
  }
  if($hasVariants){$data['price']=null;$data['compare_price']=null;$data['stock']=0;}
  $galleryFiles=$request->file('gallery_images',[]);
  unset($data['gallery_images'],$data['remove_gallery'],$data['remove_image'],$data['remove_model_3d']);
  $gallery=$product->gallery??[];$removedGallery=[];
  foreach((array)$request->input('remove_gallery',[]) as $index){if(isset($gallery[$index])){$removedGallery[]=$gallery[$index];unset($gallery[$index]);}}
  $gallery=array_values($gallery);
  if(count($gallery)+count($galleryFiles)>8)return back()->withErrors(['gallery_images'=>'هر محصول حداکثر ۸ تصویر گالری می‌تواند داشته باشد.'])->withInput();
  $newFiles=[];$obsoleteFiles=$removedGallery;
  try {
   foreach($galleryFiles as $file){$stored=$file->store('products/gallery','public');$gallery[]=$stored;$newFiles[]=$stored;}
   if($gallery!==($product->gallery??[]))$data['gallery']=$gallery;
   if($request->hasFile('image')){$data['image']=$request->file('image')->store('products','public');$newFiles[]=$data['image'];if($product->image)$obsoleteFiles[]=$product->image;}
   elseif($request->boolean('remove_image')){$data['image']=null;if($product->image)$obsoleteFiles[]=$product->image;}
   if($request->hasFile('model_3d')){$data['model_3d']=$request->file('model_3d')->store('models','public');$newFiles[]=$data['model_3d'];if($product->model_3d)$obsoleteFiles[]=$product->model_3d;}
   elseif($request->boolean('remove_model_3d')){$data['model_3d']=null;if($product->model_3d)$obsoleteFiles[]=$product->model_3d;}
   if(empty($data['slug']))$data['slug']=$product->slug;
   $data=$this->applyProductSeoDefaults($data);
   $requestedStock=(int)($data['stock']??0);unset($data['stock']);
   DB::transaction(function()use($product,$data,$requestedStock,$variantRows,$hasVariants){
    $locked=Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
    if($hasVariants){
     $locked->update($data);$locked->stock=0;$locked->save();
     app(ProductVariantManager::class)->sync($locked,$variantRows);
    } else {
     if($locked->variants()->exists())app(ProductVariantManager::class)->sync($locked,[]);
     $previousStock=(int)$locked->stock;
     $reserved=(int)DB::table('stock_reservations')->where('product_id',$locked->id)->whereNull('product_variant_id')->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->sum('quantity');
     if($requestedStock<$reserved)throw ValidationException::withMessages(['stock'=>'موجودی جدید نمی‌تواند از تعداد رزروشده برای سفارش‌های در انتظار کمتر باشد.']);
     $locked->update($data);$locked->stock=$requestedStock;$locked->save();
     if($requestedStock!==$previousStock)StockMovement::create(['product_id'=>$locked->id,'admin_user_id'=>auth()->id(),'type'=>'adjustment','quantity'=>$requestedStock-$previousStock,'previous_stock'=>$previousStock,'new_stock'=>$requestedStock,'note'=>'اصلاح موجودی از پنل مدیریت']);
    }
   });
  } catch(\Throwable $e) {
   foreach($newFiles as $file)Storage::disk('public')->delete($file);
   throw $e;
  }
  foreach(array_unique($obsoleteFiles) as $file)Storage::disk('public')->delete($file);
  return redirect()->route('admin.products')->with('success','محصول به‌روزرسانی شد.');
 }
 public function stockHistory(Product $product): View { return view('admin.products.stock-history',['product'=>$product,'movements'=>StockMovement::with(['admin','order','variant'])->where('product_id',$product->id)->latest()->paginate(30)]); }
 public function adjustStock(Request $request,Product $product) {
  $data=$request->validate([
   'variant_id'=>['nullable','integer','exists:product_variants,id'],
   'direction'=>['required','in:add,remove'],
   'quantity'=>['required','integer','min:1','max:1000000'],
   'note'=>['required','string','min:3','max:500'],
  ]);
  DB::transaction(function()use($data,$product){
   $locked=Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
   $hasVariants=$locked->variants()->where('is_active',true)->exists();
   if($hasVariants&&empty($data['variant_id']))throw ValidationException::withMessages(['variant_id'=>'برای این محصول باید یک تنوع انتخاب شود.']);
   if(!$hasVariants&&!empty($data['variant_id']))throw ValidationException::withMessages(['variant_id'=>'این محصول تنوع فعال ندارد.']);
   $variant=null;
   if(!empty($data['variant_id'])){
    $variant=ProductVariant::where('product_id',$locked->id)->where('is_active',true)->whereKey($data['variant_id'])->lockForUpdate()->firstOrFail();
   }
   $previous=(int)($variant?$variant->stock:$locked->stock);
   $delta=(int)$data['quantity']*($data['direction']==='add'?1:-1);
   $next=$previous+$delta;
   $reservations=DB::table('stock_reservations')->where('product_id',$locked->id)
    ->when($variant,fn($query)=>$query->where('product_variant_id',$variant->id),fn($query)=>$query->whereNull('product_variant_id'))
    ->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->sum('quantity');
   if($next<(int)$reservations)throw ValidationException::withMessages(['quantity'=>'موجودی جدید نمی‌تواند از تعداد رزروشده کمتر باشد.']);
   if($next<0)throw ValidationException::withMessages(['quantity'=>'موجودی برای این کاهش کافی نیست.']);
   if($variant){$variant->update(['stock'=>$next]);}else{$locked->update(['stock'=>$next]);}
   StockMovement::create([
    'product_id'=>$locked->id,'product_variant_id'=>$variant?->id,'admin_user_id'=>auth()->id(),
    'type'=>'adjustment','quantity'=>$delta,'previous_stock'=>$previous,'new_stock'=>$next,'note'=>$data['note'],
   ]);
   AdminAuditLog::create([
    'user_id'=>auth()->id(),'source'=>'web','action'=>'inventory.adjusted','subject_type'=>Product::class,'subject_id'=>$locked->id,
    'metadata'=>['variant_id'=>$variant?->id,'quantity'=>$delta,'previous_stock'=>$previous,'new_stock'=>$next,'note'=>$data['note']],
    'ip_address'=>request()->ip(),
   ]);
  });
  return redirect()->route('admin.products.stock',$product)->with('success','موجودی با موفقیت اصلاح و در دفتر انبار ثبت شد.');
 }
 public function deleteProduct(Product $product) { $deleted=DB::transaction(function()use($product){$locked=Product::whereKey($product->id)->lockForUpdate()->firstOrFail();$reserved=(int)DB::table('stock_reservations')->where('product_id',$locked->id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->sum('quantity');if($reserved>0)return false;$locked->delete();return true;});if(!$deleted)return back()->withErrors(['product'=>'این محصول در سفارش‌های در انتظار پرداخت رزرو شده و فعلاً قابل حذف نیست.']);if($product->image)Storage::disk('public')->delete($product->image);foreach($product->gallery??[] as $image)Storage::disk('public')->delete($image);if($product->model_3d)Storage::disk('public')->delete($product->model_3d);return back()->with('success','محصول حذف شد.'); }
 public function categories(): View { return view('admin.categories.index',['categories'=>Category::orderBy('sort_order')->paginate(30)]); }
 public function createCategory(): View { return view('admin.categories.form',['category'=>new Category()]); }
 public function storeCategory(Request $request) {
  $data=$request->validate(['name'=>['required','string','max:150'],'slug'=>['required','string','max:150','regex:/^[a-z0-9-]+$/','unique:categories,slug'],'description'=>['nullable','string'],'seo_title'=>['nullable','string','max:190'],'seo_description'=>['nullable','string','max:300'],'sort_order'=>['nullable','integer','min:0','max:4294967295'],'image'=>['nullable','image','mimes:jpg,jpeg,png,webp,avif','max:5120'],'is_active'=>['nullable','boolean']]);
  unset($data['remove_image']);
  $imagePath=null;
  try {
   if($request->hasFile('image')){$imagePath=$request->file('image')->store('categories','public');$data['image']=$imagePath;}
   $data['is_active']=$request->boolean('is_active');
   Category::create($data);
  } catch(\Throwable $e) {
   if($imagePath)Storage::disk('public')->delete($imagePath);
   throw $e;
  }
  return redirect()->route('admin.categories')->with('success','دسته‌بندی ثبت شد.');
 }
 public function editCategory(Category $category): View { return view('admin.categories.form',compact('category')); }
 public function updateCategory(Request $request,Category $category) {
  $data=$request->validate(['name'=>['required','string','max:150'],'slug'=>['required','string','max:150','regex:/^[a-z0-9-]+$/',Rule::unique('categories','slug')->ignore($category->id)],'description'=>['nullable','string'],'seo_title'=>['nullable','string','max:190'],'seo_description'=>['nullable','string','max:300'],'sort_order'=>['nullable','integer','min:0','max:4294967295'],'image'=>['nullable','image','mimes:jpg,jpeg,png,webp,avif','max:5120'],'is_active'=>['nullable','boolean']]);
  $oldImage=$category->image;
  $removeImage=$request->boolean('remove_image')&&!$request->hasFile('image');
  unset($data['remove_image']);
  if($removeImage)$data['image']=null;
  $newImage=null;
  try {
   if($request->hasFile('image')){$newImage=$request->file('image')->store('categories','public');$data['image']=$newImage;}
   $data['is_active']=$request->boolean('is_active');
   $category->update($data);
  } catch(\Throwable $e) {
   if($newImage)Storage::disk('public')->delete($newImage);
   throw $e;
  }
  if(($newImage||$removeImage)&&$oldImage&&$oldImage!==$newImage)Storage::disk('public')->delete($oldImage);
  return redirect()->route('admin.categories')->with('success','دسته‌بندی ویرایش شد.');
 }
 public function deleteCategory(Category $category) {
  $image=$category->image;
  DB::transaction(function()use($category){Category::whereKey($category->id)->lockForUpdate()->firstOrFail()->delete();});
  if($image)Storage::disk('public')->delete($image);
  return back()->with('success','دسته‌بندی حذف شد.');
 }
 public function settings(): View { return view('admin.settings', ['settings'=>StoreSetting::current(),'integrationSettings'=>IntegrationSetting::current(),'deliveryOptions'=>DeliveryOption::orderBy('sort_order')->orderBy('id')->get()]); }
 public function updateSettings(Request $request) {
  $data=$request->validate([
   'store_name'=>['required','string','max:150'],'tagline'=>['nullable','string','max:255'],
   'support_mobile'=>['nullable','regex:/^09[0-9]{9}$/'],'support_email'=>['nullable','email','max:190'],
   'address'=>['nullable','string','max:1500'],
   // Optional legacy fields remain accepted for older integrations; current UI saves them independently.
   'free_shipping_threshold_toman'=>['sometimes','integer','min:0','max:100000000'],
   'ink_color'=>['sometimes','regex:/^#[0-9A-Fa-f]{6}$/'],
   'accent_color'=>['sometimes','regex:/^#[0-9A-Fa-f]{6}$/'],
   'logo'=>['nullable','image','mimes:jpg,jpeg,png,webp,avif','max:2048'],'remove_logo'=>['nullable','boolean'],
   'hero_image'=>['nullable','image','mimes:png','max:5120'],'remove_hero_image'=>['nullable','boolean'],
  ]);
  $settings=StoreSetting::current();$oldLogo=$settings->logo_path;$newLogo=null;$oldHero=$settings->hero_image_path;$newHero=null;
  $removeLogo=$request->boolean('remove_logo')&&!$request->hasFile('logo');
  $removeHero=$request->boolean('remove_hero_image')&&!$request->hasFile('hero_image');
  unset($data['logo'],$data['remove_logo'],$data['hero_image'],$data['remove_hero_image']);
  try {
   if($request->hasFile('logo')){$newLogo=$request->file('logo')->store('store','public');$data['logo_path']=$newLogo;}
   elseif($removeLogo)$data['logo_path']=null;
   if($request->hasFile('hero_image')){$newHero=$request->file('hero_image')->store('store/hero','public');$data['hero_image_path']=$newHero;}
   elseif($removeHero)$data['hero_image_path']=null;
   $settings->update($data);
  } catch(\Throwable $e) {
   if($newLogo)Storage::disk('public')->delete($newLogo);
   if($newHero)Storage::disk('public')->delete($newHero);
   throw $e;
  }
  if(($newLogo||$removeLogo)&&$oldLogo&&$oldLogo!==$newLogo)Storage::disk('public')->delete($oldLogo);
  if(($newHero||$removeHero)&&$oldHero&&$oldHero!==$newHero)Storage::disk('public')->delete($oldHero);
  return back()->with('success','مشخصات فروشگاه ذخیره شد.');
 }
 public function updateShippingSettings(Request $request) {
  $data=$request->validate(['free_shipping_threshold_toman'=>['required','integer','min:0','max:100000000']]);
  StoreSetting::current()->update($data);
  return back()->with('success','تنظیمات ارسال رایگان ذخیره شد.');
 }
 public function updateThemeSettings(Request $request) {
  $data=$request->validate([
   'ink_color'=>['required','regex:/^#[0-9A-Fa-f]{6}$/'],
   'accent_color'=>['required','regex:/^#[0-9A-Fa-f]{6}$/'],
  ]);
  StoreSetting::current()->update($data);
  return back()->with('success','رنگ‌بندی قالب ذخیره شد.');
 }
 public function storeDeliveryOption(Request $request) {
  $data=$request->validate(['name'=>['required','string','max:120'],'type'=>['required','in:shipping,pickup'],'description'=>['nullable','string','max:255'],'price_toman'=>['required','integer','min:0','max:100000000'],'sort_order'=>['nullable','integer','min:0','max:100000']]);
  $data['sort_order']=$data['sort_order']??(DeliveryOption::max('sort_order')+1);$data['is_active']=$request->boolean('is_active');
  DeliveryOption::create($data);
  return back()->with('success','روش دریافت جدید ثبت شد.');
 }
 public function updateDeliveryOption(Request $request,DeliveryOption $deliveryOption) {
  $data=$request->validate(['name'=>['required','string','max:120'],'type'=>['required','in:shipping,pickup'],'description'=>['nullable','string','max:255'],'price_toman'=>['required','integer','min:0','max:100000000'],'sort_order'=>['nullable','integer','min:0','max:100000'],'is_active'=>['required','boolean']]);
  if(!$data['is_active']&&$deliveryOption->is_active&&DeliveryOption::where('is_active',true)->count()<=1)return back()->withErrors(['delivery_option'=>'حداقل یک روش دریافت باید فعال باقی بماند.']);
  $deliveryOption->update($data);
  return back()->with('success','روش دریافت به‌روزرسانی شد.');
 }
 public function toggleDeliveryOption(DeliveryOption $deliveryOption) {
  if($deliveryOption->is_active&&DeliveryOption::where('is_active',true)->count()<=1)return back()->withErrors(['delivery_option'=>'حداقل یک روش دریافت باید فعال باقی بماند.']);
  $deliveryOption->update(['is_active'=>!$deliveryOption->is_active]);
  return back()->with('success','وضعیت روش دریافت تغییر کرد.');
 }
 public function deleteDeliveryOption(DeliveryOption $deliveryOption) {
  if($deliveryOption->is_active&&DeliveryOption::where('is_active',true)->count()<=1)return back()->withErrors(['delivery_option'=>'ابتدا روش دیگری را فعال کنید؛ حداقل یک روش باید فعال بماند.']);
  $deliveryOption->delete();
  return back()->with('success','روش دریافت حذف شد. اطلاعات سفارش‌های قبلی محفوظ است.');
 }
 public function updateCardToCardSettings(Request $request) {
  $data=$request->validate([
   'card_to_card_holder'=>['nullable','string','max:160','required_with:card_to_card_number'],
   'card_to_card_number'=>['nullable','regex:/^[0-9 -]{16,24}$/','required_with:card_to_card_holder'],
   'card_to_card_iban'=>['nullable','regex:/^(IR)?[0-9]{24}$/'],
   'card_to_card2_holder'=>['nullable','string','max:160','required_with:card_to_card2_number'],
   'card_to_card2_number'=>['nullable','regex:/^[0-9 -]{16,24}$/','required_with:card_to_card2_holder'],
   'card_to_card2_iban'=>['nullable','regex:/^(IR)?[0-9]{24}$/'],
  ]);
  $settings=IntegrationSetting::current();
  foreach(['card_to_card_holder','card_to_card_number','card_to_card_iban','card_to_card2_holder','card_to_card2_number','card_to_card2_iban'] as $field)$settings->{$field}=filled($data[$field]??null)?$data[$field]:null;
  $settings->save();
  return back()->with('success','اطلاعات کارت‌به‌کارت ذخیره شد.');
 }
 public function updateSmsCredentials(Request $request) {
  $data=$request->validate([
   'sms_endpoint'=>['required','url','max:255','regex:/^https:\/\/(www\\.)?(0098vip\\.com|0098sms\\.com)\/sendsmslink\\.aspx$/i'],
   'sms_sender'=>['required','string','max:50'],'sms_username'=>['required','string','max:190'],
   'sms_password'=>['nullable','string','max:500'],'sms_domain'=>['required','string','max:20','regex:/^[A-Za-z0-9.-]+$/'],
  ]);
  $settings=IntegrationSetting::current();
  $settings->sms_endpoint=$data['sms_endpoint'];$settings->sms_sender=$data['sms_sender'];
  $settings->sms_username=$data['sms_username'];$settings->sms_domain=$data['sms_domain'];
  if(filled($data['sms_password']??null))$settings->sms_password=$data['sms_password'];
  $settings->save();
  return back()->with('success','اطلاعات اتصال پیامک ذخیره شد.');
 }
 public function updateZarinpalCredentials(Request $request) {
  $data=$request->validate(['zarinpal_merchant_id'=>['nullable','uuid'],'zarinpal_environment'=>['required','in:sandbox,production']]);
  $settings=IntegrationSetting::current();
  if(filled($data['zarinpal_merchant_id']??null))$settings->zarinpal_merchant_id=$data['zarinpal_merchant_id'];
  $settings->zarinpal_environment=$data['zarinpal_environment'];$settings->save();
  return back()->with('success','اطلاعات اتصال زرین‌پال ذخیره شد.');
 }
 public function updateBaleCredentials(Request $request) {
  $data=$request->validate(['bale_bot_token'=>['nullable','string','max:500'],'bale_webhook_secret'=>['nullable','string','min:32','max:128','regex:/^[A-Za-z0-9_-]+$/']]);
  $settings=IntegrationSetting::current();
  if(filled($data['bale_bot_token']??null))$settings->bale_bot_token=$data['bale_bot_token'];
  if(filled($data['bale_webhook_secret']??null))$settings->bale_webhook_secret=$data['bale_webhook_secret'];
  $settings->save();
  return back()->with('success','اطلاعات اتصال ربات بله ذخیره شد.');
 }
 public function testSms(Request $request, SmsService $sms) {
  $mobile=(string)auth()->user()->mobile;
  if(!preg_match('/^09[0-9]{9}$/',$mobile))return back()->withErrors(['sms_test'=>'برای حساب کاربری شما شماره موبایل معتبر در دیتابیس ثبت نشده است.']);
  if(!$sms->sendMessageToMobile($mobile,'پیامک آزمایشی فروشگاه؛ تنظیمات پیامک فعال است.',false))return back()->withErrors(['sms_test'=>$sms->lastErrorMessage()??'ارسال پیامک آزمایشی ناموفق بود؛ اطلاعات پنل پیامکی را بررسی کنید.']);
  return back()->with('success','پیامک آزمایشی به شماره ثبت‌شده حساب شما ارسال شد.');
 }
 public function updateIntegrationCredentials(Request $request) {
  // Backward-compatible endpoint for existing integrations; the admin UI now uses separate forms.
  $data=$request->validate([
   'sms_endpoint'=>['required','url','max:255','regex:/^https:\/\/(www\\.)?(0098vip\\.com|0098sms\\.com)\/sendsmslink\\.aspx$/i'],
   'sms_sender'=>['nullable','string','max:50'],'sms_username'=>['nullable','string','max:190'],
   'sms_password'=>['nullable','string','max:500'],'sms_domain'=>['required','string','max:20','regex:/^[A-Za-z0-9.-]+$/'],
   'zarinpal_merchant_id'=>['nullable','uuid'],'zarinpal_environment'=>['required','in:sandbox,production'],
   'bale_bot_token'=>['nullable','string','max:500'],
   'bale_webhook_secret'=>['nullable','string','min:32','max:128','regex:/^[A-Za-z0-9_-]+$/'],
  ]);
  $settings=IntegrationSetting::current();
  $settings->sms_endpoint=$data['sms_endpoint'];$settings->sms_domain=$data['sms_domain'];
  if(filled($data['sms_sender']??null))$settings->sms_sender=$data['sms_sender'];
  if(filled($data['sms_username']??null))$settings->sms_username=$data['sms_username'];
  if(filled($data['sms_password']??null))$settings->sms_password=$data['sms_password'];
  if(filled($data['zarinpal_merchant_id']??null))$settings->zarinpal_merchant_id=$data['zarinpal_merchant_id'];
  $settings->zarinpal_environment=$data['zarinpal_environment'];
  if(filled($data['bale_bot_token']??null))$settings->bale_bot_token=$data['bale_bot_token'];
  if(filled($data['bale_webhook_secret']??null))$settings->bale_webhook_secret=$data['bale_webhook_secret'];
  $settings->save();
  return back()->with('success','اطلاعات اتصال سرویس‌ها ذخیره شد.');
 }
 public function updateIntegrationToggles(Request $request) {
  $data=$request->validate(['sms_enabled'=>['required','boolean'],'zarinpal_enabled'=>['required','boolean'],'card_to_card_enabled'=>['sometimes','boolean'],'bale_bot_enabled'=>['sometimes','boolean']]);
  $settings=IntegrationSetting::current();
  // Older settings forms do not submit this new toggle; preserve its saved value.
  $data['card_to_card_enabled']=$request->has('card_to_card_enabled') ? $request->boolean('card_to_card_enabled') : (bool)$settings->card_to_card_enabled;
  $data['bale_bot_enabled']=$request->has('bale_bot_enabled') ? $request->boolean('bale_bot_enabled') : (bool)$settings->bale_bot_enabled;
  $errors=[];
  if($request->boolean('sms_enabled')&&!$settings->smsReady()) {
   $errors['sms']='برای فعال‌سازی پیامک، آدرس، شماره فرستنده، نام کاربری و رمز معتبر را ابتدا در بخش سوپرادمین ثبت کنید.';
  }
  if($request->boolean('zarinpal_enabled')&&!$settings->zarinpalReady()) {
   $errors['zarinpal']='برای فعال‌سازی زرین‌پال، مرچنت‌آیدی معتبر را ابتدا سوپرادمین ثبت کند.';
  }
  $hasPrimaryCard=filled($settings->card_to_card_holder)&&preg_match('/^[0-9 -]{16,24}$/',(string)$settings->card_to_card_number);
  $hasSecondaryCard=filled($settings->card_to_card2_holder)&&preg_match('/^[0-9 -]{16,24}$/',(string)$settings->card_to_card2_number);
  if($request->boolean('card_to_card_enabled')&&!$hasPrimaryCard&&!$hasSecondaryCard) {
   $errors['card_to_card']='برای فعال‌سازی کارت‌به‌کارت، حداقل یک نام صاحب کارت و شماره کارت معتبر را در تنظیمات فروشگاه ثبت کنید.';
  }
  if($request->boolean('bale_bot_enabled')&&(!filled($settings->bale_bot_token)||!filled($settings->bale_webhook_secret))) {
   $errors['bale_bot']='برای فعال‌سازی ربات بله، توکن و کلید وب‌هوک را ابتدا سوپرادمین ثبت کند.';
  }
  if($errors)return back()->withErrors($errors);
  $settings->update($data);
  return back()->with('success','وضعیت فعال‌سازی سرویس‌ها ذخیره شد.');
 }
 public function messages(Request $request): View {
  $filters=$request->validate(['q'=>['nullable','string','max:120'],'status'=>['nullable','in:all,unread,read']]);
  $messages=ContactMessage::query()
   ->when(!empty($filters['q']),function($query)use($filters){
    $term='%'.$filters['q'].'%';
    $query->where(function($search)use($term){
     $search->where('name','like',$term)->orWhere('mobile','like',$term)
      ->orWhere('email','like',$term)->orWhere('subject','like',$term)->orWhere('message','like',$term);
    });
   })
   ->when(($filters['status']??'all')==='unread',fn($query)=>$query->where('is_read',false))
   ->when(($filters['status']??'all')==='read',fn($query)=>$query->where('is_read',true))
   ->latest()->paginate(25)->withQueryString();
  return view('admin.messages.index',[
   'messages'=>$messages,
   'unreadCount'=>ContactMessage::where('is_read',false)->count(),
   'totalCount'=>ContactMessage::count(),
   'filters'=>$filters,
  ]);
 }
 public function markMessageRead(Request $request,ContactMessage $message) {
  $data=$request->validate(['is_read'=>['sometimes','boolean']]);
  $isRead=(bool)($data['is_read']??true);
  $message->update(['is_read'=>$isRead]);
  return back()->with('success',$isRead?'پیام به‌عنوان خوانده‌شده ثبت شد.':'پیام به فهرست خوانده‌نشده‌ها برگشت.');
 }
 public function orders(Request $request): View {
  $filters=$request->validate(['q'=>['nullable','string','max:100'],'status'=>['nullable','in:pending,processing,handed_to_shipping,shipped,delivered,cancelled,paid_stock_issue,refund_required'],'payment_status'=>['nullable','in:unpaid,paid,failed,refunded']]);
  $orders=Order::when(!empty($filters['q']),function($q)use($filters){$term='%'.$filters['q'].'%';$q->where(function($s)use($term){$s->where('order_number','like',$term)->orWhere('customer_name','like',$term)->orWhere('mobile','like',$term);});})->when(!empty($filters['status']),fn($q)=>$q->where('status',$filters['status']))->when(!empty($filters['payment_status']),fn($q)=>$q->where('payment_status',$filters['payment_status']))->latest()->paginate(25)->withQueryString();
  return view('admin.orders.index',compact('orders'));
 }
 public function reports(Request $request): View {
  $filters=$request->validate(['from'=>['nullable','date'],'to'=>['nullable','date','after_or_equal:from']]);
  $end=!empty($filters['to'])?now()->parse($filters['to'])->endOfDay():now()->endOfDay();
  $start=!empty($filters['from'])?now()->parse($filters['from'])->startOfDay():$end->copy()->subDays(29)->startOfDay();
  if($start->greaterThan($end))throw ValidationException::withMessages(['from'=>'تاریخ شروع نمی‌تواند بعد از تاریخ پایان باشد.']);
  if($start->diffInDays($end)>365)throw ValidationException::withMessages(['to'=>'بازه گزارش نمی‌تواند بیشتر از ۳۶۵ روز باشد.']);
  $range=[$start,$end];
  $orders=Order::whereBetween('created_at',$range)->where(function($q){$q->whereNull('payment_channel')->orWhere('payment_channel','!=','in_person');});
  $paidOrders=(clone $orders)->where('payment_status','paid');
  $onlineRevenue=(int)(clone $paidOrders)->sum('total');
  $onlineOrderCount=(clone $paidOrders)->count();
  $posSales=PosSale::whereBetween('created_at',$range)->where('status','completed');
  $posRevenue=(int)(clone $posSales)->sum('total');
  $posCount=(clone $posSales)->count();
  $paidRevenue=$onlineRevenue+$posRevenue;
  $paidOrderCount=$onlineOrderCount+$posCount;
  $dailyRows=DB::table('orders')->selectRaw('DATE(created_at) as day, SUM(total) as revenue, COUNT(*) as order_count')
   ->whereBetween('created_at',$range)->where(function($q){$q->whereNull('payment_channel')->orWhere('payment_channel','!=','in_person');})->where('payment_status','paid')->groupBy('day')->orderBy('day')->get()->keyBy('day');
  $posDailyRows=DB::table('pos_sales')->selectRaw('DATE(created_at) as day, SUM(total) as revenue, COUNT(*) as order_count')
   ->whereBetween('created_at',$range)->where('status','completed')->groupBy('day')->orderBy('day')->get()->keyBy('day');
  $dailySales=collect();
  for($day=$start->copy()->startOfDay();$day<=$end->copy()->startOfDay();$day->addDay()){
   $key=$day->toDateString();$row=$dailyRows->get($key);$posRow=$posDailyRows->get($key);
   $dailySales->push(['date'=>$key,'label'=>$day->format('m/d'),'revenue'=>(int)($row->revenue??0)+(int)($posRow->revenue??0),'orders'=>(int)($row->order_count??0)+(int)($posRow->order_count??0)]);
  }
  $topProducts=DB::table('order_items')->join('orders','orders.id','=','order_items.order_id')
   ->selectRaw('order_items.product_name, SUM(order_items.quantity) as quantity, SUM(order_items.line_total) as revenue')
   ->whereBetween('orders.created_at',$range)->where(function($q){$q->whereNull('orders.payment_channel')->orWhere('orders.payment_channel','!=','in_person');})->where('orders.payment_status','paid')
   ->groupBy('order_items.product_name')->orderByDesc('quantity')->limit(10)->get();
  $posTopProducts=DB::table('pos_sale_items')->join('pos_sales','pos_sales.id','=','pos_sale_items.pos_sale_id')
   ->selectRaw('pos_sale_items.product_name, SUM(pos_sale_items.quantity) as quantity, SUM(pos_sale_items.line_total) as revenue')
   ->whereBetween('pos_sales.created_at',$range)->where('pos_sales.status','completed')
   ->groupBy('pos_sale_items.product_name')->orderByDesc('quantity')->limit(10)->get();
  $topProducts=$topProducts->concat($posTopProducts)->groupBy('product_name')->map(fn($rows)=>(object)['product_name'=>$rows->first()->product_name,'quantity'=>(int)$rows->sum('quantity'),'revenue'=>(int)$rows->sum('revenue')])->sortByDesc('quantity')->take(10)->values();
  $topCustomers=(clone $paidOrders)->selectRaw('mobile, MAX(customer_name) as customer_name, COUNT(*) as orders_count, SUM(total) as paid_total')
   ->groupBy('mobile')->orderByDesc('paid_total')->limit(5)->get();
  return view('admin.reports.index',[
   'startDate'=>$start->toDateString(),'endDate'=>$end->toDateString(),
   'orderCount'=>(clone $orders)->count(),'paidOrderCount'=>$paidOrderCount,'posRevenue'=>$posRevenue,'posCount'=>$posCount,
   'unpaidOrderCount'=>(clone $orders)->where('payment_status','unpaid')->count(),
   'refundedTotal'=>(int)(clone $orders)->where('payment_status','refunded')->sum('total'),
   'paidRevenue'=>$paidRevenue,'averageOrderValue'=>$paidOrderCount?(int)round($paidRevenue/$paidOrderCount):0,
   'dailySales'=>$dailySales,'maxDailyRevenue'=>max(1,(int)$dailySales->max('revenue')),
   'topProducts'=>$topProducts,'topCustomers'=>$topCustomers,
  ]);
 }
 public function customers(Request $request): View {
  $filters=$request->validate(['q'=>['nullable','string','max:100']]);
  $customers=Order::query()
   ->where(function($q){$q->whereNull('payment_channel')->orWhere('payment_channel','!=','in_person');})
   ->selectRaw("orders.mobile, (SELECT latest.customer_name FROM orders as latest WHERE latest.mobile = orders.mobile ORDER BY latest.created_at DESC, latest.id DESC LIMIT 1) as customer_name, (SELECT latest.email FROM orders as latest WHERE latest.mobile = orders.mobile ORDER BY latest.created_at DESC, latest.id DESC LIMIT 1) as email, COUNT(*) as orders_count, SUM(CASE WHEN payment_status = 'paid' THEN total ELSE 0 END) as paid_total, MAX(created_at) as last_order_at")
   ->when(!empty($filters['q']),function($query)use($filters){$term='%'.$filters['q'].'%';$query->where(function($search)use($term){$search->where('customer_name','like',$term)->orWhere('mobile','like',$term)->orWhere('email','like',$term);});})
   ->groupBy('mobile')->orderByDesc('last_order_at')->paginate(25)->withQueryString();
  return view('admin.customers.index',compact('customers'));
 }
 public function showCustomer(string $mobile): View {
  abort_unless(preg_match('/^[0-9+ -]{7,20}$/',$mobile)===1,404);
  $query=Order::where('mobile',$mobile)->where(function($q){$q->whereNull('payment_channel')->orWhere('payment_channel','!=','in_person');});
  $latest=(clone $query)->latest()->firstOrFail();
  return view('admin.customers.show',[
   'mobile'=>$mobile,
   'customerName'=>$latest->customer_name,
   'email'=>$latest->email,
   'orderCount'=>(clone $query)->count(),
   'paidTotal'=>(clone $query)->where('payment_status','paid')->sum('total'),
   'orders'=>(clone $query)->latest()->paginate(20),
  ]);
 }
 public function showOrder(Order $order): View { return view('admin.orders.show',['order'=>$order->load(['items','statusHistory','unitFulfillments.orderItem','unitFulfillments.source','unitFulfillments.destination','unitFulfillments.transfer'])]); }
 public function reconcileOrder(Order $order,OrderFulfillmentService $fulfillment,StockReservationService $reservations,SmsService $sms) {
  if($order->payment_status!=='paid'||in_array($order->status,['refund_required','cancelled'],true))return back()->withErrors(['stock'=>'این سفارش برای بازپرداخت علامت‌گذاری شده یا قابل آماده‌سازی نیست.']);
  try {
   $deducted=DB::transaction(function()use($order,$fulfillment,$reservations){
    $locked=Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
    if($locked->stock_deducted_at)return true;
    if($locked->payment_status!=='paid'||in_array($locked->status,['refund_required','cancelled'],true))return false;
    $reservations->reserveForOrder($locked);
    return $fulfillment->deductStock($locked);
   });
  } catch(\RuntimeException $e) {
   DB::transaction(function()use($order,$reservations,$e){
    $locked=Order::whereKey($order->id)->lockForUpdate()->first();
    if($locked&&$locked->payment_status==='paid'&&!$locked->stock_deducted_at){
     $reservations->releaseForOrder($locked);
     $previousStatus=$locked->status;
     $locked->update(['status'=>'paid_stock_issue']);
     if($previousStatus!=='paid_stock_issue'){
      OrderStatusHistory::create([
       'order_id'=>$locked->id,'from_status'=>$previousStatus,'to_status'=>'paid_stock_issue',
       'actor_type'=>'system','note'=>'تلاش برای تطبیق موجودی ناموفق بود: '.$e->getMessage(),
      ]);
     }
    }
   });
   return back()->withErrors(['stock'=>$e->getMessage()]);
  }
  if(!$deducted)return back()->withErrors(['stock'=>'موجودی کافی نیست یا محصول حذف شده است؛ پس از اصلاح موجودی دوباره تلاش کنید.']);
  $sms->sendOrderPaidOnce($order->fresh());
  $sms->sendProcessingUpdateOnce($order->fresh());
  return back()->with('success','رزرو تازه ثبت شد، موجودی سفارش کسر و سفارش به مرحله آماده‌سازی منتقل شد.');
 }
 public function retryOrderSms(Order $order,string $type,SmsService $sms) {
  $sentColumn=match($type){'payment'=>'sms_sent_at','processing'=>'processing_sms_sent_at','handoff'=>'shipping_handoff_sms_sent_at','shipment'=>'shipment_sms_sent_at','delivery'=>'delivery_sms_sent_at',default=>null};
  if(!$sentColumn)return back()->withErrors(['sms'=>'نوع پیامک معتبر نیست.']);
  $eligible=match($type){
   'payment'=>$order->payment_status==='paid'&&!in_array($order->status,['refund_required','cancelled'],true),
   'processing'=>$order->payment_status==='paid'&&in_array($order->status,['processing','handed_to_shipping','shipped','delivered'],true),
   'handoff'=>$order->payment_status==='paid'&&in_array($order->status,['handed_to_shipping','shipped','delivered'],true),
   'shipment'=>$order->payment_status==='paid'&&in_array($order->status,['shipped','delivered'],true),
   'delivery'=>$order->payment_status==='paid'&&$order->status==='delivered',
   default=>false,
  };
  if(!$eligible)return back()->withErrors(['sms'=>'با وضعیت فعلی سفارش، ارسال این پیامک مجاز نیست.']);
  $order->refresh();
  if($order->{$sentColumn})return back()->with('success','این اعلان قبلاً با موفقیت ثبت شده است و دوباره ارسال نشد.');
  $sent=match($type){
   'payment'=>$sms->sendOrderPaidOnce($order),
   'processing'=>$sms->sendProcessingUpdateOnce($order),
   'handoff'=>$sms->sendShippingHandoffOnce($order),
   'shipment'=>$sms->sendShipmentUpdateOnce($order),
   'delivery'=>$sms->sendDeliveryUpdateOnce($order),
  };
  return $sent
   ? back()->with('success','اعلان با موفقیت ارسال یا برای ساعت مجاز زمان‌بندی شد.')
   : back()->withErrors(['sms'=>'ارسال اعلان از طریق بله یا پیامک انجام نشد. تنظیمات ربات و پنل پیامکی را بررسی کن.']);
 }
 public function recordRefund(Request $request,Order $order) {
  $data=$request->validate(['refund_ref_id'=>['required','string','max:120'],'refund_note'=>['required','string','min:5','max:1000']]);
  $error=DB::transaction(function()use($order,$data){
   $locked=Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
   if($locked->payment_status==='refunded')return 'بازپرداخت این سفارش قبلاً ثبت شده است.';
   if($locked->payment_status!=='paid'||$locked->status!=='refund_required')return 'فقط سفارش‌های پرداخت‌شده و نیازمند بازپرداخت قابل ثبت هستند.';
   $locked->update(['payment_status'=>'refunded','refund_ref_id'=>$data['refund_ref_id'],'refund_note'=>$data['refund_note'],'refunded_at'=>now(),'status'=>'cancelled']);
   OrderStatusHistory::create([
    'order_id'=>$locked->id,'admin_user_id'=>auth()->id(),
    'from_status'=>'refund_required','to_status'=>'cancelled','actor_type'=>'admin',
    'note'=>'بازپرداخت با مرجع '.$data['refund_ref_id'].' ثبت شد.',
   ]);
   return null;
  });
  if($error)return back()->withErrors(['refund'=>$error]);
  return back()->with('success','بازپرداخت انجام‌شده در درگاه با شماره مرجع ثبت شد.');
 }
 public function updateOrderStatus(Request $request,Order $order,SmsService $sms,StockReservationService $reservations) {
  $data=$request->validate(['status'=>['required','in:pending,processing,handed_to_shipping,shipped,delivered,cancelled'],'shipping_carrier'=>['nullable','string','max:100'],'tracking_code'=>['nullable','string','max:120']]);
  $error=DB::transaction(function()use($order,$data,$reservations){
   $locked=Order::whereKey($order->id)->lockForUpdate()->first();
   if(in_array($locked->status,['cancelled','refund_required'],true)&&$data['status']!==$locked->status)return 'سفارش لغوشده یا نیازمند بازپرداخت قابل فعال‌سازی مجدد نیست.';
   if($locked->status==='paid_stock_issue'&&!$locked->stock_deducted_at)return 'ابتدا مشکل موجودی را از طریق گزینه تلاش مجدد برای کسر موجودی برطرف کنید.';
   if($locked->payment_status==='paid'&&$data['status']==='cancelled')return 'سفارش پرداخت‌شده را نمی‌توان بدون ثبت بازپرداخت لغو کرد.';
   if(in_array($data['status'],['processing','handed_to_shipping','shipped','delivered'],true)&&($locked->payment_status!=='paid'||!$locked->stock_deducted_at))return 'تا پیش از تأیید پرداخت و کسر موجودی، امکان تغییر این وضعیت وجود ندارد.';
   $allowedTransitions=[
    'pending'=>['pending','processing','cancelled'],
    'processing'=>$locked->shipping_method==='pickup'?['processing','delivered']:['processing','handed_to_shipping'],
    'handed_to_shipping'=>['handed_to_shipping','shipped'],
    'shipped'=>['shipped','delivered'],
    'delivered'=>['delivered'],
   ];
   if(!in_array($data['status'],$allowedTransitions[$locked->status]??[],true))return 'برای ثبت این وضعیت، ابتدا باید مرحله قبلی سفارش تکمیل شود.';
   $previousStatus=$locked->status;
   $changes=['status'=>$data['status']];if($data['status']==='shipped')$changes['shipped_at']=$locked->shipped_at??now();if($data['status']==='delivered')$changes['delivered_at']=$locked->delivered_at??now();if(!empty($data['shipping_carrier']))$changes['shipping_carrier']=$data['shipping_carrier'];if(!empty($data['tracking_code']))$changes['tracking_code']=$data['tracking_code'];if($data['status']==='cancelled'&&$locked->payment_status!=='paid')$reservations->releaseForOrder($locked);$locked->update($changes);
   if($previousStatus!==$data['status']){
    OrderStatusHistory::create([
     'order_id'=>$locked->id,'admin_user_id'=>auth()->id(),
     'from_status'=>$previousStatus,'to_status'=>$data['status'],
     'actor_type'=>'admin','note'=>'وضعیت سفارش از پنل مدیریت تغییر کرد.',
    ]);
   }
   return null;
  });
  if($error)return back()->withErrors(['status'=>$error]);
  if($data['status']==='processing')$sms->sendProcessingUpdateOnce($order->fresh());
  if($data['status']==='handed_to_shipping')$sms->sendShippingHandoffOnce($order->fresh());
  if($data['status']==='shipped')$sms->sendShipmentUpdateOnce($order->fresh());
  if($data['status']==='delivered')$sms->sendDeliveryUpdateOnce($order->fresh());
  return back()->with('success','وضعیت سفارش به‌روزرسانی شد.');
 }
 public function coupons(): View { return view('admin.coupons.index',['coupons'=>\App\Models\Coupon::latest()->paginate(30)]); }
 public function storeCoupon(Request $request) {
  $data=$request->validate(['code'=>['required','string','max:40','regex:/^[A-Za-z0-9_-]+$/','unique:coupons,code'],'type'=>['required','in:fixed,percent'],'value'=>['required','integer','min:1'],'minimum_order_toman'=>['required','integer','min:0','max:1000000000'],'maximum_discount_toman'=>['nullable','integer','min:1','max:1000000000'],'usage_limit'=>['nullable','integer','min:1','max:1000000'],'starts_at'=>['nullable','date'],'expires_at'=>['nullable','date','after_or_equal:starts_at'],'is_active'=>['nullable','boolean']]);
  if($data['type']==='percent'&&$data['value']>100)throw ValidationException::withMessages(['value'=>'درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.']);
  $data['code']=strtoupper($data['code']);$data['is_active']=$request->boolean('is_active');\App\Models\Coupon::create($data);
  return back()->with('success','کد تخفیف ساخته شد.');
 }
 public function toggleCoupon(\App\Models\Coupon $coupon) { $coupon->update(['is_active'=>!$coupon->is_active]);return back()->with('success','وضعیت کد تخفیف تغییر کرد.'); }
 private function uniqueProductSlug(string $name,?Product $product=null,string $brand='',string $sku=''): string {
  $base=Str::slug($name);
  if($base==='')$base=trim(Str::slug($brand).'-'.Str::slug($sku),'-');
  if($base==='')$base='product';
  $slug=$base;$suffix=2;
  while(Product::where('slug',$slug)->when($product,fn($q)=>$q->where('id','!=',$product->id))->exists())$slug=$base.'-'.$suffix++;
  return $slug;
 }
 private function applyProductSeoDefaults(array $data): array {
  $brand=trim((string)($data['brand']??''));
  $name=trim((string)($data['name']??''));
  $storeName=StoreSetting::current()->store_name;
  if(empty($data['image_alt']))$data['image_alt']=Str::limit(trim($name.($brand?' '.$brand:'')),190,'');
  if(empty($data['seo_title'])){
   $title=trim(($brand?$brand.' ':'').$name);
   $data['seo_title']=Str::limit($title.' | خرید آنلاین از '.$storeName,185,'');
  }
  if(empty($data['seo_description'])){
   $source=trim(strip_tags((string)($data['short_description']??'')));
   if($source==='')$source=trim(strip_tags((string)($data['description']??'')));
   if($source==='')$source='خرید '.$name.($brand?' از برند '.$brand:'').' از فروشگاه '.$storeName.'.';
   else $source=($brand?$brand.'؛ ':'').$source;
   $data['seo_description']=Str::limit(Str::squish($source),290,'…');
  }
  return $data;
 }
 private function validatedProduct(Request $request,?Product $product=null): array {
  $validated=$request->validate([
   'category_id'=>['nullable','exists:categories,id'],'name'=>['required','string','max:190'],'brand'=>['nullable','string','max:120'],
   'slug'=>['nullable','string','max:190','regex:/^[a-z0-9-]+$/',Rule::unique('products','slug')->ignore($product?->id)],
   'sku'=>['nullable','string','max:100',Rule::unique('products','sku')->ignore($product?->id)],
   'short_description'=>['nullable','string','max:500'],'description'=>['nullable','string'],'image_alt'=>['nullable','string','max:190'],
   'price'=>['nullable','integer','min:0'],'compare_price'=>['nullable','integer','min:0'],
   'stock'=>['nullable','integer','min:0'],
   'variants_present'=>['nullable','boolean'],'variants'=>['nullable','array','max:100'],
   'variants.*.id'=>['nullable','integer','exists:product_variants,id'],
   'variants.*.name'=>['required','string','max:190'],'variants.*.attributes_text'=>['nullable','string','max:500'],
   'variants.*.measurement_value'=>['nullable','numeric','gt:0','max:1000000'],'variants.*.measurement_unit'=>['nullable','in:ml,g,mg'],'variants.*.sku'=>['nullable','string','max:100'],'variants.*.price'=>['nullable','integer','min:0'],
   'variants.*.compare_price'=>['nullable','integer','min:0'],'variants.*.stock'=>['required','integer','min:0'],
   'variants.*.is_active'=>['nullable','boolean'],'image'=>['nullable','image','mimes:jpg,jpeg,png,webp,avif','max:5120'],'gallery_images'=>['nullable','array','max:8'],'gallery_images.*'=>['image','mimes:jpg,jpeg,png,webp,avif','max:5120'],'remove_gallery'=>['nullable','array'],'remove_gallery.*'=>['integer','min:0'],'remove_image'=>['nullable','boolean'],'remove_model_3d'=>['nullable','boolean'],'model_3d'=>['nullable','file','max:20480',function($attribute,$file,$fail){
    $path=$file->getRealPath();$handle=$path?@fopen($path,'rb'):false;
    if(!$handle){$fail('فایل مدل سه‌بعدی قابل خواندن نیست.');return;}
    $header=fread($handle,20);fclose($handle);
    if(strlen($header)!==20||substr($header,0,4)!=='glTF'){$fail('فایل باید یک مدل معتبر GLB نسخه ۲ باشد.');return;}
    $version=unpack('V',substr($header,4,4))[1];$length=unpack('V',substr($header,8,4))[1];$chunkLength=unpack('V',substr($header,12,4))[1];
    if($version!==2||$length!==$file->getSize()||substr($header,16,4)!=='JSON'||$chunkLength<2||$chunkLength%4!==0||20+$chunkLength>$file->getSize()){$fail('ساختار فایل GLB معتبر نیست.');return;}
    $handle=fopen($path,'rb');fseek($handle,20);$json=fread($handle,$chunkLength);$document=json_decode($json,true);
    if(!is_array($document)||($document['asset']['version']??null)!=='2.0'){$fail('مدل سه‌بعدی باید با استاندارد glTF 2.0 سازگار باشد.');fclose($handle);return;}
    if((isset($document['buffers'])&&!is_array($document['buffers']))||(isset($document['images'])&&!is_array($document['images']))){$fail('ساختار منابع مدل سه‌بعدی معتبر نیست.');fclose($handle);return;}
    foreach(array_merge($document['buffers']??[],$document['images']??[]) as $resource){
     if(!is_array($resource)||(isset($resource['uri'])&&!str_starts_with($resource['uri'],'data:'))){$fail('مدل سه‌بعدی نباید به فایل‌های خارجی وابسته باشد.');fclose($handle);return;}
    }
    $hasBinaryChunk=false;$binaryLength=0;
    if(20+$chunkLength<$file->getSize()){
     fseek($handle,20+$chunkLength);$chunkHeader=fread($handle,8);
     if(strlen($chunkHeader)!==8||substr($chunkHeader,4,4)!=="BIN\0"){$fail('بخش داده مدل GLB معتبر نیست.');fclose($handle);return;}
     $binaryLength=unpack('V',substr($chunkHeader,0,4))[1];
     if($binaryLength%4!==0||20+$chunkLength+8+$binaryLength!==$file->getSize()){$fail('طول بخش داده مدل GLB معتبر نیست.');fclose($handle);return;}
     $hasBinaryChunk=true;
    }
    fclose($handle);
    $buffer=$document['buffers'][0]??null;
    if($buffer&&empty($buffer['uri'])&&(!isset($buffer['byteLength'])||!$hasBinaryChunk||(int)$buffer['byteLength']>$binaryLength||$binaryLength-(int)$buffer['byteLength']>3))$fail('داده هندسی مدل GLB ناقص است.');
    if(!$buffer&&$hasBinaryChunk)$fail('ساختار بخش داده مدل GLB با فایل سازگار نیست.');
   }],
   'is_active'=>['nullable','boolean'],'is_featured'=>['nullable','boolean'],
   'seo_title'=>['nullable','string','max:190'],'seo_description'=>['nullable','string','max:300'],'canonical_url'=>['nullable','url','max:500']
  ])+['is_active'=>$request->boolean('is_active'),'is_featured'=>$request->boolean('is_featured')];
  foreach($validated['variants']??[] as $index=>$variant){
   $hasValue=isset($variant['measurement_value'])&&$variant['measurement_value']!=='';
   $hasUnit=!empty($variant['measurement_unit']);
   if($hasValue!==$hasUnit)throw ValidationException::withMessages(["variants.$index.measurement_unit"=>'برای ثبت مقدار، واحد اندازه‌گیری را هم انتخاب کن؛ یا هر دو فیلد را خالی بگذار.']);
  }
  if(empty($validated['variants'])&&!empty($validated['compare_price'])&&(!isset($validated['price'])||(int)$validated['compare_price']<=(int)$validated['price']))throw ValidationException::withMessages(['compare_price'=>'قیمت قبل از تخفیف باید از قیمت فروش بیشتر باشد.']);
  return $validated;
 }
}