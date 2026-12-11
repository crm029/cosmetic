<?php

namespace App\Http\Controllers;

use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\VerificationCodeDeliveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $request->user()->forceFill([
            'password' => $data['password'],
            'remember_token' => Str::random(60),
        ])->save();

        return back()->with('success', 'رمز عبور با موفقیت تغییر کرد.');
    }

    public function showRecovery(): View
    {
        return view('account.password-recovery');
    }

    public function sendRecoveryCode(Request $request, VerificationCodeDeliveryService $delivery)
    {
        $data = $request->validate([
            'mobile' => ['required', 'regex:/^09[0-9]{9}$/'],
            'channel' => ['nullable', 'in:bale,sms'],
        ]);

        $mobile = $data['mobile'];
        $user = User::where('mobile', $mobile)->where('is_active', true)->first();

        // Keep the response identical whether or not the account exists.
        if ($user) {
            $last = PhoneVerification::where('mobile', $mobile)->where('purpose', 'password_reset')->latest()->first();
            if ($last && $last->created_at->gt(now()->subSeconds(60))) {
                return back()->withErrors(['mobile' => 'برای دریافت کد جدید کمی صبر کنید.'])->withInput();
            }

            $code = (string) random_int(100000, 999999);
            $sent = $delivery->deliver($mobile, $code, 'کد بازیابی رمز عبور', $data['channel'] ?? 'bale');

            if (!$sent['sent']) {
                return back()->withErrors(['mobile' => $sent['message']])->withInput();
            }

            PhoneVerification::where('mobile', $mobile)->where('purpose', 'password_reset')->whereNull('consumed_at')->delete();
            PhoneVerification::create([
                'mobile' => $mobile,
                'purpose' => 'password_reset',
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(5),
            ]);
        }

        $request->session()->put('password_recovery_mobile', $mobile);

        return back()->with('recovery_sent', 'اگر حساب فعالی با این شماره وجود داشته باشد، کد بازیابی برای آن ارسال می‌شود. کد تا ۵ دقیقه اعتبار دارد.');
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'mobile' => ['required', 'regex:/^09[0-9]{9}$/'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if ($request->session()->get('password_recovery_mobile') !== $data['mobile']) {
            return back()->withErrors(['mobile' => 'ابتدا برای همین شماره درخواست کد بازیابی کنید.']);
        }

        $result = DB::transaction(function () use ($data) {
            $verification = PhoneVerification::where('mobile', $data['mobile'])
                ->where('purpose', 'password_reset')
                ->whereNull('consumed_at')->latest()->lockForUpdate()->first();

            if (!$verification || $verification->expires_at->isPast() || $verification->attempts >= 5) {
                return 'کد بازیابی معتبر نیست یا منقضی شده است. دوباره درخواست کد کنید.';
            }

            if (!Hash::check($data['code'], $verification->code_hash)) {
                $verification->increment('attempts');
                return 'کد بازیابی نادرست است.';
            }

            $user = User::where('mobile', $data['mobile'])->where('is_active', true)->lockForUpdate()->first();
            if (!$user) {
                $verification->update(['consumed_at' => now()]);
                return 'کد بازیابی معتبر نیست یا منقضی شده است.';
            }

            $verification->update(['consumed_at' => now()]);
            $user->forceFill([
                'password' => $data['password'],
                'remember_token' => Str::random(60),
            ])->save();

            return ['role' => $user->isStaffAccount() ? 'staff' : 'customer'];
        });

        if (is_string($result)) {
            return back()->withErrors(['code' => $result])->withInput(['mobile' => $data['mobile']]);
        }

        $request->session()->forget('password_recovery_mobile');

        if (Auth::check() && Auth::user()->mobile === $data['mobile']) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $destination = $result['role'] === 'staff' ? 'admin.login' : 'customer.login';
        return redirect()->route($destination)->with('success', 'رمز عبور با موفقیت بازنشانی شد. اکنون با رمز جدید وارد شوید.');
    }
}
