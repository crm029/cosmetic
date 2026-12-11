<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyProgramSetting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoyaltyProgramController extends Controller
{
    public function edit(): View
    {
        return view('admin.loyalty.index', ['settings' => LoyaltyProgramSetting::current()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'login_enabled' => ['required', 'boolean'],
            'login_points' => ['required', 'integer', 'min:0', 'max:100000'],
            'bale_enabled' => ['required', 'boolean'],
            'bale_points' => ['required', 'integer', 'min:0', 'max:100000'],
            'referral_new_enabled' => ['required', 'boolean'],
            'referral_new_points' => ['required', 'integer', 'min:0', 'max:100000'],
            'referral_owner_enabled' => ['required', 'boolean'],
            'referral_owner_points' => ['required', 'integer', 'min:0', 'max:100000'],
            'purchase_enabled' => ['required', 'boolean'],
            'purchase_amount_per_point' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'bale_bot_url' => ['nullable', 'url', 'max:500'],
        ]);

        LoyaltyProgramSetting::current()->update($data);

        return back()->with('success', 'تنظیمات باشگاه مشتریان ذخیره شد.');
    }
}
