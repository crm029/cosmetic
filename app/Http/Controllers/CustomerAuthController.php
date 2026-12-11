<?php
namespace App\Http\Controllers;
use App\Models\Order;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\VerificationCodeDeliveryService;
use App\Services\Bale\BaleMenuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
class CustomerAuthController extends Controller {
 public function show(Request $request): View {
  if($request->filled('ref')){
   $referrer=User::where('referral_code',$request->string('ref')->toString())->first();
   if($referrer&&!$referrer->isStaffAccount())$request->session()->put('customer_referrer_id',$referrer->id);
  }
  return view('account.login');
 }
 public function sendCode(Request $request,VerificationCodeDeliveryService $codeDelivery) {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/'],'channel'=>['nullable','in:bale,sms']]);$mobile=$data['mobile'];
  if(($account=User::where('mobile',$mobile)->first())&&$account->isStaffAccount())return back()->withErrors(['mobile'=>'امکان ورود مشتری با این شماره وجود ندارد.'])->withInput();
  $last=PhoneVerification::where('mobile',$mobile)->where('purpose','login')->latest()->first();
  if($last&&$last->created_at->gt(now()->subSeconds(60)))return back()->withErrors(['mobile'=>'برای دریافت کد جدید کمی صبر کنید.'])->withInput();
  $code=(string)random_int(100000,999999);
  $delivery=$codeDelivery->deliver($mobile,$code,'کد ورود/احراز هویت',$data['channel']??'bale');
  if(!$delivery['sent']) return back()->withErrors(['mobile'=>$delivery['message']])->withInput();
  PhoneVerification::where('mobile',$mobile)->where('purpose','login')->whereNull('consumed_at')->delete();
  PhoneVerification::create(['mobile'=>$mobile,'purpose'=>'login','code_hash'=>Hash::make($code),'expires_at'=>now()->addMinutes(5)]);
  $request->session()->put('customer_otp_mobile',$mobile);
  return back()->with('otp_sent',$delivery['channel']==='bale'?'کد شش‌رقمی تأیید از طریق ربات بله برای شما ارسال شد.':'کد شش‌رقمی تأیید از طریق پیامک برای شما ارسال شد.');
 }
 public function verify(Request $request, BaleMenuService $baleMenu) {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/'],'code'=>['required','digits:6'],'name'=>['nullable','string','max:120'],'password'=>['nullable','string','min:8','confirmed']]);
  if($request->session()->get('customer_otp_mobile')!==$data['mobile'])return back()->withErrors(['mobile'=>'ابتدا برای همین شماره درخواست کد تأیید کنید.']);
  $referrerId=$request->session()->get('customer_referrer_id');
  $result=DB::transaction(function()use($data,$referrerId){
   $verification=PhoneVerification::where('mobile',$data['mobile'])->where('purpose','login')->whereNull('consumed_at')->latest()->lockForUpdate()->first();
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
   if(!$user && empty($data['password']))return ['error'=>'برای ثبت‌نام، رمز عبور و تکرار آن را وارد کنید.'];
   $verification->update(['consumed_at'=>now()]);
   if(!$user){
    $order=Order::where('mobile',$data['mobile'])->latest()->first();
    $user=User::create(['name'=>$data['name']?:($order?->customer_name?:'مشتری'),'mobile'=>$data['mobile'],'password'=>$data['password'],'is_admin'=>false,'referred_by_user_id'=>$referrerId?(int)$referrerId:null]);
   }elseif($data['name']&&$user->name==='مشتری')$user->update(['name'=>$data['name']]);
   if($subscriber){
    if(!filled($user->bale_user_id))$user->forceFill(['bale_user_id'=>(string)$subscriber->bale_user_id])->save();
    DB::table('bale_subscribers')->where('bale_user_id',(string)$subscriber->bale_user_id)->update(['user_id'=>$user->id,'updated_at'=>now()]);
   }
   if(!$user->referral_code){
    $user->forceFill(['referral_code'=>'TAHA'.str_pad(base_convert((string)$user->id,10,36),6,'0',STR_PAD_LEFT)])->save();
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
  $linkedUser=User::find($result['user_id']);
  if($linkedUser&&filled($linkedUser->bale_user_id))$baleMenu->rememberCurrentAccess($linkedUser,(string)$linkedUser->bale_user_id);
  $request->session()->regenerate();
  $request->session()->forget(['customer_otp_mobile','customer_referrer_id']);
  return redirect()->intended(route('account.index'))->with('success','ورود شما با موفقیت انجام شد.');
 }
 public function index(): View|\Illuminate\Http\RedirectResponse {
  if(!auth()->check())return redirect()->route('customer.login');
  abort_if(auth()->user()->isStaffAccount(),403);
  $user=auth()->user();
  if(!$user->referral_code){
   $user->forceFill(['referral_code'=>'TAHA'.str_pad(base_convert((string)$user->id,10,36),6,'0',STR_PAD_LEFT)])->save();
  }
  $orders=Order::where('user_id',$user->id)->with('items')->latest()->paginate(10);
  $transactions=$user->loyaltyTransactions()->with('order')->take(20)->get();
  $addresses=$user->addresses()->get();
  $referralCount=$user->referrals()->count();
  return view('account.index',compact('user','orders','transactions','addresses','referralCount'));
 }

 public function updateProfile(Request $request) {
  abort_unless(auth()->check()&&!auth()->user()->isStaffAccount(),403);
  $data=$request->validate([
   'name'=>['required','string','max:120'],
   'email'=>['nullable','email','max:190','unique:users,email,'.auth()->id()],
   'sms_marketing_opt_in'=>['nullable','boolean'],
  ]);
  $data['sms_marketing_opt_in']=$request->boolean('sms_marketing_opt_in');
  auth()->user()->update($data);
  return back()->with('success','اطلاعات پروفایل با موفقیت به‌روزرسانی شد.');
 }

 public function storeAddress(Request $request) {
  abort_unless(auth()->check()&&!auth()->user()->isStaffAccount(),403);
  $data=$request->validate([
   'title'=>['required','string','max:80'],'recipient_name'=>['required','string','max:120'],
   'mobile'=>['required','regex:/^09[0-9]{9}$/'],'province'=>['required','string','max:100'],
   'city'=>['required','string','max:100'],'postal_code'=>['nullable','string','max:20'],
   'address'=>['required','string','max:2000'],'is_default'=>['nullable','boolean'],
  ]);
  $data['is_default']=!empty($data['is_default'])||!auth()->user()->addresses()->exists();
  if($data['is_default'])auth()->user()->addresses()->update(['is_default'=>false]);
  auth()->user()->addresses()->create($data);
  return back()->with('success','آدرس جدید ذخیره شد.');
 }

 public function updateAddress(Request $request, int $address) {
  abort_unless(auth()->check()&&!auth()->user()->isStaffAccount(),403);
  $item=auth()->user()->addresses()->findOrFail($address);
  $data=$request->validate([
   'title'=>['required','string','max:80'],'recipient_name'=>['required','string','max:120'],
   'mobile'=>['required','regex:/^09[0-9]{9}$/'],'province'=>['required','string','max:100'],
   'city'=>['required','string','max:100'],'postal_code'=>['nullable','string','max:20'],
   'address'=>['required','string','max:2000'],'is_default'=>['nullable','boolean'],
  ]);
  $data['is_default']=!empty($data['is_default']);
  if($data['is_default'])auth()->user()->addresses()->update(['is_default'=>false]);
  $item->update($data);
  return back()->with('success','آدرس به‌روزرسانی شد.');
 }

 public function deleteAddress(int $address) {
  abort_unless(auth()->check()&&!auth()->user()->isStaffAccount(),403);
  $item=auth()->user()->addresses()->findOrFail($address);
  $wasDefault=$item->is_default;
  $item->delete();
  if($wasDefault)auth()->user()->addresses()->latest()->first()?->update(['is_default'=>true]);
  return back()->with('success','آدرس حذف شد.');
 }
 public function logout(Request $request) {
  abort_unless(auth()->check()&&!auth()->user()->isStaffAccount(),403);
  Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('customer.login');
 }
}