<?php
namespace App\Http\Controllers;
use App\Models\Order;
use App\Models\BusinessUnit;
use App\Models\AdminAuditLog;
use App\Models\DeliveryOption;
use App\Models\IntegrationSetting;
use App\Models\OrderStatusHistory;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Services\ZarinpalService;
use App\Services\StockReservationService;
use App\Services\UnitInventoryService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use RuntimeException;
class CheckoutController extends Controller {
 private function generateOrderNumber(): string {
  for ($attempt = 0; $attempt < 50; $attempt++) {
   $number = (string) random_int(10000000, 99999999);
   if (!Order::where('order_number', $number)->exists()) return $number;
  }
  throw new RuntimeException('ساخت شماره سفارش یکتا ممکن نشد؛ لطفاً دوباره تلاش کنید.');
 }
 private function parseCartKey(string|int $key): array { $parts=explode(':',(string)$key,2);return [(int)$parts[0],isset($parts[1])?(int)$parts[1]:0]; }
 private function cartContainsUnitManagedItems(array $cart): bool {
  if (!$cart) return false;
  $productIds = [];
  foreach (array_keys($cart) as $key) {
   [$productId] = $this->parseCartKey($key);
   if ($productId > 0) $productIds[] = $productId;
  }
  if (!$productIds) return false;
  $managed = DB::table('business_unit_stocks')
   ->whereIn('product_id', array_unique($productIds))
   ->get(['product_id', 'product_variant_id'])
   ->mapWithKeys(fn ($row) => [$row->product_id.':'.($row->product_variant_id ?: 0) => true]);
  foreach ($cart as $key => $quantity) {
   [$productId, $variantId] = $this->parseCartKey($key);
   if ($managed->has($productId.':'.($variantId ?: 0))) return true;
  }
  return false;
 }
 private function reserved(int $productId,?int $variantId): int {
  $query=DB::table('stock_reservations')->where('product_id',$productId)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now());
  $variantId?$query->where('product_variant_id',$variantId):$query->whereNull('product_variant_id');
  return (int)$query->sum('quantity');
 }
 private function paymentFailure(Order $order,string $message): Response {
  $order=$order->fresh();
  return response()->view('payment.result',[
   'order'=>$order,
   'resultStatus'=>'error',
   'resultMessage'=>$message,
   'referenceId'=>null,
   'receiptUrl'=>URL::temporarySignedRoute('orders.receipt',now()->addDay(),['order'=>$order->order_number]),
   'retryUrl'=>URL::temporarySignedRoute('orders.guest-retry',now()->addDay(),['order'=>$order->order_number]),
   'seoTitle'=>'نتیجه پرداخت | طاها کازمتیک',
   'seoDescription'=>'مشاهده نتیجه پرداخت و تلاش مجدد برای سفارش در طاها کازمتیک.',
   'noIndex'=>true,
   'canonicalUrl'=>route('checkout.index'),
   'socialImage'=>null,
  ]);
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
   $qty=(int)$quantity;$available=app(UnitInventoryService::class)->availableAcrossUnits($product,$variant);
   if($qty<1||$qty>20)return redirect()->route('cart.index')->withErrors(['cart'=>'تعداد انتخاب‌شده برای '.$product->name.' معتبر نیست.']);
   if($qty>$available)return redirect()->route('cart.index')->withErrors(['cart'=>'موجودی آزاد '.$product->name.' برای تنوع انتخاب‌شده کافی نیست.']);
   $validCart[$key]=$qty;$line=$price*$qty;$subtotal+=$line;
   $lines[]=['product'=>$product,'variant'=>$variant,'quantity'=>$qty,'unit_price'=>$price,'line_total'=>$line];
  }
  if($validCart!==$cart)$request->session()->put('cart',$validCart);
  if($removedUnavailable)return redirect()->route('cart.index')->withErrors(['cart'=>'محصول یا تنوع ناموجود از سبد خرید حذف شد. لطفاً سبد را بررسی کنید.']);
  if(empty($validCart))return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید خالی است یا محصولات آن دیگر در دسترس نیستند.']);
  $settings=StoreSetting::current();
  $deliveryOptions=DeliveryOption::where('is_active',true)->orderBy('sort_order')->orderBy('id')->get();
  $shippingOptions=$deliveryOptions->where('type','shipping')->values();
  $pickupBranches=$deliveryOptions->where('type','pickup')->values();
  $businessUnits=BusinessUnit::where('is_active',true)->orderBy('fulfillment_priority')->orderBy('id')->get();\n  $requiresPickupUnit=$this->cartContainsUnitManagedItems($cart);
  if($deliveryOptions->isEmpty())return redirect()->route('cart.index')->withErrors(['checkout'=>'در حال حاضر روش دریافت فعالی برای سفارش‌ها تعریف نشده است.']);
  $cardTransferCheckout=$request->session()->get('card_transfer_checkout',[]);
  $requestedOptionId=$request->query('delivery_option_id',$request->session()->getOldInput('delivery_option_id',$request->session()->get('checkout_delivery_option_id',$cardTransferCheckout['delivery_option_id']??null)));
  $selectedDeliveryOption=$deliveryOptions->firstWhere('id',(int)$requestedOptionId)
   ?? $shippingOptions->first()
   ?? $pickupBranches->first();
  $shipping=($selectedDeliveryOption->type==='shipping'&&$settings->free_shipping_threshold_toman>0&&$subtotal>=$settings->free_shipping_threshold_toman)?0:(int)$selectedDeliveryOption->price_toman;
  $coupon=\App\Models\Coupon::where('code',$request->session()->get('coupon_code'))->first();
  $discount=$coupon&&$coupon->isAvailable()?$coupon->discountFor($subtotal):0;$total=max(0,$subtotal+$shipping-$discount);
  $integrationSettings=IntegrationSetting::current();
  return view('checkout.index',compact('lines','subtotal','shipping','total','coupon','discount','settings','deliveryOptions','shippingOptions','pickupBranches','businessUnits','requiresPickupUnit','selectedDeliveryOption','integrationSettings','cardTransferCheckout'));
 }

 private function cardDestinationOptions(IntegrationSetting $integration): array {
  $cards=[];
  $definitions=[
   'card1'=>['label'=>'کارت اول','holder'=>$integration->card_to_card_holder,'number'=>$integration->card_to_card_number,'iban'=>$integration->card_to_card_iban],
   'card2'=>['label'=>'کارت دوم','holder'=>$integration->card_to_card2_holder,'number'=>$integration->card_to_card2_number,'iban'=>$integration->card_to_card2_iban],
  ];
  foreach($definitions as $key=>$card){
   $number=(string)($card['number']??'');
   if(!filled($card['holder'])||preg_match('/^[0-9 -]{16,24}$/',$number)!==1)continue;
   $digits=preg_replace('/\D+/','',$number);
   $cards[$key]=[
    'key'=>$key,
    'label'=>$card['label'],
    'holder'=>$card['holder'],
    'number'=>implode(' - ',str_split($digits,4)),
    'digits'=>$digits,
    'iban'=>$card['iban']??null,
   ];
  }
  return $cards;
 }

 public function cardTransferReview(Request $request): View|RedirectResponse {
  $checkout=$request->session()->get('card_transfer_checkout');
  if(!is_array($checkout)||empty($checkout['customer_name'])||empty($checkout['mobile'])||empty($checkout['delivery_option_id'])){
   return redirect()->route('checkout.index')->withErrors(['checkout'=>'اطلاعات سفارش برای ادامه پرداخت پیدا نشد. لطفاً سفارش را دوباره نهایی کنید.']);
  }

  $integration=IntegrationSetting::current();
  $cards=$integration->card_to_card_enabled?$this->cardDestinationOptions($integration):[];
  if(empty($cards)){
   $request->session()->forget('card_transfer_checkout');
   return redirect()->route('checkout.index')->withErrors(['checkout'=>'روش کارت‌به‌کارت یا اطلاعات کارت مقصد در حال حاضر فعال نیست.']);
  }

  $cart=$request->session()->get('cart',[]);
  if(!is_array($cart)||empty($cart)||count($cart)>50){
   return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید معتبر نیست یا خالی شده است.']);
  }

  $subtotal=0;$validCart=[];$removedUnavailable=false;
  foreach($cart as $key=>$quantity){
   [$productId,$variantId]=$this->parseCartKey($key);
   $product=Product::with('variants')->find($productId);
   if(!$product||!$product->is_active){$removedUnavailable=true;continue;}
   $variant=$variantId?ProductVariant::where('product_id',$productId)->where('is_active',true)->find($variantId):null;
   if(($variantId&&!$variant)||($product->variants->isNotEmpty()&&!$variant)){$removedUnavailable=true;continue;}
   $price=$variant?$variant->price:$product->price;
   if($price===null){$removedUnavailable=true;continue;}
   $qty=(int)$quantity;$available=app(UnitInventoryService::class)->availableAcrossUnits($product,$variant);
   if($qty<1||$qty>20)return redirect()->route('cart.index')->withErrors(['cart'=>'تعداد انتخاب‌شده برای '.$product->name.' معتبر نیست.']);
   if($qty>$available)return redirect()->route('cart.index')->withErrors(['cart'=>'موجودی آزاد '.$product->name.' برای تنوع انتخاب‌شده کافی نیست.']);
   $validCart[$key]=$qty;
   $subtotal+=$price*$qty;
  }
  if($removedUnavailable||$validCart!==$cart){
   $request->session()->put('cart',$validCart);
   $request->session()->forget('card_transfer_checkout');
   return redirect()->route('cart.index')->withErrors(['cart'=>'یکی از محصولات یا تنوع‌های سبد دیگر در دسترس نیست. لطفاً سبد خرید را بررسی کنید.']);
  }
  if(empty($validCart))return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید خالی است.']);

  $deliveryOption=DeliveryOption::whereKey($checkout['delivery_option_id'])->where('is_active',true)->first();
  if(!$deliveryOption){
   $request->session()->forget('card_transfer_checkout');
   return redirect()->route('checkout.index')->withErrors(['delivery_option_id'=>'روش دریافت انتخاب‌شده دیگر فعال نیست؛ لطفاً دوباره انتخاب کنید.']);
  }

  $settings=StoreSetting::current();
  $shipping=($deliveryOption->type==='shipping'&&$settings->free_shipping_threshold_toman>0&&$subtotal>=$settings->free_shipping_threshold_toman)?0:(int)$deliveryOption->price_toman;
  $coupon=\App\Models\Coupon::where('code',$request->session()->get('coupon_code'))->first();
  $discount=$coupon&&$coupon->isAvailable()?$coupon->discountFor($subtotal):0;
  $total=max(0,$subtotal+$shipping-$discount);

  return view('checkout.card-transfer',[
   'checkout'=>$checkout,
   'deliveryOption'=>$deliveryOption,
   'cards'=>$cards,
   'subtotal'=>$subtotal,
   'shipping'=>$shipping,
   'discount'=>$discount,
   'total'=>$total,
   'seoTitle'=>'تأیید اطلاعات و پرداخت | طاها کازمتیک',
   'seoDescription'=>'مرور اطلاعات سفارش، انتخاب کارت مقصد و بارگذاری رسید پرداخت در طاها کازمتیک.',
   'noIndex'=>true,
   'canonicalUrl'=>route('checkout.index'),
   'socialImage'=>null,
  ]);
 }

 public function completeCardTransfer(Request $request, StockReservationService $reservations): RedirectResponse {
  $validated=$request->validate([
   'destination_card'=>['required','in:card1,card2'],
   'receipt'=>['required','file','image','mimes:jpg,jpeg,png,webp','max:5120'],
  ]);

  $data=$request->session()->get('card_transfer_checkout');
  if(!is_array($data)||empty($data['customer_name'])||empty($data['mobile'])){
   return redirect()->route('checkout.index')->withErrors(['checkout'=>'اطلاعات تأیید سفارش منقضی شده است. لطفاً دوباره سفارش را نهایی کنید.']);
  }

  $integration=IntegrationSetting::current();
  if(!$integration->card_to_card_enabled){
   return redirect()->route('checkout.index')->withErrors(['checkout'=>'پرداخت کارت‌به‌کارت در حال حاضر غیرفعال است.']);
  }
  $cards=$this->cardDestinationOptions($integration);
  $destination=$cards[$validated['destination_card']]??null;
  if(!$destination){
   return redirect()->route('checkout.card-transfer')->withErrors(['destination_card'=>'کارت مقصد انتخاب‌شده دیگر فعال نیست.']);
  }

  $cart=$request->session()->get('cart',[]);
  if(!is_array($cart)||empty($cart)||count($cart)>50){
   return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید معتبر نیست یا خالی شده است.']);
  }
  foreach($cart as $quantity){
   if(!is_numeric($quantity)||(int)$quantity<1||(int)$quantity>20){
    return redirect()->route('cart.index')->withErrors(['cart'=>'تعداد هر تنوع باید بین ۱ تا ۲۰ عدد باشد.']);
   }
  }

  $deliveryOption=DeliveryOption::whereKey($data['delivery_option_id']??null)->where('is_active',true)->first();
  if(!$deliveryOption){
   $request->session()->forget('card_transfer_checkout');
   return redirect()->route('checkout.index')->withErrors(['delivery_option_id'=>'روش دریافت انتخاب‌شده دیگر فعال نیست؛ لطفاً دوباره انتخاب کنید.']);
  }

  $pickupBusinessUnitId = null;
  if ($deliveryOption->type === 'pickup' && $this->cartContainsUnitManagedItems($request->session()->get('cart', []))) {
   $pickupBusinessUnitId = (int) ($data['pickup_business_unit_id'] ?? 0);
   if (!$pickupBusinessUnitId || !BusinessUnit::where('is_active', true)->whereKey($pickupBusinessUnitId)->exists()) {
    return redirect()->route('checkout.index')->withErrors(['pickup_business_unit_id' => 'شعبه تحویل حضوری معتبر نیست؛ لطفاً دوباره انتخاب کنید.']);
   }
  }

  $file=$validated['receipt'];
  $extension=strtolower($file->guessExtension()?:$file->getClientOriginalExtension());
  $receiptPath=$file->storeAs('payment-receipts/pending',Str::uuid()->toString().'.'.$extension,'local');
  if(!$receiptPath){
   return redirect()->route('checkout.card-transfer')->withErrors(['receipt'=>'بارگذاری رسید انجام نشد. لطفاً دوباره تلاش کنید.']);
  }

  $couponCode=$request->session()->get('coupon_code');
  try {
   $order=DB::transaction(function()use($request,$cart,$data,$reservations,$couponCode,$deliveryOption,$receiptPath,$destination,$pickupBusinessUnitId){
    $parsed=[];$productIds=[];
    foreach($cart as $key=>$qty){
     [$pid,$vid]=$this->parseCartKey($key);
     $parsed[]=['product_id'=>$pid,'variant_id'=>$vid?:null,'quantity'=>(int)$qty];
     $productIds[]=$pid;
    }

    $products=Product::whereIn('id',array_unique($productIds))->where('is_active',true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    if($products->count()!==count(array_unique($productIds)))throw new RuntimeException('یکی از محصولات دیگر در دسترس نیست.');

    $variantIds=collect($parsed)->pluck('variant_id')->filter()->unique()->sort()->values();
    $variants=ProductVariant::whereIn('id',$variantIds)->where('is_active',true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    $subtotal=0;$orderLines=[];

    foreach($parsed as $line){
     $product=$products->get($line['product_id']);
     $variant=$line['variant_id']?$variants->get($line['variant_id']):null;
     if($line['variant_id']&&!$variant)throw new RuntimeException('یکی از تنوع‌های انتخاب‌شده دیگر فعال نیست.');
     if(!$variant&&$product->variants()->exists())throw new RuntimeException('لطفاً تنوع محصول '.$product->name.' را انتخاب کنید.');
     $price=$variant?$variant->price:$product->price;
     if($price===null)throw new RuntimeException('قیمت '.$product->name.' نیازمند استعلام است و امکان پرداخت وجود ندارد.');
     $available=app(UnitInventoryService::class)->availableAcrossUnits($product,$variant);
     if($available<$line['quantity'])throw new RuntimeException('موجودی آزاد '.$product->name.' برای تنوع انتخاب‌شده کافی نیست.');
     $subtotal+=$price*$line['quantity'];
     $orderLines[]=['product'=>$product,'variant'=>$variant,'quantity'=>$line['quantity'],'price'=>$price];
    }

    $settings=StoreSetting::current();
    $lockedDeliveryOption=DeliveryOption::whereKey($deliveryOption->id)->where('is_active',true)->lockForUpdate()->first();
    if(!$lockedDeliveryOption)throw new RuntimeException('روش دریافت انتخاب‌شده دیگر در دسترس نیست؛ لطفاً دوباره انتخاب کنید.');

    $shipping=($lockedDeliveryOption->type==='shipping'&&$settings->free_shipping_threshold_toman>0&&$subtotal>=$settings->free_shipping_threshold_toman)?0:(int)$lockedDeliveryOption->price_toman;
    $coupon=null;$discount=0;
    if($couponCode){
     $coupon=\App\Models\Coupon::where('code',$couponCode)->lockForUpdate()->first();
     if(!$coupon||!$coupon->isAvailable())throw new RuntimeException('کد تخفیف دیگر معتبر نیست؛ لطفاً آن را دوباره بررسی کنید.');
     $discount=$coupon->discountFor($subtotal);
     if($discount<1)throw new RuntimeException('حداقل مبلغ خرید برای استفاده از کد تخفیف فراهم نیست.');
     $coupon->increment('used_count');
    }

    $total=max(0,$subtotal+$shipping-$discount);
    $created=Order::create([
     'user_id'=>auth()->check()&&!auth()->user()->isStaffAccount()?auth()->id():null,
     'coupon_id'=>$coupon?->id,
     'coupon_code'=>$coupon?->code,
     'discount_amount'=>$discount,
     'shipping_method'=>$lockedDeliveryOption->type,
     'delivery_option_id'=>$lockedDeliveryOption->id,
     'pickup_business_unit_id'=>$pickupBusinessUnitId,
     'delivery_option_name'=>$lockedDeliveryOption->name,
     'delivery_option_description'=>$lockedDeliveryOption->description,
     'order_number'=>$this->generateOrderNumber(),
     'customer_name'=>$data['customer_name'],
     'recipient_name'=>$data['recipient_name']??$data['customer_name'],
     'mobile'=>$data['mobile'],
     'recipient_mobile'=>$data['recipient_mobile']??$data['mobile'],
     'recipient_is_customer'=>(bool)($data['recipient_is_customer']??false),
     'email'=>$data['email']??null,
     'shipping_address'=>$data['shipping_address']??'',
     'postal_code'=>$data['postal_code']??null,
     'subtotal'=>$subtotal,
     'shipping_amount'=>$shipping,
     'total'=>$total,
     'status'=>'pending',
     'payment_status'=>'unpaid',
     'payment_method'=>'card_to_card',
     'payment_channel'=>'online',
     'card_to_card_destination'=>$destination['key'],
     'card_to_card_destination_holder'=>$destination['holder'],
     'card_to_card_destination_number'=>$destination['digits'],
     'card_to_card_destination_iban'=>$destination['iban'],
     'receipt_path'=>$receiptPath,
     'receipt_status'=>'pending',
     'notes'=>$data['notes']??null,
    ]);

    foreach($orderLines as $line){
     $product=$line['product'];$variant=$line['variant'];
     OrderItem::create([
      'order_id'=>$created->id,
      'product_id'=>$product->id,
      'product_variant_id'=>$variant?->id,
      'product_name'=>$product->name,
      'variant_name'=>$variant?->name,
      'variant_sku'=>$variant?->sku,
      'variant_attributes'=>$variant?->attributes,
      'unit_price'=>$line['price'],
      'quantity'=>$line['quantity'],
      'line_total'=>$line['price']*$line['quantity'],
     ]);
    }

    OrderStatusHistory::create([
     'order_id'=>$created->id,
     'from_status'=>null,
     'to_status'=>'pending',
     'actor_type'=>'customer',
     'note'=>'سفارش پس از بارگذاری رسید کارت‌به‌کارت ثبت شد.',
    ]);

    $reservations->reserveForOrder($created);

    AdminAuditLog::create([
     'user_id'=>$created->user_id,
     'source'=>'web',
     'action'=>'payment_receipt.uploaded',
     'subject_type'=>Order::class,
     'subject_id'=>$created->id,
     'metadata'=>[
      'order_number'=>$created->order_number,
      'destination_card'=>$destination['key'],
      'destination_last_four'=>substr($destination['digits'],-4),
     ],
     'ip_address'=>$request->ip(),
    ]);

    return $created;
   });

   $request->session()->forget(['cart','coupon_code','card_transfer_checkout']);
   $receiptUrl=URL::temporarySignedRoute('orders.receipt',now()->addDays(3),['order'=>$order->order_number]);

   return redirect($receiptUrl)->with('success','رسید دریافت شد و سفارش شما برای بررسی پرداخت ثبت گردید.');
  }catch(RuntimeException $exception){
   Storage::disk('local')->delete($receiptPath);
   return redirect()->route('checkout.card-transfer')->withErrors(['checkout'=>$exception->getMessage()]);
  }catch(\Throwable $exception){
   Storage::disk('local')->delete($receiptPath);
   report($exception);
   return redirect()->route('checkout.card-transfer')->withErrors(['checkout'=>'ثبت سفارش با خطا روبه‌رو شد. رسید ذخیره نشد؛ لطفاً دوباره تلاش کنید.']);
  }
 }

 public function store(Request $request,ZarinpalService $gateway,StockReservationService $reservations): Response {
  $data=$request->validate([
   'customer_name'=>['required','string','max:120'],
   'mobile'=>['required','regex:/^09[0-9]{9}$/'],
   'recipient_name'=>['nullable','string','max:120'],
   'recipient_mobile'=>['nullable','regex:/^09[0-9]{9}$/'],
   'email'=>['nullable','email','max:190'],
   'delivery_option_id'=>['required','integer','exists:delivery_options,id'],
   'pickup_business_unit_id'=>['nullable','integer','exists:business_units,id'],
   'notes'=>['nullable','string','max:1000'],
  ]);
  $recipientIsCustomer=$request->boolean('recipient_is_customer');
  if($recipientIsCustomer){
   $data['recipient_name']=$data['customer_name'];
   $data['recipient_mobile']=$data['mobile'];
  }elseif(blank($data['recipient_name']??null)||blank($data['recipient_mobile']??null)){
   return redirect()->route('checkout.index')->withErrors(['recipient_name'=>'نام و شماره موبایل گیرنده را وارد کنید یا گزینه «گیرنده سفارش خودم هستم» را فعال کنید.'])->withInput();
  }
  $data['recipient_is_customer']=$recipientIsCustomer;
  $deliveryOption=DeliveryOption::whereKey($data['delivery_option_id'])->where('is_active',true)->first();
  if(!$deliveryOption)return redirect()->route('checkout.index')->withErrors(['delivery_option_id'=>'روش دریافت انتخاب‌شده دیگر فعال نیست؛ لطفاً روش دیگری انتخاب کنید.'])->withInput();
  $pickupBusinessUnitId=null;
  if($deliveryOption->type==='pickup' && $this->cartContainsUnitManagedItems($request->session()->get('cart',[]))){
   $pickupBusinessUnitId=(int)($data['pickup_business_unit_id']??0);
   if(!$pickupBusinessUnitId||!BusinessUnit::where('is_active',true)->whereKey($pickupBusinessUnitId)->exists())return redirect()->route('checkout.index')->withErrors(['pickup_business_unit_id'=>'برای تحویل حضوری یک شعبه فعال انتخاب کنید.'])->withInput();
  }
  $addressRules=$deliveryOption->type==='shipping'?['required','string','min:10','max:1500']:['nullable','string','max:1500'];
  $addressData=$request->validate(['shipping_address'=>$addressRules,'postal_code'=>['nullable','regex:/^[0-9]{10}$/']]);
  $data['shipping_address']=$addressData['shipping_address']??'';
  $data['postal_code']=$addressData['postal_code']??null;
  $data['shipping_method']=$deliveryOption->type;
  $data['pickup_business_unit_id']=$pickupBusinessUnitId;
  $integration=IntegrationSetting::current();
  if($integration->zarinpal_enabled){
   if(!$integration->zarinpalReady())return redirect()->route('checkout.index')->withErrors(['checkout'=>'درگاه آنلاین فعال است اما تنظیمات اتصال آن کامل نیست. لطفاً با پشتیبانی تماس بگیرید.']);
   $paymentMethod='zarinpal';
  }elseif($integration->card_to_card_enabled){
   $hasCard=(filled($integration->card_to_card_holder)&&preg_match('/^[0-9 -]{16,24}$/',(string)$integration->card_to_card_number))
    ||(filled($integration->card_to_card2_holder)&&preg_match('/^[0-9 -]{16,24}$/',(string)$integration->card_to_card2_number));
   if(!$hasCard)return redirect()->route('checkout.index')->withErrors(['checkout'=>'اطلاعات کارت‌به‌کارت هنوز تنظیم نشده است.']);
   $paymentMethod='card_to_card';
  }else{
   return redirect()->route('checkout.index')->withErrors(['checkout'=>'در حال حاضر روش پرداخت فعالی وجود ندارد.']);
  }
  $data['payment_method']=$paymentMethod;
  if($paymentMethod==='card_to_card'){
   $request->session()->put('card_transfer_checkout',$data);
   return redirect()->route('checkout.card-transfer');
  }
  $cart=$request->session()->get('cart',[]);
  if(!$cart)return redirect()->route('cart.index');
  if(!is_array($cart)||count($cart)>50)return redirect()->route('cart.index')->withErrors(['cart'=>'سبد خرید معتبر نیست.']);
  foreach($cart as $quantity)if(!is_numeric($quantity)||(int)$quantity<1||(int)$quantity>20)return redirect()->route('cart.index')->withErrors(['cart'=>'تعداد هر تنوع باید بین ۱ تا ۲۰ عدد باشد.']);
  $order=null;$couponCode=$request->session()->get('coupon_code');
  try {
   $order=DB::transaction(function()use($cart,$data,$reservations,$couponCode,$deliveryOption,$pickupBusinessUnitId){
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
     $available=app(UnitInventoryService::class)->availableAcrossUnits($p,$v);
     if($available<$line['quantity'])throw new RuntimeException('موجودی آزاد '.$p->name.' برای تنوع انتخاب‌شده کافی نیست.');
     $subtotal+=$price*$line['quantity'];$orderLines[]=['product'=>$p,'variant'=>$v,'quantity'=>$line['quantity'],'price'=>$price];
    }
    $settings=StoreSetting::current();
    $lockedDeliveryOption=DeliveryOption::whereKey($deliveryOption->id)->where('is_active',true)->lockForUpdate()->first();
    if(!$lockedDeliveryOption)throw new RuntimeException('روش دریافت انتخاب‌شده دیگر در دسترس نیست؛ لطفاً دوباره انتخاب کنید.');
    $shipping=($lockedDeliveryOption->type==='shipping'&&$settings->free_shipping_threshold_toman>0&&$subtotal>=$settings->free_shipping_threshold_toman)?0:(int)$lockedDeliveryOption->price_toman;
    $coupon=null;$discount=0;
    if($couponCode){$coupon=\App\Models\Coupon::where('code',$couponCode)->lockForUpdate()->first();if(!$coupon||!$coupon->isAvailable())throw new RuntimeException('کد تخفیف دیگر معتبر نیست؛ لطفاً آن را دوباره بررسی کنید.');$discount=$coupon->discountFor($subtotal);if($discount<1)throw new RuntimeException('حداقل مبلغ خرید برای استفاده از کد تخفیف فراهم نیست.');$coupon->increment('used_count');}
    $total=max(0,$subtotal+$shipping-$discount);
    $created=Order::create(['user_id'=>auth()->check()&&!auth()->user()->isStaffAccount()?auth()->id():null,'coupon_id'=>$coupon?->id,'coupon_code'=>$coupon?->code,'discount_amount'=>$discount,'shipping_method'=>$lockedDeliveryOption->type,'delivery_option_id'=>$lockedDeliveryOption->id,'pickup_business_unit_id'=>$pickupBusinessUnitId,'delivery_option_name'=>$lockedDeliveryOption->name,'delivery_option_description'=>$lockedDeliveryOption->description,'order_number'=>$this->generateOrderNumber(),'customer_name'=>$data['customer_name'],'recipient_name'=>$data['recipient_name'],'mobile'=>$data['mobile'],'recipient_mobile'=>$data['recipient_mobile'],'recipient_is_customer'=>$data['recipient_is_customer'],'email'=>$data['email']??null,'shipping_address'=>$data['shipping_address'],'postal_code'=>$data['postal_code'],'subtotal'=>$subtotal,'shipping_amount'=>$shipping,'total'=>$total,'status'=>'pending','payment_status'=>'unpaid','payment_method'=>$data['payment_method'],'payment_channel'=>'online','notes'=>$data['notes']??null]);
    foreach($orderLines as $line){$p=$line['product'];$v=$line['variant'];OrderItem::create(['order_id'=>$created->id,'product_id'=>$p->id,'product_variant_id'=>$v?->id,'product_name'=>$p->name,'variant_name'=>$v?->name,'variant_sku'=>$v?->sku,'variant_attributes'=>$v?->attributes,'unit_price'=>$line['price'],'quantity'=>$line['quantity'],'line_total'=>$line['price']*$line['quantity']]);}
    OrderStatusHistory::create(['order_id'=>$created->id,'from_status'=>null,'to_status'=>'pending','actor_type'=>'customer','note'=>'سفارش توسط مشتری ثبت شد.']);
    $reservations->reserveForOrder($created);return $created;
   });
   $paymentUrl=$gateway->requestPayment($order);
   $request->session()->forget('coupon_code');
   Log::info('ZARINPAL REDIRECT VIEW: نمایش صفحه واسط پرداخت', [
    'order_number' => $order->order_number,
    'gateway_host' => parse_url($paymentUrl, PHP_URL_HOST),
]);
   return response()->view('payment.redirect', [
    'paymentUrl' => $paymentUrl,
    'orderNumber' => $order->order_number,
   ]);
  } catch(RuntimeException $e){
   if($order&&!$order->fresh()->payment_authority)DB::transaction(fn()=>$reservations->releaseForOrder($order->fresh()));
   if($order)return $this->paymentFailure($order,$e->getMessage());
   return redirect()->route('checkout.index')->withErrors(['checkout'=>$e->getMessage()]);
  }
  catch(\Throwable $e){
   report($e);
   if($order&&!$order->fresh()->payment_authority)DB::transaction(fn()=>$reservations->releaseForOrder($order->fresh()));
   if($order)return $this->paymentFailure($order,'ارتباط با درگاه یا ساخت لینک پرداخت ناموفق بود. می‌توانید از همین صفحه دوباره تلاش کنید.');
   return redirect()->route('checkout.index')->withErrors(['checkout'=>'ارتباط با درگاه یا ثبت سفارش با خطا روبه‌رو شد. لطفاً دوباره تلاش کنید.']);
  }
 }
}