<?php

namespace App\Services;

use App\Models\LoyaltyPointTransaction;
use App\Models\LoyaltyProgramSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LoyaltyRewardService
{
    public function award(User $user, int $points, string $eventKey, string $description, ?int $orderId = null): bool
    {
        if ($points < 1 || strlen($eventKey) > 120) return false;

        return DB::transaction(function () use ($user, $points, $eventKey, $description, $orderId) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$lockedUser || LoyaltyPointTransaction::where('event_key', $eventKey)->exists()) return false;

            LoyaltyPointTransaction::create([
                'user_id' => $lockedUser->id,
                'order_id' => $orderId,
                'type' => 'earned',
                'points' => $points,
                'event_key' => $eventKey,
                'description' => $description,
            ]);

            $lockedUser->increment('loyalty_points', $points);
            return true;
        }, 3);
    }

    public function awardLogin(User $user): void
    {
        $settings = LoyaltyProgramSetting::current();
        if ($settings->login_enabled) {
            $this->award($user, $settings->login_points, 'login:'.$user->id.':'.now()->toDateString(), 'پاداش ورود روزانه به حساب کاربری');
        }
    }

    public function awardReferral(User $newUser): void
    {
        $settings = LoyaltyProgramSetting::current();
        if ($settings->referral_new_enabled) {
            $this->award($newUser, $settings->referral_new_points, 'referral:new:'.$newUser->id, 'پاداش ثبت‌نام با کد معرف');
        }

        $referrer = $newUser->referredBy;
        if ($referrer && !$referrer->isStaffAccount() && $settings->referral_owner_enabled) {
            $this->award($referrer, $settings->referral_owner_points, 'referral:owner:'.$newUser->id, 'پاداش معرفی مشتری جدید');
        }
    }

    public function awardBale(User $user): void
    {
        $settings = LoyaltyProgramSetting::current();
        if ($settings->bale_enabled) {
            $this->award($user, $settings->bale_points, 'bale:'.$user->id, 'پاداش اتصال و عضویت در ربات بله');
        }
    }

    public function awardPurchase(User $user, int $eligibleAmount, int $orderId, string $orderNumber): void
    {
        $settings = LoyaltyProgramSetting::current();
        $unit = max(1, (int) $settings->purchase_amount_per_point);
        $points = $settings->purchase_enabled ? intdiv(max(0, $eligibleAmount), $unit) : 0;
        if ($points > 0) {
            $this->award($user, $points, 'order:'.$orderId, 'امتیاز خرید سفارش '.$orderNumber, $orderId);
        }
    }
}
