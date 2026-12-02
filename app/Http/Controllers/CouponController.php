<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\DeliveryOption;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class CouponController extends Controller
{
    private function rememberDeliveryOption(Request $request): void
    {
        $optionId = (int) $request->input('delivery_option_id', 0);

        if ($optionId > 0 && DeliveryOption::whereKey($optionId)->where('is_active', true)->exists()) {
            $request->session()->put('checkout_delivery_option_id', $optionId);
        }
    }

    private function cartSubtotal(array $cart): ?int
    {
        if (count($cart) > 50) {
            return null;
        }

        $subtotal = 0;

        foreach ($cart as $key => $quantity) {
            if (!is_numeric($quantity) || (int) $quantity < 1 || (int) $quantity > 20) {
                return null;
            }

            [$productId, $variantId] = array_pad(explode(':', (string) $key, 2), 2, null);
            $productId = filter_var($productId, FILTER_VALIDATE_INT);
            $variantId = $variantId === null ? null : filter_var($variantId, FILTER_VALIDATE_INT);

            if (!$productId || ($variantId !== null && !$variantId)) {
                return null;
            }

            $product = Product::with('variants')
                ->whereKey($productId)
                ->where('is_active', true)
                ->first();

            if (!$product) {
                return null;
            }

            $variant = null;

            if ($variantId !== null) {
                $variant = ProductVariant::whereKey($variantId)
                    ->where('product_id', $product->id)
                    ->where('is_active', true)
                    ->first();

                if (!$variant) {
                    return null;
                }
            } elseif ($product->variants->isNotEmpty()) {
                return null;
            }

            $price = $variant ? $variant->price : $product->price;

            if ($price === null) {
                return null;
            }

            $subtotal += (int) $price * (int) $quantity;
        }

        return $subtotal;
    }

    public function apply(Request $request): RedirectResponse
    {
        $this->rememberDeliveryOption($request);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        $coupon = Coupon::where('code', strtoupper(trim($data['code'])))->first();

        if (!$coupon || !$coupon->isAvailable()) {
            return back()->withErrors(['coupon' => 'کد تخفیف معتبر نیست یا مهلت استفاده از آن به پایان رسیده است.']);
        }

        $cart = $request->session()->get('cart', []);
        $subtotal = is_array($cart) ? $this->cartSubtotal($cart) : null;

        if ($subtotal === null || $subtotal < 1) {
            return back()->withErrors(['coupon' => 'سبد خرید معتبر نیست یا قیمت یکی از محصولات و تنوع‌ها قابل محاسبه نیست.']);
        }

        if ($coupon->discountFor($subtotal) <= 0) {
            return back()->withErrors(['coupon' => 'شرایط حداقل مبلغ خرید این کد تخفیف فراهم نیست.']);
        }

        $request->session()->put('coupon_code', $coupon->code);

        return back()->with('success', 'کد تخفیف با موفقیت اعمال شد.');
    }

    public function remove(Request $request): RedirectResponse
    {
        $this->rememberDeliveryOption($request);
        $request->session()->forget('coupon_code');

        return back()->with('success', 'کد تخفیف از سبد خرید حذف شد.');
    }
}
