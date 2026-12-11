<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
class AdminAuthController extends Controller {
 public function show(): View { return view('admin.login'); }
 public function login(Request $request) {
  $data=$request->validate(['mobile'=>['required','regex:/^09[0-9]{9}$/'],'password'=>['required','string','max:200'],'remember'=>['sometimes','boolean']]);
  if(!Auth::attempt(['mobile'=>$data['mobile'],'password'=>$data['password']],$request->boolean('remember'))){
   Log::channel('security')->warning('admin_login_failed',[
    'ip'=>$request->ip(),
    'mobile_suffix'=>substr($data['mobile'],-3),
   ]);
   return back()->withErrors(['mobile'=>'اطلاعات ورود صحیح نیست.'])->onlyInput('mobile');
  }
  $staff=Auth::user();
  if(!$staff->is_active||(!$staff->is_admin&&!$staff->is_super_admin&&!$staff->roles()->exists())){
   Auth::logout();
   Log::channel('security')->warning('admin_login_not_authorized',['ip'=>$request->ip(),'user_id'=>$staff->id]);
   return back()->withErrors(['mobile'=>'اطلاعات ورود صحیح نیست.'])->onlyInput('mobile');
  }
  Log::channel('security')->info('admin_login_succeeded',[
   'user_id'=>Auth::id(),
   'ip'=>$request->ip(),
  ]);
  $request->session()->regenerate();$request->session()->forget('admin_mfa_verified');
  return redirect()->route(Auth::user()->totp_enabled_at?'admin.mfa.verify':'admin.mfa.setup');
 }
 public function logout(Request $request) {
  abort_unless(Auth::user() && (Auth::user()->is_admin || Auth::user()->is_super_admin || Auth::user()->roles()->exists()), 403);
  Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();
  return redirect()->route('admin.login');
 }
}