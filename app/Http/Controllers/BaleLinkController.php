<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BaleLinkController extends Controller
{
    public function show(string $token)
    {
        $link = DB::table('bale_link_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($link, 410, 'لینک اتصال منقضی یا قبلاً استفاده شده است. دوباره در ربات /start را بفرستید.');

        if (!auth()->check()) {
            return view('bale.connect', ['token' => $token, 'needsLogin' => true]);
        }

        if (auth()->user()->isStaffAccount()) {
            if (!auth()->user()->totp_enabled_at) return redirect()->route('admin.mfa.setup');
            if (!session('admin_mfa_verified')) return redirect()->route('admin.mfa.verify');
        }

        return view('bale.connect', ['token' => $token, 'needsLogin' => false]);
    }

    public function connect(Request $request, string $token, BaleBotService $bot)
    {
        $hash = hash('sha256', $token);
        $user = $request->user();

        abort_unless($user && $user->is_active, 403, 'حساب کاربری فعال نیست.');
        if ($user->isStaffAccount()) {
            abort_unless($user->totp_enabled_at && $request->session()->get('admin_mfa_verified') === true, 403, 'ابتدا ورود دومرحله‌ای حساب مدیریتی را تکمیل کنید.');
        }

        $result = DB::transaction(function () use ($hash, $user) {
            $link = DB::table('bale_link_tokens')
                ->where('token_hash', $hash)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if (!$link) return null;

            $existing = User::where('bale_user_id', $link->bale_user_id)->where('id', '!=', $user->id)->exists();
            if ($existing) return null;

            $mobileAlreadyLinked = filled($user->mobile) && DB::table('bale_subscribers')
                ->where('mobile', $user->mobile)
                ->where('bale_user_id', '!=', (string) $link->bale_user_id)
                ->exists();
            if ($mobileAlreadyLinked) return null;

            if ($user->isStaffAccount() && !$user->is_active) return null;

            $user->forceFill(['bale_user_id' => (string) $link->bale_user_id])->save();

            DB::table('bale_link_tokens')->where('id', $link->id)->update(['consumed_at' => now(), 'updated_at' => now()]);
            DB::table('bale_subscribers')->updateOrInsert(
                ['bale_user_id' => (string) $link->bale_user_id],
                ['user_id' => $user->id, 'mobile' => $user->mobile, 'started_at' => now(), 'updated_at' => now(), 'created_at' => now()]
            );

            AdminAuditLog::create([
                'user_id' => $user->id,
                'source' => 'web',
                'action' => 'bale.account.linked',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'metadata' => ['account_type' => $user->isStaffAccount() ? 'staff' : 'customer'],
                'ip_address' => request()->ip(),
            ]);

            return (string) $link->bale_user_id;
        });

        abort_unless($result, 409, 'اتصال انجام نشد؛ لینک قبلاً استفاده شده یا این حساب به ربات دیگری متصل است.');

        try {
            $bot->sendMessage($result, 'حساب شما با موفقیت به فروشگاه متصل شد. برای نمایش منو، /start را بفرستید.');
        } catch (\Throwable $exception) {
            report($exception);
        }

        return redirect()->route($user->isStaffAccount() ? 'home' : 'account.index')
            ->with('success', 'حساب بله با موفقیت متصل شد.');
    }
}
