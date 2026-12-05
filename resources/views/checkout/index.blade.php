@extends('layouts.app')

@section('title', 'تکمیل سفارش | طاها کازمتیک')
@section('meta_description', 'تکمیل امن سفارش در طاها کازمتیک و انتخاب روش دریافت و پرداخت.')

@section('content')
@php
    $selectedId = old('delivery_option_id', $selectedDeliveryOption->id);
    $freeShippingThreshold = (int) $settings->free_shipping_threshold_toman;
@endphp

<section class="checkout-page">
    <header class="checkout-heading">
        <span class="eyebrow">TAHA COSMETIC · SECURE CHECKOUT</span>
        <h1>نهایی‌کردن <em>سفارش</em></h1>
        <p>اطلاعات دریافت را وارد کنید و روش مناسب تحویل سفارش را انتخاب کنید.</p>
        <div class="checkout-steps" aria-label="مراحل خرید">
            <span class="is-done"><i>۱</i> سبد خرید</span><b></b><span class="is-current"><i>۲</i> اطلاعات و ارسال</span><b></b><span><i>۳</i> پرداخت امن</span>
        </div>
    </header>

    @if($errors->any())
        <div class="notice-error checkout-errors" role="alert">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <section class="checkout-coupon-outside">
        <div class="checkout-coupon-heading"><span class="checkout-card-number">+</span><div><h2>کد تخفیف</h2><p>اگر کد تخفیف دارید، اینجا وارد کنید.</p></div></div>
        <div class="checkout-coupon-row">
            <form method="POST" action="{{ route('coupon.apply', [], false) }}">@csrf<input type="hidden" name="delivery_option_id" class="coupon-delivery-option" value="{{ $selectedDeliveryOption->id }}"><input name="code" maxlength="40" value="{{ $coupon?->code }}" placeholder="کد تخفیف را وارد کنید"><button type="submit">اعمال کد</button></form>
            @if($coupon)<form method="POST" action="{{ route('coupon.remove', [], false) }}">@csrf @method('DELETE')<input type="hidden" name="delivery_option_id" class="coupon-delivery-option" value="{{ $selectedDeliveryOption->id }}"><button class="checkout-coupon-remove" type="submit">حذف کد {{ $coupon->code }}</button></form>@endif
        </div>
    </section>

    <form class="checkout-modern-layout" method="POST" action="{{ route('checkout.store', [], false) }}" id="checkout-form">
        @csrf
        <div class="checkout-main-column">
            <section class="checkout-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">01</span><div><h2>اطلاعات خریدار</h2><p>برای ثبت و پیگیری سفارش، اطلاعات زیر را وارد کنید.</p></div></div>
                <div class="checkout-fields-grid">
                    <label class="checkout-field"><span>نام و نام خانوادگی <b>*</b></span><input name="customer_name" value="{{ old('customer_name') }}" required maxlength="120" autocomplete="name" placeholder="نام کامل شما"></label>
                    <label class="checkout-field"><span>شماره موبایل <b>*</b></span><input name="mobile" value="{{ old('mobile') }}" inputmode="numeric" placeholder="09xxxxxxxxx" pattern="09[0-9]{9}" required maxlength="11" autocomplete="tel"></label>
                    <label class="checkout-field checkout-field-wide"><span>ایمیل <small>اختیاری</small></span><input type="email" name="email" value="{{ old('email') }}" maxlength="190" autocomplete="email" placeholder="example@email.com"></label>
                </div>
            </section>

            <section class="checkout-card delivery-choice-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">02</span><div><h2>روش دریافت سفارش</h2><p>یکی از روش‌های زیر را انتخاب کنید؛ هزینه در لحظه محاسبه می‌شود.</p></div></div>
                <div class="delivery-choice-list" role="radiogroup" aria-label="انتخاب روش دریافت">
                    @foreach($deliveryOptions as $option)
                        @php
                            $optionShipping = ($option->type === 'shipping' && $freeShippingThreshold > 0 && $subtotal >= $freeShippingThreshold) ? 0 : (int) $option->price_toman;
                            $isSelected = (int) $selectedId === (int) $option->id;
                        @endphp
                        <label class="delivery-choice {{ $isSelected ? 'is-selected' : '' }}" data-delivery-choice>
                            <input type="radio" name="delivery_option_id" value="{{ $option->id }}" @checked($isSelected) required
                                data-price="{{ $optionShipping }}"
                                data-type="{{ $option->type }}"
                                data-address-required="{{ $option->type === 'shipping' ? '1' : '0' }}">
                            <span class="delivery-choice-check" aria-hidden="true"><i></i></span>
                            <span class="delivery-choice-icon" aria-hidden="true">{{ $option->type === 'pickup' ? '⌖' : '↗' }}</span>
                            <span class="delivery-choice-copy"><strong>{{ $option->name }}</strong><small>{{ $option->description ?: ($option->type === 'pickup' ? 'دریافت سفارش از محل فروشگاه' : 'تحویل سفارش در نشانی شما') }}</small></span>
                            <span class="delivery-choice-price">{{ $optionShipping > 0 ? number_format($optionShipping).' تومان' : 'رایگان' }}</span>
                        </label>
                    @endforeach
                </div>
                @if($freeShippingThreshold > 0)
                    <p class="delivery-free-note">با خرید بالای {{ number_format($freeShippingThreshold) }} تومان، هزینه روش‌های ارسال مشمول طرح رایگان می‌شود.</p>
                @endif
            </section>

            <section class="checkout-card" id="checkout-address-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">03</span><div><h2>نشانی و توضیحات</h2><p>نشانی فقط برای روش‌های ارسال به آدرس مشتری الزامی است.</p></div></div>
                <label class="checkout-field" id="checkout-address-field"><span>نشانی کامل تحویل <b id="address-required-mark">*</b></span><textarea name="shipping_address" id="shipping-address" rows="3" maxlength="1500" placeholder="استان، شهر، خیابان، کوچه، پلاک و واحد">{{ old('shipping_address') }}</textarea><small id="checkout-address-hint">لطفاً نشانی دقیق برای تحویل سفارش را وارد کنید.</small></label>
                <div class="checkout-pickup-address" id="checkout-pickup-address" hidden><strong>نشانی فروشگاه برای دریافت حضوری</strong><p>{{ $settings->address ?: 'نشانی فروشگاه هنوز در تنظیمات ثبت نشده است.' }}</p></div>
                <label class="checkout-field checkout-notes-field"><span>توضیحات سفارش <small>اختیاری</small></span><textarea name="notes" rows="2" maxlength="1000" placeholder="اگر نکته‌ای درباره سفارش دارید بنویسید.">{{ old('notes') }}</textarea></label>
            </section>


            <section class="checkout-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">04</span><div><h2>روش پرداخت</h2><p>روش پرداخت سفارش را انتخاب کنید.</p></div></div>
                @if($integrationSettings->zarinpal_enabled)
                    <label class="delivery-choice"><input type="radio" name="payment_method" value="zarinpal" @checked(old('payment_method','zarinpal')==='zarinpal') required><span class="delivery-choice-copy"><strong>پرداخت آنلاین با زرین‌پال</strong><small>پرداخت امن از طریق درگاه بانکی</small></span></label>
                @endif
                @if($integrationSettings->card_to_card_enabled)
                    <label class="delivery-choice"><input type="radio" name="payment_method" value="card_to_card" @checked(old('payment_method')==='card_to_card') required><span class="delivery-choice-copy"><strong>کارت‌به‌کارت</strong><small>پس از ثبت سفارش، اطلاعات کارت و امکان ارسال رسید نمایش داده می‌شود.</small></span></label>
                @endif
                @if(!$integrationSettings->zarinpal_enabled && !$integrationSettings->card_to_card_enabled)
                    <p class="notice-error">در حال حاضر روش پرداخت فعالی وجود ندارد.</p>
                @endif
            </section>
        </div>

        <aside class="checkout-summary-card">
            <div class="checkout-summary-top"><span class="eyebrow">ORDER SUMMARY</span><h2>خلاصه سفارش</h2><span class="checkout-items-count">{{ count($lines) }} قلم کالا</span></div>
            <div class="checkout-product-list">
                @foreach($lines as $line)
                    <div class="checkout-product-row"><div><strong>{{ $line['product']->name }}</strong>@if($line['variant'])<small>{{ $line['variant']->name }}</small>@endif<small>تعداد: {{ $line['quantity'] }}</small></div><b>{{ number_format($line['line_total']) }} <small>تومان</small></b></div>
                @endforeach
            </div>
            <div class="checkout-calculation">
                <div><span>جمع کالاها</span><strong>{{ number_format($subtotal) }} تومان</strong></div>
                <div><span>هزینه دریافت</span><strong id="checkout-shipping-price">{{ $shipping > 0 ? number_format($shipping).' تومان' : 'رایگان' }}</strong></div>
                @if($discount>0)<div class="checkout-discount-row"><span>تخفیف ({{ $coupon->code }})</span><strong>− {{ number_format($discount) }} تومان</strong></div>@endif
            </div>
            <div class="checkout-total-row"><span>مبلغ قابل پرداخت</span><strong id="checkout-grand-total">{{ number_format($total) }} <small>تومان</small></strong></div>
            <button class="checkout-submit-button" type="submit">ثبت سفارش و پرداخت امن <span>←</span></button>
            <div class="checkout-secure-note"><span>◇</span><p>اطلاعات پرداخت فقط برای ثبت و پیگیری سفارش استفاده می‌شود.</p></div>
            <a class="checkout-back-link" href="{{ route('cart.index') }}">بازگشت و ویرایش سبد خرید</a>
        </aside>
    </form>
