<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyProgramSetting;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class CustomerAccountController extends Controller
{
    public function index(Request $request, string $section = 'overview'): View|RedirectResponse
    {
        if (!$request->user()) return redirect()->route('customer.login');
        abort_if($request->user()->isStaffAccount(), 403);
        abort_unless(in_array($section, ['overview', 'profile', 'addresses', 'orders', 'referral', 'loyalty'], true), 404);

        $user = $request->user();
        if (!$user->referral_code) {
            $user->forceFill(['referral_code' => 'TAHA'.str_pad(base_convert((string) $user->id, 10, 36), 6, '0', STR_PAD_LEFT)])->save();
        }

        $orders = Order::where('user_id', $user->id)->with('items')->latest()->paginate(10);
        $transactions = $user->loyaltyTransactions()->with('order')->take(20)->get();
        $addresses = $user->addresses()->get();
        $referralCount = $user->referrals()->count();
        $loyaltySettings = LoyaltyProgramSetting::current();

        return view('account.index', compact('user', 'orders', 'transactions', 'addresses', 'referralCount', 'section', 'loyaltySettings'));
    }
}
