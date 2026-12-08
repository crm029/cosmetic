<?php
namespace Tests\Feature;
use App\Models\Coupon;
use App\Models\DeliveryOption;
use App\Models\IntegrationSetting;
use App\Models\Order;
use App\Services\ZarinpalService;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class CouponAndDeliveryTest extends TestCase {
 use RefreshDatabase;
 private function product(): Product {
  return Product::create(['name'=>'سرم تست تخفیف','slug'=>'coupon-test-serum','price'=>200000,'stock'=>5,'is_active'=>true]);
 }
 public function test_customer_can_apply_valid_coupon_and_checkout_shows_discount_and_pickup(): void {
  $product=$this->product();
  Coupon::create(['code'=>'WELCOME20','type'=>'percent','value'=>20,'minimum_order_toman'=>100000,'maximum_discount_toman'=>30000,'is_active'=>true]);
  StoreSetting::current()->update(['shipping_fee_toman'=>25000,'free_shipping_threshold_toman'=>500000,'address'=>'تهران، خیابان تست']);
  $pickup=DeliveryOption::where('type','pickup')->firstOrFail();
  $this->withSession(['cart'=>[$product->id=>1]])
   ->from(route('checkout.index'))
   ->post(route('coupon.apply'),['code'=>'welcome20','delivery_option_id'=>$pickup->id])
   ->assertRedirect(route('checkout.index'))
   ->assertSessionHas('coupon_code','WELCOME20')
   ->assertSessionHas('checkout_delivery_option_id',$pickup->id);
  $this->get(route('checkout.index'))
   ->assertOk()->assertSee('تحویل حضوری از فروشگاه')
   ->assertSee('WELCOME20')->assertSee('30,000')
   ->assertSee('تهران، خیابان تست');
 }
 public function test_coupon_rejects_expired_and_overused_codes(): void {
  $this->product();
  Coupon::create(['code'=>'EXPIRED10','type'=>'fixed','value'=>10000,'expires_at'=>now()->subDay(),'is_active'=>true]);
  Coupon::create(['code'=>'LIMITED10','type'=>'fixed','value'=>10000,'usage_limit'=>1,'used_count'=>1,'is_active'=>true]);
  $this->withSession(['cart'=>[1=>1]])->from(route('checkout.index'))->post(route('coupon.apply'),['code'=>'EXPIRED10'])->assertSessionHasErrors('coupon');
  $this->withSession(['cart'=>[1=>1]])->from(route('checkout.index'))->post(route('coupon.apply'),['code'=>'LIMITED10'])->assertSessionHasErrors('coupon');
 }
 public function test_coupon_uses_selected_variant_price_for_minimum_order_and_discount(): void {
  $product=$this->product();
  $variant=\App\Models\ProductVariant::create([
   'product_id'=>$product->id,'name'=>'حجم بزرگ','price'=>250000,'stock'=>4,'is_active'=>true,
  ]);
  Coupon::create(['code'=>'VARIANT10','type'=>'percent','value'=>10,'minimum_order_toman'=>200000,'is_active'=>true]);

  $cart=[$product->id.':'.$variant->id=>1];
  $this->withSession(['cart'=>$cart])
   ->from(route('checkout.index'))
   ->post(route('coupon.apply'),['code'=>'variant10'])
   ->assertRedirect(route('checkout.index'))
   ->assertSessionHas('coupon_code','VARIANT10');

  $this->withSession(['cart'=>$cart,'coupon_code'=>'VARIANT10'])
   ->get(route('checkout.index'))
   ->assertOk()
   ->assertSee('25,000');
 }
 public function test_admin_can_create_and_disable_coupon(): void {
  $admin=User::create(['name'=>'مدیر کوپن','mobile'=>'09123456780','password'=>'a-secure-test-password','is_admin'=>true]);
  $this->actingAsAdmin($admin)->post(route('admin.coupons.store'),[
   'code'=>'SPRING15','type'=>'percent','value'=>15,'minimum_order_toman'=>0,'usage_limit'=>100,'is_active'=>1,
  ])->assertRedirect()->assertSessionHasNoErrors();
  $coupon=Coupon::where('code','SPRING15')->firstOrFail();
  $this->actingAsAdmin($admin)->patch(route('admin.coupons.toggle',$coupon))->assertRedirect();
  $this->assertFalse($coupon->fresh()->is_active);
 }
 public function test_checkout_calculates_and_persists_the_selected_delivery_option_from_the_database(): void {
  $product=$this->product();
  $option=DeliveryOption::create(['name'=>'ارسال فوری با پیک','type'=>'shipping','description'=>'تحویل در همان روز','price_toman'=>45000,'sort_order'=>0,'is_active'=>true]);
  IntegrationSetting::current()->update(['zarinpal_enabled'=>true,'zarinpal_merchant_id'=>'test-merchant','zarinpal_environment'=>'sandbox']);
  $this->mock(ZarinpalService::class,function($mock){$mock->shouldReceive('requestPayment')->once()->andReturn('https://sandbox.zarinpal.com/StartPay/TEST');});
  $this->withSession(['cart'=>[$product->id=>1]])->post(route('checkout.store'),[
   'customer_name'=>'مشتری آزمایشی','mobile'=>'09123456789','recipient_name'=>'گیرنده آزمایشی','recipient_mobile'=>'09123456780','delivery_option_id'=>$option->id,
   'shipping_address'=>'تهران، خیابان نمونه، پلاک ۱۰','postal_code'=>'1234567890',
  ])->assertOk()
   ->assertViewIs('payment.redirect')
   ->assertViewHas('paymentUrl', 'https://sandbox.zarinpal.com/StartPay/TEST')
   ->assertViewHas('orderNumber');
  $order=Order::where('mobile','09123456789')->firstOrFail();
  $this->assertSame('shipping',$order->shipping_method);
  $this->assertSame($option->id,$order->delivery_option_id);
  $this->assertSame('ارسال فوری با پیک',$order->delivery_option_name);
  $this->assertSame('تحویل در همان روز',$order->delivery_option_description);
  $this->assertSame('مشتری آزمایشی',$order->customer_name);
  $this->assertSame('گیرنده آزمایشی',$order->recipient_name);
  $this->assertSame('09123456780',$order->recipient_mobile);
  $this->assertSame('1234567890',$order->postal_code);
  $this->assertSame(45000,(int)$order->shipping_amount);
  $this->assertSame(245000,(int)$order->total);
 }
 public function test_checkout_and_coupon_forms_use_relative_same_origin_actions(): void {
  $product=$this->product();
  $pickup=DeliveryOption::where('type','pickup')->firstOrFail();

  $this->withSession(['cart'=>[$product->id=>1]])
   ->get(route('checkout.index'))
   ->assertOk()
   ->assertSee('action="/checkout"',false)
   ->assertSee('action="/coupon/apply"',false)
   ->assertSee('گیرنده سفارش خودم هستم')
   ->assertSee('recipient_mobile',false)
   ->assertDontSee('name="payment_method"',false);
 }
 public function test_checkout_rejects_inactive_delivery_options_and_requires_address_for_shipping(): void {
  $product=$this->product();
  $inactive=DeliveryOption::create(['name'=>'ارسال غیرفعال','type'=>'shipping','price_toman'=>10000,'is_active'=>false]);
  $this->withSession(['cart'=>[$product->id=>1]])->post(route('checkout.store'),[
   'customer_name'=>'مشتری آزمایشی','mobile'=>'09123456789','recipient_is_customer'=>1,'delivery_option_id'=>$inactive->id,
  ])->assertRedirect(route('checkout.index'))->assertSessionHasErrors('delivery_option_id');
  $shipping=DeliveryOption::where('type','shipping')->where('is_active',true)->firstOrFail();
  $this->withSession(['cart'=>[$product->id=>1]])->post(route('checkout.store'),[
   'customer_name'=>'مشتری آزمایشی','mobile'=>'09123456789','recipient_is_customer'=>1,'delivery_option_id'=>$shipping->id,
  ])->assertSessionHasErrors('shipping_address');
 }
 public function test_admin_can_add_and_disable_a_delivery_option_without_disabling_the_last_active_option(): void {
  $admin=User::create(['name'=>'مدیر ارسال','mobile'=>'09123456781','password'=>'a-secure-test-password','is_admin'=>true]);
  $this->actingAsAdmin($admin)->post(route('admin.delivery-options.store'),[
   'name'=>'ارسال ویژه','type'=>'shipping','description'=>'تحویل سریع','price_toman'=>60000,'sort_order'=>3,'is_active'=>1,
  ])->assertRedirect()->assertSessionHasNoErrors();
  $option=DeliveryOption::where('name','ارسال ویژه')->firstOrFail();
  $this->actingAsAdmin($admin)->patch(route('admin.delivery-options.toggle',$option))->assertRedirect();
  $this->assertFalse($option->fresh()->is_active);
 }

}