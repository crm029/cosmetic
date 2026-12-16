@extends('layouts.app')

@section('title', 'تکمیل سفارش | طاها کازمتیک')
@section('meta_description', 'ثبت اطلاعات خریدار و گیرنده و تکمیل امن سفارش در طاها کازمتیک.')

@php
    $selectedId = old('delivery_option_id', $selectedDeliveryOption->id);
    $freeShippingThreshold = (int) $settings->free_shipping_threshold_toman;
    $hasPaymentMethod = $integrationSettings->zarinpal_enabled || $integrationSettings->card_to_card_enabled;
    $paymentButtonText = $integrationSettings->zarinpal_enabled
        ? 'ثبت سفارش و ورود به درگاه پرداخت'
        : 'تأیید اطلاعات و ادامه به پرداخت کارت‌به‌کارت';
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
.checkout-address-fields{display:grid;grid-template-columns:1fr 190px;gap:12px}.checkout-address-fields textarea{min-height:102px}.checkout-pickup-branch{margin-top:2px}.checkout-pickup-branch select{width:100%;border:1px solid var(--taha-line);border-radius:11px;background:var(--taha-bg);color:var(--taha-text);padding:12px;font:inherit;font-size:12px}.checkout-pickup-branch small{color:var(--taha-muted);font-size:10px}
.delivery-choice-card{margin-top:17px}.delivery-choice-list{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.delivery-choice{position:relative;display:inline-flex;align-items:center;justify-content:center;min-width:150px;min-height:46px;padding:10px 18px;border:1px solid var(--taha-line);border-radius:12px;background:var(--taha-surface2);color:var(--taha-text);cursor:pointer;transition:.2s}.delivery-choice input{position:absolute;opacity:0;pointer-events:none}.delivery-choice:has(input:checked){border-color:var(--taha-accent);background:var(--taha-glow);color:var(--taha-accent2);box-shadow:0 0 0 1px var(--taha-accent) inset}.delivery-choice-copy{font-size:12px;font-weight:600}.delivery-choice-copy small{display:none}.delivery-free-note{font-size:10px;color:var(--taha-muted);margin:13px 0 0}
.checkout-summary-card{margin-top:20px;background:var(--taha-surface);color:var(--taha-text);border:1px solid var(--taha-line);border-radius:22px;padding:22px;box-shadow:0 18px 48px #00000020}.checkout-summary-grid{display:grid;grid-template-columns:minmax(290px,1fr) minmax(0,1.45fr);grid-template-areas:"totals products";gap:18px;direction:ltr}.checkout-product-area,.checkout-total-panel{direction:rtl;min-width:0}.checkout-product-area{grid-area:products}.checkout-total-panel{grid-area:totals}.checkout-summary-top{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:15px}.checkout-summary-top h2{font-size:19px;margin:0}.checkout-items-count{margin-inline-start:auto;font-size:11px;color:var(--taha-muted)}
.checkout-product-list{display:flex;flex-direction:column;gap:9px}.checkout-product-row{display:grid;grid-template-columns:54px minmax(0,1fr) 68px 120px;align-items:center;gap:12px;padding:10px 12px;border:1px solid var(--taha-line);border-radius:14px;background:var(--taha-surface2)}.checkout-product-row img,.checkout-product-placeholder{width:54px;height:54px;object-fit:cover;border-radius:10px;background:var(--taha-bg)}.checkout-product-placeholder{display:grid;place-items:center;color:var(--taha-accent2);font-size:20px}.checkout-product-name{min-width:0}.checkout-product-name strong{display:block;font-size:12px;line-height:1.8;color:var(--taha-text)}.checkout-product-name small{display:block;font-size:10px;color:var(--taha-muted);margin-top:3px}.checkout-product-qty{text-align:center;font-size:12px;color:var(--taha-accent2);white-space:nowrap}.checkout-product-price{text-align:left;font-size:12px;color:var(--taha-text);white-space:nowrap}.checkout-product-price small{font-size:9px;color:var(--taha-muted)}
.checkout-total-panel{background:var(--taha-bg);color:var(--taha-text);border:1px solid var(--taha-line);border-radius:17px;padding:20px;display:flex;flex-direction:column;justify-content:flex-start}.checkout-total-panel h3{font-size:15px;margin:0 0 14px;color:var(--taha-text)}.checkout-calculation{display:flex;flex-direction:column;gap:12px}.checkout-calculation>div,.checkout-total-row{display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:12px}.checkout-calculation span,.checkout-total-row span{color:var(--taha-muted)}.checkout-calculation strong{font-size:12px;color:var(--taha-text)}.checkout-discount-row strong{color:#43865b!important}.checkout-total-row{border-top:1px solid var(--taha-line);margin-top:15px;padding-top:15px}.checkout-total-row strong{font-size:21px;color:var(--taha-accent2);white-space:nowrap}.checkout-total-row small{font-size:10px}
.checkout-coupon-mini{margin-top:15px;padding-top:13px;border-top:1px dashed var(--taha-line)}.checkout-coupon-mini>span{display:block;font-size:11px;margin-bottom:8px;color:var(--taha-muted)}.checkout-coupon-mini>div{display:flex;gap:7px}.checkout-coupon-mini input{min-width:0;flex:1;width:100%;border:1px solid var(--taha-line);border-radius:9px;background:var(--taha-surface);color:var(--taha-text);padding:9px 10px;font:inherit;font-size:11px}.checkout-coupon-mini button{border:0;border-radius:9px;padding:0 12px;background:var(--taha-accent);color:var(--taha-bg);font:inherit;font-size:11px;cursor:pointer;white-space:nowrap}.checkout-coupon-mini .checkout-coupon-remove{margin-top:8px;background:transparent;color:#d78f83;padding:0}.checkout-submit-button{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;margin-top:17px;padding:14px;border:0;border-radius:12px;background:linear-gradient(135deg,var(--taha-accent2),var(--taha-accent));color:var(--taha-bg);font:inherit;font-size:13px;font-weight:800;cursor:pointer;box-shadow:0 9px 20px var(--taha-glow)}.checkout-submit-button:disabled{opacity:.45;cursor:not-allowed}.checkout-secure-note{display:flex;align-items:center;gap:8px;margin-top:12px;color:var(--taha-muted);font-size:10px;line-height:1.7}.checkout-secure-note p{margin:0}.checkout-back-link{display:block;text-align:center;margin-top:12px;color:var(--taha-muted);font-size:11px;text-decoration:none}
@media(max-width:900px){.checkout-details-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.checkout-address-card{grid-column:1/-1}.checkout-summary-grid{grid-template-columns:minmax(260px,1fr) minmax(0,1.4fr)}}
@media(max-width:650px){.checkout-page{margin:25px auto 55px;padding:0 13px}.checkout-card{padding:17px}.checkout-details-grid{grid-template-columns:1fr}.checkout-address-card{grid-column:auto}.checkout-address-fields{grid-template-columns:1fr}.delivery-choice-list{display:flex;flex-wrap:wrap}.delivery-choice{flex:1 1 130px;min-width:0}.checkout-summary-card{padding:13px}.checkout-summary-grid{grid-template-columns:1fr;grid-template-areas:"products" "totals";direction:rtl}.checkout-product-row{grid-template-columns:46px minmax(0,1fr) 54px 90px;gap:8px;padding:9px}.checkout-product-row img,.checkout-product-placeholder{width:46px;height:46px}.checkout-product-name strong{font-size:11px}.checkout-product-qty,.checkout-product-price{font-size:10px}.checkout-total-panel{padding:16px}.checkout-steps{gap:7px;font-size:10px}.checkout-steps b{width:18px}}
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
                    <label class="checkout-field"><span>نام و نام خانوادگی <b>*</b></span><input id="buyer-name" name="customer_name" value="{{ old('customer_name', $cardTransferCheckout['customer_name'] ?? '') }}" required maxlength="120" autocomplete="name" placeholder="نام کامل خریدار"></label>
                    <label class="checkout-field"><span>شماره موبایل <b>*</b></span><input id="buyer-mobile" name="mobile" value="{{ old('mobile', $cardTransferCheckout['mobile'] ?? '') }}" inputmode="numeric" placeholder="09xxxxxxxxx" pattern="09[0-9]{9}" required maxlength="11" autocomplete="tel"></label>
                    <label class="checkout-field"><span>ایمیل <small>اختیاری</small></span><input type="email" name="email" value="{{ old('email', $cardTransferCheckout['email'] ?? '') }}" maxlength="190" autocomplete="email" placeholder="example@email.com"></label>
                </div>
            </section>

            <section class="checkout-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">02</span><div><h2>اطلاعات گیرنده</h2><p>پیامک‌های وضعیت سفارش به این شماره ارسال می‌شود.</p></div></div>
                <label class="recipient-same"><input type="checkbox" id="recipient-is-customer" name="recipient_is_customer" value="1" @checked(old('recipient_is_customer', $cardTransferCheckout['recipient_is_customer'] ?? false))> گیرنده سفارش خودم هستم</label>
                <div class="checkout-fields-grid">
                    <label class="checkout-field"><span>نام و نام خانوادگی گیرنده <b>*</b></span><input id="recipient-name" name="recipient_name" value="{{ old('recipient_name', $cardTransferCheckout['recipient_name'] ?? '') }}" required maxlength="120" placeholder="نام کامل گیرنده"></label>
                    <label class="checkout-field"><span>شماره موبایل گیرنده <b>*</b></span><input id="recipient-mobile" name="recipient_mobile" value="{{ old('recipient_mobile', $cardTransferCheckout['recipient_mobile'] ?? '') }}" inputmode="numeric" pattern="09[0-9]{9}" required maxlength="11" placeholder="09xxxxxxxxx"></label>
                </div>
            </section>

            <section class="checkout-card checkout-address-card">
                <div class="checkout-card-heading"><span class="checkout-card-number">03</span><div><h2>نشانی و کد پستی</h2><p>اطلاعات تحویل سفارش را وارد کنید.</p></div></div>
                <div class="checkout-address-fields" id="checkout-shipping-fields">
                    <label class="checkout-field" id="checkout-address-field"><span>نشانی کامل تحویل <b id="address-required-mark">*</b></span><textarea name="shipping_address" id="shipping-address" rows="3" maxlength="1500" placeholder="استان، شهر، خیابان، کوچه، پلاک و واحد">{{ old('shipping_address', $cardTransferCheckout['shipping_address'] ?? '') }}</textarea><small id="checkout-address-hint">لطفاً نشانی دقیق برای تحویل سفارش را وارد کنید.</small></label>
                    <label class="checkout-field" id="checkout-postal-field"><span>کد پستی <small>۱۰ رقم</small></span><input name="postal_code" id="postal-code" value="{{ old('postal_code', $cardTransferCheckout['postal_code'] ?? '') }}" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" placeholder="کد پستی ۱۰ رقمی"></label>
                </div>
                <div class="checkout-field checkout-pickup-branch" id="checkout-pickup-branch" hidden>
                    <span>انتخاب شعبه جهت دریافت سفارش <b>*</b></span>
                    <select id="pickup-branch-select" aria-label="انتخاب شعبه">
                        @foreach($pickupBranches as $branch)
                            <option value="{{ $branch->id }}" data-price="{{ (int) $branch->price_toman }}" @selected((int)$selectedDeliveryOption->id === (int)$branch->id)>{{ $branch->name }}{{ $branch->description ? ' — '.$branch->description : '' }}</option>
                        @endforeach
                    </select>
                    <small>سفارش را از شعبه انتخاب‌شده تحویل بگیرید.</small>
                    @if($requiresPickupUnit)
                        <label class="checkout-field" style="margin-top:12px">
                            <span>شعبه مقصد برای تحویل سفارش <b>*</b></span>
                            <select id="pickup-unit-select" name="pickup_business_unit_id" aria-label="شعبه مقصد تحویل حضوری">
                                <option value="">انتخاب شعبه</option>
                                @foreach($businessUnits as $unit)
                                    <option value="{{ $unit->id }}" @selected((int) old('pickup_business_unit_id', $cardTransferCheckout['pickup_business_unit_id'] ?? 0) === (int) $unit->id)>{{ $unit->name }}</option>
                                @endforeach
                            </select>
                            <small>اگر کالایی در این شعبه موجود نباشد، از واحدهای دیگر به این شعبه منتقل می‌شود.</small>
                        </label>
                    @endif
                </div>
            </section>
        </div>

        <section class="checkout-card delivery-choice-card">
            <div class="checkout-card-heading"><span class="checkout-card-number">04</span><div><h2>روش دریافت سفارش</h2><p>هزینه دریافت با انتخاب روش مناسب محاسبه می‌شود.</p></div></div>
            <input type="hidden" name="delivery_option_id" id="delivery-option-id" value="{{ $selectedDeliveryOption->id }}">
            <div class="delivery-choice-list" role="radiogroup" aria-label="روش دریافت سفارش">
                @foreach($shippingOptions as $option)
                    @php
                        $optionShipping = ($freeShippingThreshold > 0 && $subtotal >= $freeShippingThreshold) ? 0 : (int) $option->price_toman;
                        $isSelected = $selectedDeliveryOption->type === 'shipping' && (int) $selectedDeliveryOption->id === (int) $option->id;
                    @endphp
                    <label class="delivery-choice" data-delivery-choice>
                        <input type="radio" name="delivery_mode" value="shipping" data-option-id="{{ $option->id }}" data-price="{{ $optionShipping }}" @checked($isSelected) @if($loop->first && $selectedDeliveryOption->type === 'shipping') autofocus @endif>
                        <span class="delivery-choice-copy">{{ $option->name }}</span>
                    </label>
                @endforeach
                @if($pickupBranches->isNotEmpty())
                    <label class="delivery-choice" data-delivery-choice>
                        <input type="radio" name="delivery_mode" value="pickup" data-price="0" @checked($selectedDeliveryOption->type === 'pickup')>
                        <span class="delivery-choice-copy">تحویل حضوری</span>
                    </label>
                @endif
            </div>
            @if($freeShippingThreshold > 0)
                <p class="delivery-free-note">با خرید بالای {{ number_format($freeShippingThreshold) }} تومان، هزینه روش‌های ارسال مشمول طرح رایگان می‌شود.</p>
            @endif
            <label class="checkout-field checkout-notes-field" style="margin-top:16px"><span>توضیحات سفارش <small>اختیاری</small></span><textarea name="notes" rows="2" maxlength="1000" placeholder="اگر نکته‌ای درباره سفارش دارید بنویسید.">{{ old('notes', $cardTransferCheckout['notes'] ?? '') }}</textarea></label>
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

    const modeChoices = [...form.querySelectorAll('input[name="delivery_mode"]')];
    const shippingChoices = [...form.querySelectorAll('input[name="delivery_mode"][value="shipping"]')];
    const pickupChoice = form.querySelector('input[name="delivery_mode"][value="pickup"]');
    const deliveryOptionInput = document.getElementById('delivery-option-id');
    const pickupBranch = document.getElementById('checkout-pickup-branch');
    const pickupBranchSelect = document.getElementById('pickup-branch-select');
    const pickupUnitSelect = document.getElementById('pickup-unit-select');
    const requiresPickupUnit = @json($requiresPickupUnit);
    const shippingFields = document.getElementById('checkout-shipping-fields');
    const address = document.getElementById('shipping-address');
    const postal = document.getElementById('postal-code');
    const shippingOutput = document.getElementById('checkout-shipping-price');
    const totalOutput = document.getElementById('checkout-grand-total');
    const choices = [...form.querySelectorAll('[data-delivery-choice]')];
    const couponDeliveryOptions = [...document.querySelectorAll('.coupon-delivery-option')];
    const subtotal = {{ (int) $subtotal }};
    const discount = {{ (int) $discount }};
    const freeShippingThreshold = {{ (int) $freeShippingThreshold }};
    const money = value => new Intl.NumberFormat('en-US').format(value) + ' تومان';

    function selectedShippingChoice() {
        return form.querySelector('input[name="delivery_mode"][value="shipping"]:checked');
    }

    function refresh() {
        const mode = form.querySelector('input[name="delivery_mode"]:checked');
        if (!mode) return;

        let optionId = '';
        let deliveryFee = 0;
        const isPickup = mode.value === 'pickup';

        if (isPickup) {
            const branchOption = pickupBranchSelect?.selectedOptions?.[0];
            optionId = pickupBranchSelect?.value || '';
            deliveryFee = Number(branchOption?.dataset.price || 0);
        } else {
            optionId = mode.dataset.optionId || '';
            deliveryFee = Number(mode.dataset.price || 0);
        }

        deliveryOptionInput.value = optionId;
        couponDeliveryOptions.forEach(input => input.value = optionId);

        if (shippingOutput) shippingOutput.textContent = deliveryFee > 0 ? money(deliveryFee) : 'رایگان';
        if (totalOutput) totalOutput.innerHTML = new Intl.NumberFormat('en-US').format(Math.max(0, subtotal + deliveryFee - discount)) + ' <small>تومان</small>';

        shippingFields.hidden = isPickup;
        pickupBranch.hidden = !isPickup;
        address.required = !isPickup;
        postal.required = false;
        address.disabled = isPickup;
        postal.disabled = isPickup;
        choices.forEach(choice => choice.classList.toggle('is-selected', choice.querySelector('input')?.checked === true));

        if (isPickup) {
            const branchOption = pickupBranchSelect?.selectedOptions?.[0];
            pickupBranchSelect?.setAttribute('required', 'required');
            if (pickupUnitSelect && requiresPickupUnit) {
                pickupUnitSelect.disabled = false;
                pickupUnitSelect.setAttribute('required', 'required');
            }
            if (branchOption?.value) deliveryOptionInput.value = branchOption.value;
        } else {
            pickupBranchSelect?.removeAttribute('required');
            if (pickupUnitSelect) {
                pickupUnitSelect.removeAttribute('required');
                pickupUnitSelect.disabled = true;
            }
        }
    }

    modeChoices.forEach(radio => radio.addEventListener('change', refresh));
    pickupBranchSelect?.addEventListener('change', refresh);
    form.addEventListener('change', event => {
        if (event.target.matches('input[name="delivery_mode"], #pickup-branch-select')) refresh();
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
