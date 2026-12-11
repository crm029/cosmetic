<?php
namespace App\Http\Controllers;
use App\Models\Order;
use App\Models\PhoneVerification;
use App\Services\VerificationCodeDeliveryService;
use Illuminate\Support\Facades\Hash;
use App\Models\IntegrationSetting;
use App\Services\ZarinpalService;
use App\Services\StockReservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
class OrderTrackingController extends Controller {
 public function index(Request $request): View {
  $mobile = $request->session()->get('tracking_verified_mobile');
  $orders = $mobile ? Order::with('items')->where('mobile',$mobile)->latest()->get() : collect();
  if (auth()->check() && !auth()->user()->isStaffAccount()) {
   $orders = Order::with('items')->where('mobile',auth()->user()->mobile)->latest()->get();
  }
  return view('orders.track',['order'=>null,'orders'=>$orders,'verifiedMobile'=>$mobile]);
 }
 public function sendTrackingCode(Request $request, VerificationCodeDeliveryService $codeDelivery): RedirectResponse {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/'],'channel'=>['nullable','in:bale,sms']]);
  $mobile=$data['mobile'];
  $last=PhoneVerification::where('mobile',$mobile)->latest()->first();
  if($last&&$last->created_at->gt(now()->subSeconds(60))) return back()->withErrors(['mobile'=>'برای دریافت کد جدید کمی صبر کنید.'])->withInput();
  $code=(string)random_int(100000,999999);
  $delivery=$codeDelivery->deliver($mobile,$code,'کد تأیید پیگیری سفارش',$data['channel']??'bale');
  if(!$delivery['sent']) return back()->withErrors(['mobile'=>$delivery['message']])->withInput();
  PhoneVerification::where('mobile',$mobile)->whereNull('consumed_at')->delete();
  PhoneVerification::create(['mobile'=>$mobile,'code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(5)]);
  $request->session()->put('tracking_otp_mobile',$mobile);
  $request->session()->forget('tracking_verified_mobile');
  return back()->with('tracking_otp_sent',$delivery['channel']==='bale'?'کد تأیید پیگیری سفارش از طریق ربات بله برای شما ارسال شد.':'کد تأیید پیگیری سفارش از طریق پیامک برای شما ارسال شد.');
 }
 public function verifyTrackingCode(Request $request): RedirectResponse {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/'],'code'=>['required','digits:6']]);
  if($request->session()->get('tracking_otp_mobile')!==$data['mobile']) return back()->withErrors(['code'=>'ابتدا برای همین شماره درخواست کد تأیید کنید.'])->withInput();
  $result=DB::transaction(function()use($data){
   $verification=PhoneVerification::where('mobile',$data['mobile'])->whereNull('consumed_at')->latest()->lockForUpdate()->first();
   if(!$verification) return 'کد تأیید پیدا نشد؛ دوباره درخواست کد کنید.';
   if($verification->expires_at->isPast()||$verification->attempts>=5) return 'کد تأیید منقضی شده یا تعداد تلاش‌ها بیش از حد مجاز است.';
   if(!Hash::check($data['code'],$verification->code_hash)){ $verification->increment('attempts'); return 'کد تأیید نادرست است.'; }
   $verification->update(['consumed_at'=>now()]);
   return null;
  });
  if($result) return back()->withErrors(['code'=>$result])->withInput(['mobile'=>$data['mobile']]);
  $request->session()->put('tracking_verified_mobile',$data['mobile']);
  $request->session()->forget('tracking_otp_mobile');
  return redirect()->route('orders.track')->with('success','شماره موبایل با موفقیت تأیید شد.');
 }
 public function logoutTracking(Request $request): RedirectResponse { $request->session()->forget(['tracking_verified_mobile','tracking_otp_mobile']); return redirect()->route('orders.track'); }
 public function lookup(Request $request): View|RedirectResponse {
  $data=$request->validate(['order_number'=>['required','string','max:40'],'mobile'=>['required','regex:/^09[0-9]{9}$/']]);
  abort_unless($request->user() && !$request->user()->isStaffAccount() && hash_equals((string)$request->user()->mobile, $data['mobile']), 404);
  $order=Order::with('items')->where('order_number',strtoupper(trim($data['order_number'])))->where('mobile',$data['mobile'])->first();
  if(!$order)return back()->withErrors(['tracking'=>'سفارشی با این شماره و موبایل پیدا نشد.'])->withInput();
  return view('orders.track', ['order' => $order, 'orders' => collect([$order]), 'verifiedMobile' => $data['mobile']]);
 }
 public function retryPayment(Request $request,Order $order,ZarinpalService $gateway,StockReservationService $reservations): Response {
  $data=$request->validate(['order_number'=>['required','string','max:40'],'mobile'=>['required','regex:/^09[0-9]{9}$/']]);
  abort_unless($request->user() && !$request->user()->isStaffAccount() && hash_equals((string)$request->user()->mobile, $data['mobile']), 404);
  abort_unless($order->payment_method === 'zarinpal' && $order->payment_channel === 'online', 404);
  if(!hash_equals($order->order_number,strtoupper(trim($data['order_number'])))||!hash_equals($order->mobile,$data['mobile']))abort(404);
  if(!IntegrationSetting::current()->zarinpal_enabled)return back()->withErrors(['payment'=>'درگاه پرداخت آنلاین در حال حاضر غیرفعال است.']);
  if(in_array($order->payment_status,['paid','refunded'],true)||in_array($order->status,['cancelled','refund_required','paid_stock_issue'],true))return back()->withErrors(['payment'=>'این سفارش امکان پرداخت مجدد ندارد.']);
  try {
   DB::transaction(function()use($order,$reservations){$locked=Order::whereKey($order->id)->lockForUpdate()->firstOrFail();if(in_array($locked->payment_status,['paid','refunded'],true)||in_array($locked->status,['cancelled','refund_required','paid_stock_issue'],true))throw new \RuntimeException('این سفارش امکان پرداخت مجدد ندارد.');$reservations->reserveForOrder($locked);});
   $fresh=$order->fresh();
   $paymentUrl = $fresh->payment_authority ? $gateway->startPayUrl($fresh) : $gateway->requestPayment($fresh);
   Log::info('ZARINPAL RETRY REDIRECT VIEW: نمایش صفحه واسط پرداخت مجدد', [
    'order_number' => $fresh->order_number,
    'gateway_host' => parse_url($paymentUrl, PHP_URL_HOST),
   ]);
   return response()->view('payment.redirect', [
    'paymentUrl' => $paymentUrl,
    'orderNumber' => $fresh->order_number,
   ]);
  } catch(\Throwable $e) {
   report($e);
   $fresh=$order->fresh();
   if($fresh&&!$fresh->payment_authority)DB::transaction(fn()=>$reservations->releaseForOrder($fresh));
   return back()->withErrors(['payment'=>$e instanceof \RuntimeException?$e->getMessage():'ساخت لینک پرداخت ناموفق بود. کمی بعد دوباره تلاش کنید.']);
  }
 }

 public function retryPaymentWithSignedLink(Request $request,Order $order,ZarinpalService $gateway,StockReservationService $reservations): Response {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/']]);
  abort_unless(hash_equals((string)$order->mobile,(string)$data['mobile']),404);
  abort_unless($order->payment_method === 'zarinpal' && $order->payment_channel === 'online', 404);
  if(!IntegrationSetting::current()->zarinpal_enabled)return back()->withErrors(['payment'=>'درگاه پرداخت آنلاین در حال حاضر غیرفعال است.']);
  if(in_array($order->payment_status,['paid','refunded'],true)||$order->status!=='pending')abort(404);
  try {
   DB::transaction(function()use($order,$reservations){
    $locked=Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
    if($locked->payment_status!=='unpaid'||$locked->status!=='pending')throw new \RuntimeException('این سفارش امکان پرداخت مجدد ندارد.');
    $reservations->reserveForOrder($locked);
   });
   $fresh=$order->fresh();
   $paymentUrl=$gateway->requestPayment($fresh);
   Log::info('ZARINPAL GUEST RETRY REDIRECT VIEW: نمایش صفحه واسط پرداخت مجدد مهمان', [
    'order_number' => $fresh->order_number,
    'gateway_host' => parse_url($paymentUrl, PHP_URL_HOST),
   ]);
   return response()->view('payment.redirect', [
    'paymentUrl' => $paymentUrl,
    'orderNumber' => $fresh->order_number,
   ]);
  } catch(\Throwable $e) {
   report($e);
   $fresh=$order->fresh();
   if($fresh&&!$fresh->payment_authority)DB::transaction(fn()=>$reservations->releaseForOrder($fresh));
   return back()->withErrors(['payment'=>$e instanceof \RuntimeException?$e->getMessage():'ساخت لینک پرداخت ناموفق بود. کمی بعد دوباره تلاش کنید.']);
  }
 }
}