</section>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
    const form = document.getElementById('checkout-form');
    if (!form) return;
    const choices = [...form.querySelectorAll('[data-delivery-choice]')];
    const shippingOutput = document.getElementById('checkout-shipping-price');
    const totalOutput = document.getElementById('checkout-grand-total');
    const address = document.getElementById('shipping-address');
    const addressField = document.getElementById('checkout-address-field');
    const addressHint = document.getElementById('checkout-address-hint');
    const requiredMark = document.getElementById('address-required-mark');
    const pickupAddress = document.getElementById('checkout-pickup-address');
    const couponDeliveryOptions = [...document.querySelectorAll('.coupon-delivery-option')];
    const subtotal = {{ (int) $subtotal }};
    const discount = {{ (int) $discount }};
    const money = value => new Intl.NumberFormat('en-US').format(value) + ' تومان';
    const refresh = () => {
        const selected = form.querySelector('input[name="delivery_option_id"]:checked');
        if (!selected) return;
        const shipping = Number(selected.dataset.price || 0);
        couponDeliveryOptions.forEach(input => input.value = selected.value);
        shippingOutput.textContent = shipping > 0 ? money(shipping) : 'رایگان';
        totalOutput.innerHTML = new Intl.NumberFormat('en-US').format(Math.max(0, subtotal + shipping - discount)) + ' <small>تومان</small>';
        const needsAddress = selected.dataset.addressRequired === '1';
        address.required = needsAddress;
        addressField.hidden = !needsAddress;
        pickupAddress.hidden = needsAddress;
        requiredMark.hidden = !needsAddress;
        addressHint.textContent = needsAddress ? 'لطفاً نشانی دقیق برای تحویل سفارش را وارد کنید.' : 'برای تحویل حضوری نیازی به ثبت نشانی نیست.';
        choices.forEach(choice => choice.classList.toggle('is-selected', choice.contains(selected)));
    };
    choices.forEach(choice => choice.addEventListener('click', () => {
        const radio = choice.querySelector('input[type="radio"]');
        if (radio) { radio.checked = true; refresh(); }
    }));
    form.addEventListener('change', event => {
        if (event.target.matches('input[name="delivery_option_id"]')) refresh();
    });
    refresh();
})();
</script>
@endsection
