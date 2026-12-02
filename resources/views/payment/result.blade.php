@extends('layouts.app')

@section('content')
<section class="payment-result-page">
    <div class="payment-result-card is-{{ $resultStatus }}">
        <div class="payment-result-icon" aria-hidden="true">
            @if($resultStatus === 'success') ✓
            @elseif($resultStatus === 'cancelled') ×
            @elseif($resultStatus === 'refunded') ↺
            @else !
            @endif
        </div>

        <span class="eyebrow">TAHA COSMETIC · PAYMENT</span>

        <h1>
            @if($resultStatus === 'success') پرداخت با موفقیت انجام شد
            @elseif($resultStatus === 'cancelled') پرداخت لغو شد
            @elseif($resultStatus === 'refunded') بازپرداخت سفارش ثبت شده
            @elseif($resultStatus === 'warning') پرداخت نیازمند پیگیری
            @else نتیجه پرداخت
            @endif
        </h1>

        <p class="payment-result-message">{{ $resultMessage }}</p>

        @if($order)
            <div class="payment-result-details">
                <div><span>شماره سفارش</span><strong dir="ltr">{{ $order->order_number }}</strong></div>
                <div><span>مبلغ سفارش</span><strong>{{ number_format($order->total) }} تومان</strong></div>
                @if($referenceId)
                    <div><span>کد پیگیری درگاه</span><strong dir="ltr">{{ $referenceId }}</strong></div>
                @endif
            </div>
        @endif

        @if($errors->has('payment'))
            <div class="notice-error" role="alert">{{ $errors->first('payment') }}</div>
        @endif

        @if($retryUrl)
            <form class="payment-result-retry" method="POST" action="{{ $retryUrl }}">
                @csrf
                <label class="checkout-field">
                    <span>برای پرداخت مجدد، شماره موبایل سفارش را وارد کنید</span>
                    <input name="mobile" inputmode="numeric" autocomplete="tel" pattern="09[0-9]{9}" maxlength="11" required placeholder="09xxxxxxxxx">
                </label>
                <button class="button button-dark" type="submit">تلاش مجدد برای پرداخت</button>
                <small>این لینک امن تا ۲۴ ساعت معتبر است و فقط با شماره موبایل ثبت‌شده در سفارش قابل استفاده خواهد بود.</small>
            </form>
        @endif

        <div class="payment-result-actions">
            @if($receiptUrl)
                <a class="button button-dark" href="{{ $receiptUrl }}">مشاهده فاکتور و جزئیات سفارش <span>←</span></a>
            @else
                <a class="button button-dark" href="{{ route('shop') }}">بازگشت به فروشگاه <span>←</span></a>
            @endif
        </div>

        @if($receiptUrl && in_array($resultStatus, ['success', 'warning', 'refunded'], true))
            <div class="payment-result-redirect" role="status" aria-live="polite">
                <span class="payment-result-spinner" aria-hidden="true"></span>
                <span>در حال انتقال به فاکتور سفارش تا <strong id="payment-redirect-countdown">۵</strong> ثانیه دیگر</span>
            </div>
            <script nonce="{{ request()->attributes->get('csp_nonce') }}">
                (() => {
                    const target = @json($receiptUrl);
                    let remaining = 5;
                    const counter = document.getElementById('payment-redirect-countdown');
                    const timer = window.setInterval(() => {
                        remaining -= 1;
                        if (counter) counter.textContent = new Intl.NumberFormat('fa-IR').format(Math.max(remaining, 0));
                        if (remaining <= 0) window.clearInterval(timer);
                    }, 1000);
                    window.setTimeout(() => window.location.replace(target), 5000);
                })();
            </script>
        @endif

        <small class="payment-result-support">در صورت وجود مغایرت در وضعیت پرداخت، شماره سفارش را برای پیگیری نزد خود نگه دارید.</small>
    </div>
</section>
@endsection
