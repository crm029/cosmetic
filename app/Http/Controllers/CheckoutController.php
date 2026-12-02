<?php
namespace App\Http\Controllers;
use App\Models\Order;
use App\Models\IntegrationSetting;
use App\Models\OrderStatusHistory;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Services\ZarinpalService;
use App\Services\StockReservationService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
class CheckoutController extends Controller {
 private function parseCartKey(string|int $key): array { $parts=explode(':',(string)$key,2);return [(int)$parts[0],isset($parts[1])?(int)$parts[1]:0]; }
 private function reserved(int $productId,?int $variantId): int {
  $query=DB::table('stock_reservations')->where('product_id',$productId)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now());
  $variantId?$query->where('product_variant_id',$variantId):$query->whereNull('product_variant_id');
  return (int)$query->sum('quantity');
 }
 public function index(Request $request): View|RedirectResponse {
  $cart=$request->session()->get('cart',[]);if(empty($cart))return redirect()->route('cart.index');
  if(!is_array($cart)||count($cart)>50)return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید معتبر نیست؛ لطفاً دوباره محصولات را انتخاب کنید.']);
  $lines=[];$subtotal=0;$validCart=[];$removedUnavailable=false;
  foreach($cart as $key=>$quantity){
   [$productId,$variantId]=$this->parseCartKey($key);$product=Product::with('variants')->find($productId);
   if(!$product||!$product->is_active){$removedUnavailable=true;continue;}
   $variant=$variantId?ProductVariant::where('product_id',$productId)->where('is_active',true)->find($variantId):null;
   if(($variantId&&!$variant)||($product->variants->isNotEmpty()&&!$variant)){$removedUnavailable=true;continue;}
   $price=$variant?$variant->price:$product->price;
   if($price===null){$removedUnavailable=true;continue;}
   $qty=(int)$quantity;$stock=$variant?(int)$variant->stock:(int)$product->stock;
   if($qty<1||$qty>20)return redirect()->route('cart.index')->withErrors(['cart'=>'تعداد انتخاب‌شده برای '.$product->name.' معتبر نیست.']);
   if($qty>$stock-$this->reserved($productId,$variant?->id))return redirect()->route('cart.index')->withErrors(['cart'=>'موجودی آزاد '.$product->name.' برای تنوع انتخاب‌شده کافی نیست.']);
   $validCart[$key]=$qty;$line=$price*$qty;$subtotal+=$line;
   $lines[]=['product'=>$product,'variant'=>$variant,'quantity'=>$qty,'unit_price'=>$price,'line_total'=>$line];
  }
  if($validCart!==$cart)$request->session()->put('cart',$validCart);
  if($removedUnavailable)return redirect()->route('cart.index')->withErrors(['cart'=>'محصول یا تنوع ناموجود از سبد خرید حذف شد. لطفاً سبد را بررسی کنید.']);
  if(empty($validCart))return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید خالی است یا محصولات آن دیگر در دسترس نیستند.']);
  $settings=StoreSetting::current();$fee=$settings->shipping_fee_toman;$threshold=$settings->free_shipping_threshold_toman;
  $requestedShippingMethod=$request->query('shipping_method',$request->session()->getOldInput('shipping_method','post'));$shippingMethod=$requestedShippingMethod==='pickup'?'pickup':'post';
  $shipping=$shippingMethod==='pickup'?0:(($threshold>0&&$subtotal>=$threshold)?0:$fee);
  $coupon=\App\Models\Coupon::where('code',$request->session()->get('coupon_code'))->first();
  $discount=$coupon&&$coupon->isAvailable()?$coupon->discountFor($subtotal):0;$total=max(0,$subtotal+$shipping-$discount);
  return view('checkout.index',compact('lines','subtotal','shipping','total','coupon','discount','shippingMethod','settings'));
 }
 public function store(Request $request,ZarinpalService $gateway,StockReservationService $reservations): RedirectResponse {
  $data=$request->validate(['customer_name'=>['required','string','max:120'],'mobile'=>['required','regex:/^09[0-9]{9}$/'],'email'=>['nullable','email','max:190'],'shipping_address'=>['required','string','min:10','max:1500'],'notes'=>['nullable','string','max:1000'],'shipping_method'=>['sometimes','in:post,pickup']]);
  $data['shipping_method']=$data['shipping_method']??'post';$cart=$request->session()->get('cart',[]);
  if(!$cart)return redirect()->route('cart.index');
  if(!is_array($cart)||count($cart)>50)return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید معتبر نیست.']);
  foreach($cart as $quantity)if(!is_numeric($quantity)||(int)$quantity<1||(int)$quantity>20)return redirect()->route('cart.index')->withErrors(['cart'=>'تعداد هر تنوع باید بین ۱ تا ۲۰ عدد باشد.']);
  if(!IntegrationSetting::current()->zarinpal_enabled)return redirect()->route('checkout.index')->withErrors(['checkout'=>'درگاه پرداخت آنلاین در حال حاضر غیرفعال است.']);
  $order=null;$couponCode=$request->session()->get('coupon_code');
  try {
   $order=DB::transaction(function()use($cart,$data,$reservations,$couponCode){
    $parsed=[];$productIds=[];
    foreach($cart as $key=>$qty){[$pid,$vid]=$this->parseCartKey($key);$parsed[]=['product_id'=>$pid,'variant_id'=>$vid?:null,'quantity'=>(int)$qty];$productIds[]=$pid;}
    $products=Product::whereIn('id',array_unique($productIds))->where('is_active',true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    if($products->count()!==count(array_unique($productIds)))throw new RuntimeException('یکی از محصولات دیگر در دسترس نیست.');
    $variantIds=collect($parsed)->pluck('variant_id')->filter()->unique()->sort()->values();
    $variants=ProductVariant::whereIn('id',$variantIds)->where('is_active',true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    $subtotal=0;$orderLines=[];
    foreach($parsed as $line){
     $p=$products->get($line['product_id']);$v=$line['variant_id']?$variants->get($line['variant_id']):null;
     if($line['variant_id']&&!$v)throw new RuntimeException('یکی از تنوع‌های انتخاب‌شده دیگر فعال نیست.');
     if(!$v&&$p->variants()->exists())throw new RuntimeException('لطفاً تنوع محصول '.$p->name.' را انتخاب کنید.');
     $price=$v?$v->price:$p->price;if($price===null)throw new RuntimeException('قیمت '.$p->name.' نیازمند استعلام است و امکان پرداخت آنلاین ندارد.');
     $stock=$v?(int)$v->stock:(int)$p->stock;$reserved=$this->reserved($p->id,$v?->id);
     if($stock-$reserved<$line['quantity'])throw new RuntimeException('موجودی آزاد '.$p->name.' برای تنوع انتخاب‌شده کافی نیست.');
     $subtotal+=$price*$line['quantity'];$orderLines[]=['product'=>$p,'variant'=>$v,'quantity'=>$line['quantity'],'price'=>$price];
    }
    $settings=StoreSetting::current();$fee=$settings->shipping_fee_toman;$threshold=$settings->free_shipping_threshold_toman;
    $shipping=$data['shipping_method']==='pickup'?0:(($threshold>0&&$subtotal>=$threshold)?0:$fee);
    $coupon=null;$discount=0;
    if($couponCode){$coupon=\App\Models\Coupon::where('code',$couponCode)->lockForUpdate()->first();if(!$coupon||!$coupon->isAvailable())throw new RuntimeException('کد تخفیف دیگر معتبر نیست؛ لطفاً آن را دوباره بررسی کنید.');$discount=$coupon->discountFor($subtotal);if($discount<1)throw new RuntimeException('حداقل مبلغ خرید برای استفاده از کد تخفیف فراهم نیست.');$coupon->increment('used_count');}
    $total=max(0,$subtotal+$shipping-$discount);
    $created=Order::create(['user_id'=>auth()->check()&&!auth()->user()->is_admin?auth()->id():null,'coupon_id'=>$coupon?->id,'coupon_code'=>$coupon?->code,'discount_amount'=>$discount,'shipping_method'=>$data['shipping_method'],'order_number'=>'CS-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),'customer_name'=>$data['customer_name'],'mobile'=>$data['mobile'],'email'=>$data['email']??null,'shipping_address'=>$data['shipping_address'],'subtotal'=>$subtotal,'shipping_amount'=>$shipping,'total'=>$total,'status'=>'pending','payment_status'=>'unpaid','notes'=>$data['notes']??null]);
    foreach($orderLines as $line){$p=$line['product'];$v=$line['variant'];OrderItem::create(['order_id'=>$created->id,'product_id'=>$p->id,'product_variant_id'=>$v?->id,'product_name'=>$p->name,'variant_name'=>$v?->name,'variant_sku'=>$v?->sku,'variant_attributes'=>$v?->attributes,'unit_price'=>$line['price'],'quantity'=>$line['quantity'],'line_total'=>$line['price']*$line['quantity']]);}
    OrderStatusHistory::create(['order_id'=>$created->id,'from_status'=>null,'to_status'=>'pending','actor_type'=>'customer','note'=>'سفارش توسط مشتری ثبت شد.']);
    $reservations->reserveForOrder($created);return $created;
   });
   $request->session()->forget('coupon_code');return redirect()->away($gateway->requestPayment($order));
  } catch(RuntimeException $e){$suffix=$order?' شماره سفارش: '.$order->order_number:'';return redirect()->route('checkout.index')->withErrors(['checkout'=>$e->getMessage().$suffix]);}
  catch(\Throwable $e){report($e);$suffix=$order?' شماره سفارش شما '.$order->order_number.' است؛ برای پرداخت مجدد از صفحه پیگیری سفارش استفاده کنید.':'';return redirect()->route('checkout.index')->withErrors(['checkout'=>'ارتباط با درگاه یا ثبت سفارش با خطا روبه‌رو شد. لطفاً دوباره تلاش کنید.'.$suffix]);}
 }
}