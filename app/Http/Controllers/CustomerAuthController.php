<?php
namespace App\Http\Controllers;
use App\Models\Order;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\VerificationCodeDeliveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
class CustomerAuthController extends Controller {
 public function show(): View{return view('account.login');}
 public function sendCode(Request $request,VerificationCodeDeliveryService $codeDelivery) {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/']]);$mobile=$data['mobile'];
  if(($account=User::where('mobile',$mobile)->first())&&$account->isStaffAccount())return back()->withErrors(['mobile'=>'امکان ورود مشتری با این شماره وجود ندارد.'])->withInput();
  $last=PhoneVerification::where('mobile',$mobile)->latest()->first();
  if($last&&$last->created_at->gt(now()->subSeconds(60)))return back()->withErrors(['mobile'=>'برای دریافت کد جدید کمی صبر کنید.'])->withInput();
  $code=(string)random_int(100000,999999);
  $delivery=$codeDelivery->deliver($mobile,$code,'کد ورود/احراز هویت');
  if(!$delivery['sent']) return back()->withErrors(['mobile'=>$delivery['message']])->withInput();
  PhoneVerification::where('mobile',$mobile)->whereNull('consumed_at')->delete();
  PhoneVerification::create(['mobile'=>$mobile,'code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(5)]);
  $request->session()->put('customer_otp_mobile',$mobile);
  return back()->with('otp_sent',$delivery['channel']==='bale'?'کد شش‌رقمی تأیید از طریق ربات بله برای شما ارسال شد.':'کد شش‌رقمی تأیید از طریق پیامک برای شما ارسال شد.');
 }
 public function verify(Request $request) {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/'],'code'=>['required','digits:6'],'name'=>['nullable','string','max:120']]);
  if($request->session()->get('customer_otp_mobile')!==$data['mobile'])return back()->withErrors(['mobile'=>'ابتدا برای همین شماره درخواست کد تأیید کنید.']);
  $result=DB::transaction(function()use($data){
   $verification=PhoneVerification::where('mobile',$data['mobile'])->whereNull('consumed_at')->latest()->lockForUpdate()->first();
   if(!$verification)return ['error'=>'کد تأیید پیدا نشد؛ دوباره درخواست کد کنید.'];
   if($verification->expires_at->isPast()||$verification->attempts>=5)return ['error'=>'کد تأیید منقضی شده یا تعداد تلاش‌ها بیش از حد مجاز است.'];
   if(!Hash::check($data['code'],$verification->code_hash)){
    $verification->increment('attempts');
    return ['error'=>'کد تأیید نادرست است.'];
   }
   $user=User::where('mobile',$data['mobile'])->lockForUpdate()->first();
   if($user&&$user->isStaffAccount())return ['error'=>'امکان ورود مشتری با این شماره وجود ندارد.'];
   $subscriber=DB::table('bale_subscribers')->where('mobile',$data['mobile'])->lockForUpdate()->first();
   if($subscriber&&$subscriber->user_id&&$user&&(int)$subscriber->user_id!==(int)$user->id)return ['error'=>'این شماره به حساب دیگری در ربات بله متصل است. با پشتیبانی تماس بگیرید.'];
   if($subscriber&&$user&&filled($user->bale_user_id)&&(string)$user->bale_user_id!==(string)$subscriber->bale_user_id)return ['error'=>'حساب شما قبلاً به یک حساب بله دیگر متصل شده است. با پشتیبانی تماس بگیرید.'];
   $verification->update(['consumed_at'=>now()]);
   if(!$user){
    $order=Order::where('mobile',$data['mobile'])->latest()->first();
    $user=User::create(['name'=>$data['name']?:($order?->customer_name?:'مشتری'),'mobile'=>$data['mobile'],'password'=>Str::random(48),'is_admin'=>false]);
   }elseif($data['name']&&$user->name==='مشتری')$user->update(['name'=>$data['name']]);
   if($subscriber){
    if(!filled($user->bale_user_id))$user->forceFill(['bale_user_id'=>(string)$subscriber->bale_user_id])->save();
    DB::table('bale_subscribers')->where('bale_user_id',(string)$subscriber->bale_user_id)->update(['user_id'=>$user->id,'updated_at'=>now()]);
   }
   Order::where('mobile',$data['mobile'])->whereNull('user_id')->update(['user_id'=>$user->id]);
   return ['user_id'=>$user->id];
  });
  if(isset($result['error'])){
   Log::channel('security')->warning('customer_otp_verification_failed',[
    'ip'=>$request->ip(),
    'mobile_suffix'=>substr($data['mobile'],-3),
    'reason'=>str_contains($result['error'],'نادرست')?'invalid_code':'expired_or_missing_code',
   ]);
   return back()->withErrors(['code'=>$result['error']])->withInput(['mobile'=>$data['mobile']]);
  }
  Auth::loginUsingId($result['user_id']);
  $request->session()->regenerate();
  $request->session()->forget('customer_otp_mobile');
  return redirect()->intended(route('account.index'))->with('success','ورود شما با موفقیت انجام شد.');
 }
 public function index(): View|\Illuminate\Http\RedirectResponse {
  if(!auth()->check())return redirect()->route('customer.login');
  abort_if(auth()->user()->isStaffAccount(),403);
  $orders=Order::where('user_id',auth()->id())->with('items')->latest()->paginate(10);
  $transactions=auth()->user()->loyaltyTransactions()->with('order')->take(20)->get();
  return view('account.index',compact('orders','transactions'));
 }
 public function logout(Request $request) {
  abort_unless(auth()->check()&&!auth()->user()->isStaffAccount(),403);
  Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('customer.login');
 }
}