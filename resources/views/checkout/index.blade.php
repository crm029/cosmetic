@extends('layouts.app')

@section('title', 'تکمیل سفارش | طاها کازمتیک')
@section('meta_description', 'ثبت اطلاعات خریدار و گیرنده و تکمیل امن سفارش در طاها کازمتیک.')

@php
    $selectedId = old('delivery_option_id', $selectedDeliveryOption->id);
    $freeShippingThreshold = (int) $settings->free_shipping_threshold_toman;
    $hasPaymentMethod = $integrationSettings->zarinpal_enabled || $integrationSettings->card_to_card_enabled;
    $paymentButtonText = $integrationSettings->zarinpal_enabled
        ? 'ثبت سفارش و ورود به درگاه پرداخت'
        : 'ثبت سفارش و مشاهده اطلاعات کارت';
@endphp

@push('head')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
.checkout-page{max-width:1220px;margin:42px auto 80px;padding:0 22px;color:var(--taha-text,#f7f2e9)}
.checkout-heading{text-align:center;margin:0 auto 30px}.checkout-heading .eyebrow,.checkout-summary-top .eyebrow{letter-spacing:.16em;font-size:10px;color:var(--taha-accent,#b99a70)}
.checkout-heading h1{font-size:clamp(28px,4vw,42px);margin:10px 0}.checkout-heading h1 em{font-style:normal;color:var(--taha-accent2,#e8d7bd)}.checkout-heading p{color:var(--taha-muted,#c5b7a4);margin:0}
.checkout-steps{display:flex;align-items:center;justify-content:center;gap:12px;margin:22px auto 0;color:var(--taha-muted,#c5b7a4);font-size:12px}.checkout-steps span{display:flex;align-items:center;gap:7px}.checkout-steps i{width:25px;height:25px;border:1px solid currentColor;border-radius:50%;display:grid;place-items:center;font-style:normal}.checkout-steps .is-done,.checkout-steps .is-current{color:var(--taha-accent2,#e8d7bd)}.checkout-steps b{width:38px;height:1px;background:var(--taha-line,#ffffff22)}
.checkout-errors{margin-bottom:20px;padding:12px 16px;border-radius:14px}.checkout-details-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;align-items:stretch}
.checkout-card{background:var(--taha-surface,#383027);border:1px solid var(--taha-line,#ffffff22);border-radius:20px;padding:22px;box-shadow:0 14px 36px #00000018;min-width:0}
.checkout-card-heading{display:flex;align-items:flex-start;gap:12px;margin-bottom:18px}.checkout-card-number{width:32px;height:32px;flex:0 0 32px;border-radius:10px;display:grid;place-items:center;background:var(--taha-glow,#b99a7030);color:var(--taha-accent2,#e8d7bd);font-size:12px;font-weight:800}.checkout-card-heading h2{font-size:17px;margin:2px 0 5px}.checkout-card-heading p{font-size:11px;line-height:1.8;color:var(--taha-muted,#c5b7a4);margin:0}
.checkout-fields-grid{display:grid;grid-template-columns:1fr;gap:13px}.checkout-field{display:flex;flex-direction:column;gap:7px;min-width:0}.checkout-field>span{font-size:12px;color:var(--taha-accent2,#e8d7bd)}.checkout-field b{color:#e6a18c}.checkout-field small{color:var(--taha-muted,#c5b7a4);font-size:10px}.checkout-field input,.checkout-field textarea{width:100%;min-width:0;border:1px solid var(--taha-line,#ffffff22);border-radius:11px;background:#17130f2b;color:var(--taha-text,#f7f2e9);padding:11px 12px;font:inherit;font-size:12px;outline:none}.checkout-field input:focus,.checkout-field textarea:focus{border-color:var(--taha-accent,#b99a70);box-shadow:0 0 0 3px var(--taha-glow,#b99a7030)}.checkout-field input[readonly]{opacity:.75}.checkout-field textarea{resize:vertical;min-height:84px}
.recipient-same{display:flex;align-items:center;gap:9px;margin:-4px 0 15px;font-size:12px;color:var(--taha-accent2,#e8d7bd);cursor:pointer}.recipient-same input{width:17px;height:17px;accent-color:var(--taha-accent,#b99a70)}
.checkout-address-fields{display:grid;grid-template-columns:1fr;gap:12px}.checkout-address-fields textarea{min-height:102px}.checkout-pickup-address{padding:12px;border-radius:12px;background:#17130f30;color:var(--taha-muted,#c5b7a4);font-size:12px;line-height:1.9}.checkout-pickup-address strong{color:var(--taha-accent2,#e8d7bd)}
.delivery-choice-card{margin-top:17px}.delivery-choice-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.delivery-choice{display:flex;align-items:center;gap:11px;border:1px solid var(--taha-line,#ffffff22);border-radius:13px;padding:13px;cursor:pointer;min-width:0}.delivery-choice:has(input:checked){border-color:var(--taha-accent,#b99a70);background:var(--taha-glow,#b99a7030)}.delivery-choice input{accent-color:var(--taha-accent,#b99a70)}.delivery-choice-copy{display:flex;flex-direction:column;gap:4px;min-width:0}.delivery-choice-copy strong{font-size:12px}.delivery-choice-copy small{font-size:10px;color:var(--taha-muted,#c5b7a4)}.delivery-choice-price{margin-inline-start:auto;white-space:nowrap;font-size:11px;color:var(--taha-accent2,#e8d7bd)}.delivery-free-note{font-size:10px;color:var(--taha-muted,#c5b7a4);margin:13px 0 0}
.checkout-summary-card{margin-top:20px;background:#594333;border:1px solid #d8b36d55;border-radius:22px;padding:22px;box-shadow:0 18px 48px #00000025}.checkout-summary-grid{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(290px,1fr);gap:18px;direction:ltr}.checkout-product-area,.checkout-total-panel{direction:rtl;min-width:0}.checkout-summary-top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:15px}.checkout-summary-top h2{font-size:19px;margin:0}.checkout-items-count{margin-inline-start:auto;font-size:11px;color:#e8d8c4}
.checkout-product-list{display:flex;flex-direction:column;gap:9px}.checkout-product-row{display:grid;grid-template-columns:54px minmax(0,1fr) 68px 120px;align-items:center;gap:12px;padding:10px 12px;border:1px solid #ffffff20;border-radius:14px;background:#ffffff09}.checkout-product-row img,.checkout-product-placeholder{width:54px;height:54px;object-fit:cover;border-radius:10px;background:#ffffff15}.checkout-product-placeholder{display:grid;place-items:center;color:#e8d8c4;font-size:20px}.checkout-product-name{min-width:0}.checkout-product-name strong{display:block;font-size:12px;line-height:1.8;color:#fffaf2}.checkout-product-name small{display:block;font-size:10px;color:#d8c7b3;margin-top:3px}.checkout-product-qty{text-align:center;font-size:12px;color:#f4e4cb;white-space:nowrap}.checkout-product-price{text-align:left;font-size:12px;color:#fffaf2;white-space:nowrap}.checkout-product-price small{font-size:9px;color:#d8c7b3}
.checkout-total-panel{background:#fffaf2;color:#594333;border-radius:17px;padding:20px;display:flex;flex-direction:column;justify-content:flex-start}.checkout-total-panel h3{font-size:15px;margin:0 0 14px}.checkout-calculation{display:flex;flex-direction:column;gap:12px}.checkout-calculation>div,.checkout-total-row{display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:12px}.checkout-calculation span,.checkout-total-row span{color:#806d5c}.checkout-calculation strong{font-size:12px;color:#594333}.checkout-discount-row strong{color:#43865b!important}.checkout-total-row{border-top:1px solid #e8dccb;margin-top:15px;padding-top:15px}.checkout-total-row strong{font-size:21px;color:#594333;white-space:nowrap}.checkout-total-row small{font-size:10px}
.checkout-coupon-mini{margin-top:15px;padding-top:13px;border-top:1px dashed #d7c6b0}.checkout-coupon-mini>span{display:block;font-size:11px;margin-bottom:8px;color:#806d5c}.checkout-coupon-mini form{display:flex;gap:7px}.checkout-coupon-mini input{min-width:0;flex:1;width:100%;border:1px solid #e0d1bf;border-radius:9px;background:#fff;color:#594333;padding:9px 10px;font:inherit;font-size:11px}.checkout-coupon-mini button{border:0;border-radius:9px;padding:0 12px;background:#e8dccb;color:#594333;font:inherit;font-size:11px;cursor:pointer;white-space:nowrap}.checkout-coupon-mini .checkout-coupon-remove{margin-top:8px;background:transparent;color:#9a594c;padding:0}.checkout-submit-button{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;margin-top:17px;padding:14px;border:0;border-radius:12px;background:linear-gradient(135deg,#d8b36d,#ad8143);color:#2e2116;font:inherit;font-size:13px;font-weight:800;cursor:pointer;box-shadow:0 9px 20px #ad814344}.checkout-submit-button:disabled{opacity:.45;cursor:not-allowed}.checkout-secure-note{display:flex;align-items:center;gap:8px;margin-top:12px;color:#806d5c;font-size:10px;line-height:1.7}.checkout-secure-note p{margin:0}.checkout-back-link{display:block;text-align:center;margin-top:12px;color:#806d5c;font-size:11px;text-decoration:none}
@media(max-width:900px){.checkout-details-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.checkout-address-card{grid-column:1/-1}.checkout-address-fields{grid-template-columns:minmax(0,1fr) 190px}.checkout-summary-grid{grid-template-columns:minmax(0,1fr) 290px}}
@media(max-width:650px){.checkout-page{margin:25px auto 55px;padding:0 13px}.checkout-card{padding:17px}.checkout-details-grid{grid-template-columns:1fr}.checkout-address-card{grid-column:auto}.checkout-address-fields{grid-template-columns:1fr}.delivery-choice-list{grid-template-columns:1fr}.checkout-summary-card{padding:13px}.checkout-summary-grid{grid-template-columns:1fr;direction:rtl}.checkout-product-row{grid-template-columns:46px minmax(0,1fr) 54px 90px;gap:8px;padding:9px}.checkout-product-row img,.checkout-product-placeholder{width:46px;height:46px}.checkout-product-name strong{font-size:11px}.checkout-product-qty,.checkout-product-price{font-size:10px}.checkout-total-panel{padding:16px}.checkout-steps{gap:7px;font-size:10px}.checkout-steps b{width:18px}}
@media(max-width:390px){.checkout-product-row{grid-template-columns:40px minmax(0,1fr) 43px 78px;gap:6px}.checkout-product-row img,.checkout-product-placeholder{width:40px;height:40px}.checkout-product-name strong{font-size:10px}.checkout-product-price{font-size:9px}}
</style>
@endpush

@section('content')
<section class="checkout-page">
    <header class="checkout-heading">
        <span class="eyebrow">TAHA COSMETIC · SECURE CHECKOUT</span>
        <h1>نهایی‌کردن <em>سفارش</em></h1>
        <p>اطلاعات خریدار، گیرنده و روش دریافت سفارش را وارد کنید.</p>
        <div class="checkout-steps" aria-label="مراحل خرید">
            <span class="is-done"><i>۱</i> سبد خرید</span><b></b><span class="is-current"><i>۲</i> اطلاعات و ارسال</span><b></b><span><i>۳</i> پرداخت امن</span>
        </div>
    </header>

    @if($errors->any())
        <div class="notice-error checkout-errors" role="alert">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('coupon.apply', [], false) }}" id="coupon-form">
        @csrf
        <input type="hidden" name="delivery_option_id" class="coupon-delivery-option" value="{{ $selectedDeliveryOption->id }}">
    </form>
    <form method="POST" action="{{ route('coupon.remove', [], false) }}" id="coupon-remove-form">
        @csrf
        @method('DELETE')
        <input type="hidden" name="delivery_option_id" class="coupon-delivery-option" value="{{ $selectedDeliveryOption->id }}">
    </form>

    <form class="checkout-form" method="POST" action="{{ route('checkout.store', [], false) }}" id="checkout-form">
        @csrf
        <div class="checkout-details-grid">
            <section class="checkout-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">01</span><div><h2>اطلاعات خریدار</h2><p>مشخصات شخصی که سفارش را ثبت می‌کند.</p></div></div>
                <div class="checkout-fields-grid">
                    <label class="checkout-field"><span>نام و نام خانوادگی <b>*</b></span><input id="buyer-name" name="customer_name" value="{{ old('customer_name') }}" required maxlength="120" autocomplete="name" placeholder="نام کامل خریدار"></label>
                    <label class="checkout-field"><span>شماره موبایل <b>*</b></span><input id="buyer-mobile" name="mobile" value="{{ old('mobile') }}" inputmode="numeric" placeholder="09xxxxxxxxx" pattern="09[0-9]{9}" required maxlength="11" autocomplete="tel"></label>
                    <label class="checkout-field"><span>ایمیل <small>اختیاری</small></span><input type="email" name="email" value="{{ old('email') }}" maxlength="190" autocomplete="email" placeholder="example@email.com"></label>
                </div>
            </section>

            <section class="checkout-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">02</span><div><h2>اطلاعات گیرنده</h2><p>پیامک‌های وضعیت سفارش به این شماره ارسال می‌شود.</p></div></div>
                <label class="recipient-same"><input type="checkbox" id="recipient-is-customer" name="recipient_is_customer" value="1" @checked(old('recipient_is_customer'))> گیرنده سفارش خودم هستم</label>
                <div class="checkout-fields-grid">
                    <label class="checkout-field"><span>نام و نام خانوادگی گیرنده <b>*</b></span><input id="recipient-name" name="recipient_name" value="{{ old('recipient_name') }}" required maxlength="120" placeholder="نام کامل گیرنده"></label>
                    <label class="checkout-field"><span>شماره موبایل گیرنده <b>*</b></span><input id="recipient-mobile" name="recipient_mobile" value="{{ old('recipient_mobile') }}" inputmode="numeric" pattern="09[0-9]{9}" required maxlength="11" placeholder="09xxxxxxxxx"></label>
                </div>
            </section>

            <section class="checkout-card checkout-address-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">03</span><div><h2>نشانی و کد پستی</h2><p>اطلاعات تحویل سفارش را وارد کنید.</p></div></div>
                <div class="checkout-address-fields">
                    <label class="checkout-field" id="checkout-address-field"><span>نشانی کامل تحویل <b id="address-required-mark">*</b></span><textarea name="shipping_address" id="shipping-address" rows="3" maxlength="1500" placeholder="استان، شهر، خیابان، کوچه، پلاک و واحد">{{ old('shipping_address') }}</textarea><small id="checkout-address-hint">لطفاً نشانی دقیق برای تحویل سفارش را وارد کنید.</small></label>
                    <label class="checkout-field"><span>کد پستی <small>۱۰ رقم</small></span><input name="postal_code" id="postal-code" value="{{ old('postal_code') }}" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" placeholder="کد پستی ۱۰ رقمی"></label>
                </div>
                <div class="checkout-pickup-address" id="checkout-pickup-address" hidden><strong>نشانی فروشگاه برای دریافت حضوری</strong><p>{{ $settings->address ?: 'نشانی فروشگاه هنوز در تنظیمات ثبت نشده است.' }}</p></div>
            </section>
        </div>

        <section class="checkout-card delivery-choice-card">
            <div class="checkout-card-heading"><span class="checkout-card-number">04</span><div><h2>روش دریافت سفارش</h2><p>هزینه دریافت با انتخاب روش مناسب محاسبه می‌شود.</p></div></div>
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
                        <span class="delivery-choice-copy"><strong>{{ $option->name }}</strong><small>{{ $option->description ?: ($option->type === 'pickup' ? 'دریافت سفارش از محل فروشگاه' : 'تحویل سفارش در نشانی شما') }}</small></span>
                        <span class="delivery-choice-price">{{ $optionShipping > 0 ? number_format($optionShipping).' تومان' : 'رایگان' }}</span>
                    </label>
                @endforeach
            </div>
            @if($freeShippingThreshold > 0)
                <p class="delivery-free-note">با خرید بالای {{ number_format($freeShippingThreshold) }} تومان، هزینه روش‌های ارسال مشمول طرح رایگان می‌شود.</p>
            @endif
            <label class="checkout-field checkout-notes-field" style="margin-top:16px"><span>توضیحات سفارش <small>اختیاری</small></span><textarea name="notes" rows="2" maxlength="1000" placeholder="اگر نکته‌ای درباره سفارش دارید بنویسید.">{{ old('notes') }}</textarea></label>
        </section>
    </form>

    <section class="checkout-summary-card">
        <div class="checkout-summary-grid">
            <div class="checkout-product-area">
                <div class="checkout-summary-top"><span class="eyebrow">ORDER SUMMARY</span><h2>خلاصه سفارش</h2><span class="checkout-items-count">{{ count($lines) }} قلم کالا</span></div>
                <div class="checkout-product-list">
                    @foreach($lines as $line)
                        <div class="checkout-product-row">
                            @if($line['product']->image)
                                <img src="{{ asset('storage/'.$line['product']->image) }}" alt="{{ $line['product']->name }}" loading="lazy">
                            @else
                                <span class="checkout-product-placeholder" aria-hidden="true">✦</span>
                            @endif
                            <div class="checkout-product-name"><strong>{{ $line['product']->name }}</strong>@if($line['variant'])<small>{{ $line['variant']->name }}</small>@endif</div>
                            <div class="checkout-product-qty">× {{ $line['quantity'] }}</div>
                            <div class="checkout-product-price">{{ number_format($line['line_total']) }} <small>تومان</small></div>
                        </div>
                    @endforeach
                </div>
            </div>

            <aside class="checkout-total-panel">
                <h3>جزئیات مبلغ سفارش</h3>
                <div class="checkout-calculation">
                    <div><span>جمع کالاها</span><strong>{{ number_format($subtotal) }} تومان</strong></div>
                    <div><span>هزینه دریافت</span><strong id="checkout-shipping-price">{{ $shipping > 0 ? number_format($shipping).' تومان' : 'رایگان' }}</strong></div>
                    @if($discount > 0)<div class="checkout-discount-row"><span>تخفیف ({{ $coupon->code }})</span><strong>− {{ number_format($discount) }} تومان</strong></div>@endif
                </div>
                <div class="checkout-total-row"><span>مبلغ قابل پرداخت</span><strong id="checkout-grand-total">{{ number_format($total) }} <small>تومان</small></strong></div>

                <div class="checkout-coupon-mini">
                    <span>کد تخفیف دارید؟</span>
                    <div>
                        <input form="coupon-form" name="code" maxlength="40" value="{{ $coupon?->code }}" placeholder="کد تخفیف را وارد کنید">
                        <button form="coupon-form" type="submit">اعمال</button>
                    </div>
                    @if($coupon)
                        <button class="checkout-coupon-remove" form="coupon-remove-form" type="submit">حذف کد {{ $coupon->code }}</button>
                    @endif
                </div>

                @if($hasPaymentMethod)
                    <button class="checkout-submit-button" type="submit" form="checkout-form">{{ $paymentButtonText }} <span>←</span></button>
                @else
                    <p class="notice-error" style="margin-top:16px">در حال حاضر روش پرداخت فعالی وجود ندارد.</p>
                    <button class="checkout-submit-button" type="button" disabled>پرداخت غیرفعال است</button>
                @endif
                <div class="checkout-secure-note"><span>◇</span><p>روش پرداخت به‌صورت خودکار و بر اساس وضعیت فعال درگاه انتخاب می‌شود.</p></div>
                <a class="checkout-back-link" href="{{ route('cart.index') }}">بازگشت و ویرایش سبد خرید</a>
            </aside>
        </div>
    </section>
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
        if (shippingOutput) shippingOutput.textContent = shipping > 0 ? money(shipping) : 'رایگان';
        if (totalOutput) totalOutput.innerHTML = new Intl.NumberFormat('en-US').format(Math.max(0, subtotal + shipping - discount)) + ' <small>تومان</small>';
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

    const buyerName = document.getElementById('buyer-name');
    const buyerMobile = document.getElementById('buyer-mobile');
    const recipientName = document.getElementById('recipient-name');
    const recipientMobile = document.getElementById('recipient-mobile');
    const sameRecipient = document.getElementById('recipient-is-customer');
    const syncRecipient = () => {
        if (!sameRecipient.checked) return;
        recipientName.value = buyerName.value;
        recipientMobile.value = buyerMobile.value;
        recipientName.readOnly = true;
        recipientMobile.readOnly = true;
    };
    sameRecipient.addEventListener('change', () => {
        recipientName.readOnly = sameRecipient.checked;
        recipientMobile.readOnly = sameRecipient.checked;
        if (sameRecipient.checked) syncRecipient();
    });
    buyerName.addEventListener('input', syncRecipient);
    buyerMobile.addEventListener('input', syncRecipient);
    if (sameRecipient.checked) syncRecipient();

    refresh();
})();
</script>
@endsection
