<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Models\LoyaltyProgramSetting;
use App\Services\LoyaltyRewardService;
use App\Services\OrderFulfillmentService;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_points_are_awarded_once_after_paid_order_stock_fulfillment(): void
    {
        $user = User::create([
            'name' => 'مشتری وفادار',
            'mobile' => '09123456780',
            'password' => 'a-secure-test-password',
            'is_admin' => false,
        ]);
        $product = Product::create([
            'name' => 'محصول امتیازی',
            'slug' => 'loyalty-award-product',
            'price' => 250000,
            'stock' => 5,
            'is_active' => true,
        ]);
        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'CS-LOYALTY-001',
            'customer_name' => $user->name,
            'mobile' => $user->mobile,
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 250000,
            'discount_amount' => 50000,
            'shipping_amount' => 0,
            'total' => 200000,
            'status' => 'pending',
            'payment_status' => 'paid',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 250000,
            'quantity' => 1,
            'line_total' => 250000,
        ]);

        app(StockReservationService::class)->reserveForOrder($order);
        $fulfillment = app(OrderFulfillmentService::class);

        $this->assertTrue($fulfillment->deductStock($order));
        $this->assertTrue($fulfillment->deductStock($order->fresh()));

        $this->assertSame(20, (int) $user->fresh()->loyalty_points);
        $this->assertDatabaseCount('loyalty_point_transactions', 1);
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'user_id' => $user->id,
            'order_id' => $order->id,
            'type' => 'earned',
            'points' => 20,
        ]);
    }

    public function test_customer_account_displays_the_loyalty_balance_and_earning_rule(): void
    {
        $user = User::create(['name' => 'مشتری حساب', 'mobile' => '09123456777', 'password' => 'a-secure-test-password', 'is_admin' => false]);
        $this->actingAs($user)->get(route('account.loyalty'))
            ->assertOk()
            ->assertSee('امتیاز وفاداری شما')
            ->assertSee('تومان خرید خالص = ۱ امتیاز');
    }

    public function test_guest_orders_do_not_create_unowned_loyalty_points(): void
    {
        $product = Product::create([
            'name' => 'محصول مهمان',
            'slug' => 'guest-loyalty-product',
            'price' => 30000,
            'stock' => 2,
            'is_active' => true,
        ]);
        $order = Order::create([
            'order_number' => 'CS-LOYALTY-GUEST',
            'customer_name' => 'مهمان',
            'mobile' => '09123456789',
            'shipping_address' => 'تهران، نشانی آزمایشی معتبر',
            'subtotal' => 30000,
            'shipping_amount' => 0,
            'total' => 30000,
            'status' => 'pending',
            'payment_status' => 'paid',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 30000,
            'quantity' => 1,
            'line_total' => 30000,
        ]);

        app(StockReservationService::class)->reserveForOrder($order);
        $this->assertTrue(app(OrderFulfillmentService::class)->deductStock($order));
        $this->assertDatabaseCount('loyalty_point_transactions', 0);
    }
    public function test_login_reward_is_granted_only_once_per_day(): void
    {
        $user = User::create(['name' => 'ورود روزانه', 'mobile' => '09123456781', 'password' => 'a-secure-test-password', 'is_admin' => false]);
        LoyaltyProgramSetting::current()->update(['login_enabled' => true, 'login_points' => 3]);

        $rewards = app(LoyaltyRewardService::class);
        $rewards->awardLogin($user);
        $rewards->awardLogin($user);

        $this->assertSame(3, (int) $user->fresh()->loyalty_points);
        $this->assertDatabaseCount('loyalty_point_transactions', 1);
    }

    public function test_referral_registration_rewards_both_customers_once(): void
    {
        $referrer = User::create(['name' => 'صاحب معرف', 'mobile' => '09123456782', 'password' => 'a-secure-test-password', 'is_admin' => false]);
        LoyaltyProgramSetting::current()->update([
            'referral_new_enabled' => true,
            'referral_new_points' => 7,
            'referral_owner_enabled' => true,
            'referral_owner_points' => 11,
        ]);

        $newUser = User::create([
            'name' => 'ثبت‌نام جدید',
            'mobile' => '09123456783',
            'password' => 'a-secure-test-password',
            'is_admin' => false,
            'referred_by_user_id' => $referrer->id,
        ]);

        $this->assertSame(7, (int) $newUser->fresh()->loyalty_points);
        $this->assertSame(11, (int) $referrer->fresh()->loyalty_points);
        $this->assertDatabaseCount('loyalty_point_transactions', 2);
    }

    public function test_bale_link_reward_is_granted_once_when_account_is_linked(): void
    {
        $user = User::create(['name' => 'عضو بله', 'mobile' => '09123456784', 'password' => 'a-secure-test-password', 'is_admin' => false]);
        LoyaltyProgramSetting::current()->update(['bale_enabled' => true, 'bale_points' => 13]);

        $user->forceFill(['bale_user_id' => 'bale-user-123'])->save();
        $user->forceFill(['bale_user_id' => 'bale-user-123'])->save();

        $this->assertSame(13, (int) $user->fresh()->loyalty_points);
        $this->assertDatabaseCount('loyalty_point_transactions', 1);
    }

}
