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

        <span class="eyebrow">PAYMENT RESULT</span>

        <h1>
            @if($resultStatus === 'success') پرداخت موفق
            @elseif($resultStatus === 'cancelled') پرداخت لغو شد
            @elseif($resultStatus === 'refunded') سفارش بازپرداخت شده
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

        <div class="payment-result-actions">
            <a class="button button-dark" href="{{ route('shop') }}">بازگشت به فروشگاه <span>←</span></a>
            <a class="payment-result-secondary" href="{{ route('orders.track') }}">پیگیری سفارش</a>
        </div>

        <small class="payment-result-support">در صورت وجود مغایرت در وضعیت پرداخت، شماره سفارش را برای پشتیبانی نگه دارید.</small>
    </div>
</section>
@endsection
