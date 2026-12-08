@extends('layouts.app')

@section('content')
@php
    $history = $order->statusHistory->sortBy('created_at')->values();
    $historyAt = fn (string $status) => $history->firstWhere('to_status', $status);
    $hasStatus = fn (array $statuses) => in_array($order->status, $statuses, true)
        || $history->contains(fn ($entry) => in_array($entry->to_status, $statuses, true));
    $paid = in_array($order->payment_status, ['paid', 'refunded'], true);
    $isPickup = $order->shipping_method === 'pickup';
    $currentStatus = [
        'pending' => 'در انتظار پرداخت',
        'processing' => 'در حال آماده‌سازی',
        'handed_to_shipping' => 'تحویل واحد ارسال',
        'shipped' => 'ارسال شده',
        'delivered' => 'تحویل شده',
        'cancelled' => $order->payment_status === 'refunded' ? 'بازپرداخت شده' : 'لغو شده',
        'paid_stock_issue' => 'نیازمند بررسی موجودی',
        'refund_required' => 'در انتظار بررسی بازپرداخت',
    ][$order->status] ?? $order->status;
    $paymentStatus = [
        'paid' => 'پرداخت موفق',
        'unpaid' => 'پرداخت نشده',
        'failed' => 'ناموفق',
        'refunded' => 'بازپرداخت شده',
    ][$order->payment_status] ?? $order->payment_status;
    $timeline = [
        [
            'title' => 'ثبت سفارش',
            'description' => 'سفارش شما با موفقیت در طاها کازمتیک ثبت شد.',
            'done' => true,
            'date' => $order->created_at,
        ],
        [
            'title' => 'تأیید پرداخت',
            'description' => $paid ? 'پرداخت توسط درگاه تأیید شده است.' : ($order->status === 'cancelled' ? 'این سفارش بدون پرداخت لغو شده است.' : 'پس از تکمیل پرداخت، این مرحله ثبت می‌شود.'),
            'done' => $paid,
            'date' => $order->paid_at,
            'cancelled' => !$paid && $order->status === 'cancelled',
        ],
        [
            'title' => 'آماده‌سازی و بسته‌بندی',
            'description' => 'سفارش برای ارسال یا تحویل حضوری آماده می‌شود.',
            'done' => $hasStatus(['processing', 'handed_to_shipping', 'shipped', 'delivered']),
            'date' => $historyAt('processing')?->created_at,
        ],
    ];
    if (!$isPickup) {
        $timeline[] = [
            'title' => 'تحویل به واحد ارسال',
            'description' => 'بسته به واحد ارسال تحویل داده می‌شود.',
            'done' => $hasStatus(['handed_to_shipping', 'shipped', 'delivered']),
            'date' => $historyAt('handed_to_shipping')?->created_at,
        ];
        $timeline[] = [
            'title' => 'ارسال سفارش',
            'description' => $order->tracking_code ? 'کد رهگیری مرسوله در اطلاعات ارسال درج شده است.' : 'پس از تحویل مرسوله به شرکت حمل، این مرحله ثبت می‌شود.',
            'done' => $hasStatus(['shipped', 'delivered']),
            'date' => $order->shipped_at ?? $historyAt('shipped')?->created_at,
        ];
    }
    $timeline[] = [
        'title' => $isPickup ? 'تحویل حضوری' : 'تحویل به مشتری',
        'description' => 'با ثبت تحویل سفارش، این مرحله تکمیل می‌شود.',
        'done' => $order->status === 'delivered' || $hasStatus(['delivered']),
        'date' => $order->delivered_at ?? $historyAt('delivered')?->created_at,
    ];
@endphp

<section class="order-receipt-page">
    <div class="receipt-topbar">
        <a class="receipt-brand" href="{{ route('home') }}">TAHA COSMETIC</a>
        <button class="receipt-print" type="button" id="receipt-print">چاپ / ذخیره فاکتور</button>
    </div>

    <header class="receipt-hero">
        <div>
            <span class="eyebrow">ORDER INVOICE</span>
            <h1>فاکتور و پیگیری سفارش</h1>
            <p>شماره سفارش: <strong dir="ltr">{{ $order->order_number }}</strong></p>
            <p>تاریخ ثبت: {{ $order->created_at?->format('Y/m/d - H:i') }}</p>
            <span class="receipt-status-pill {{ $paid ? 'is-success' : ($order->status === 'cancelled' ? 'is-danger' : 'is-warning') }}">
                {{ $currentStatus }} · {{ $paymentStatus }}
            </span>
        </div>
        <div class="receipt-total">
            <span>مبلغ نهایی سفارش</span>
            <strong>{{ number_format($order->total) }} <small>تومان</small></strong>
        </div>
    </header>

    @if($order->status === 'refund_required')
        <div class="receipt-alert">پرداخت با موفقیت انجام شده، اما سفارش پیش از نهایی‌شدن لغو شده است. وضعیت بازپرداخت توسط پشتیبانی در حال بررسی است.</div>
    @elseif($order->status === 'paid_stock_issue')
        <div class="receipt-alert">پرداخت شما تأیید شده است؛ سفارش برای بررسی موجودی در صف پیگیری پشتیبانی قرار دارد.</div>
    @elseif($order->payment_status === 'refunded')
        <div class="receipt-alert">بازپرداخت این سفارش ثبت شده است. در صورت نیاز به جزئیات بیشتر با پشتیبانی تماس بگیرید.</div>
    @elseif($order->status === 'cancelled')
        <div class="receipt-alert">این سفارش لغو شده است. اگر مبلغی از حساب شما کسر شده و وضعیت پرداخت در این فاکتور به‌روز نیست، با پشتیبانی تماس بگیرید.</div>
    @endif

    <div class="receipt-grid">
        <section class="receipt-panel">
            <h2>مراحل سفارش</h2>
            <ol class="receipt-timeline">
                @foreach($timeline as $step)
                    <li class="{{ $step['done'] ? 'is-complete' : '' }} {{ !empty($step['cancelled']) ? 'is-current' : '' }}">
                        <span class="receipt-timeline-marker" aria-hidden="true">{{ $step['done'] ? '✓' : (!empty($step['cancelled']) ? '×' : '•') }}</span>
                        <div class="receipt-timeline-copy">
                            <strong>{{ $step['title'] }}</strong>
                            <p>{{ $step['description'] }}</p>
                            @if($step['date'])
                                <time>{{ $step['date']->format('Y/m/d - H:i') }}</time>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="receipt-panel">
            <h2>اطلاعات سفارش</h2>
            <div class="receipt-info-list">
            @if($order->payment_method === 'card_to_card' && $order->payment_status === 'unpaid')
                <div class="receipt-info-row"><span>روش پرداخت</span><strong>کارت‌به‌کارت</strong></div>
                @if($integrationSettings->card_to_card_number)
                    <div class="receipt-info-row"><span>کارت اول · {{ $integrationSettings->card_to_card_holder }}</span><strong dir="ltr">{{ $integrationSettings->card_to_card_number }}</strong></div>
                    @if($integrationSettings->card_to_card_iban)
                        <div class="receipt-info-row"><span>شبای کارت اول</span><strong dir="ltr">{{ $integrationSettings->card_to_card_iban }}</strong></div>
                    @endif
                @endif
                @if($integrationSettings->card_to_card2_number)
                    <div class="receipt-info-row"><span>کارت دوم · {{ $integrationSettings->card_to_card2_holder }}</span><strong dir="ltr">{{ $integrationSettings->card_to_card2_number }}</strong></div>
                    @if($integrationSettings->card_to_card2_iban)
                        <div class="receipt-info-row"><span>شبای کارت دوم</span><strong dir="ltr">{{ $integrationSettings->card_to_card2_iban }}</strong></div>
                    @endif
                @endif
            @endif

                <div class="receipt-info-row"><span>نام خریدار</span><strong>{{ $order->customer_name }}</strong></div>
                <div class="receipt-info-row"><span>موبایل خریدار</span><strong dir="ltr">{{ $order->mobile }}</strong></div>
                <div class="receipt-info-row"><span>نام گیرنده</span><strong>{{ $order->recipient_name ?: $order->customer_name }}</strong></div>
                <div class="receipt-info-row"><span>موبایل گیرنده</span><strong dir="ltr">{{ $order->recipient_mobile ?: $order->mobile }}</strong></div>
                <div class="receipt-info-row"><span>روش دریافت</span><strong>{{ $order->delivery_option_name ?: ($isPickup ? 'تحویل حضوری' : 'ارسال با پست / پیک') }}</strong></div>
                @if($order->delivery_option_description)
                    <div class="receipt-info-row"><span>توضیحات دریافت</span><strong>{{ $order->delivery_option_description }}</strong></div>
                @endif
                @if(!$isPickup)
                    <div class="receipt-info-row"><span>نشانی تحویل</span><strong>{{ $order->shipping_address }}</strong></div>
                    @if($order->postal_code)<div class="receipt-info-row"><span>کد پستی</span><strong dir="ltr">{{ $order->postal_code }}</strong></div>@endif
                @endif
                @if($order->shipping_carrier)
                    <div class="receipt-info-row"><span>شرکت حمل</span><strong>{{ $order->shipping_carrier }}</strong></div>
                @endif
                @if($order->tracking_code)
                    <div class="receipt-info-row"><span>کد رهگیری مرسوله</span><strong class="receipt-reference">{{ $order->tracking_code }}</strong></div>
                @endif
                @if($order->payment_ref_id)
                    <div class="receipt-info-row"><span>کد پیگیری پرداخت</span><strong class="receipt-reference">{{ $order->payment_ref_id }}</strong></div>
                @endif
                @if($order->email)
                    <div class="receipt-info-row"><span>ایمیل</span><strong>{{ $order->email }}</strong></div>
                @endif
            </div>
        </section>

        <section class="receipt-panel">
            <h2>اقلام سفارش</h2>
            <div class="receipt-items">
                @foreach($order->items as $item)
                    <div class="receipt-item">
                        <div>
                            <div class="receipt-item-name">{{ $item->product_name }}</div>
                            @if($item->variant_name)<span class="receipt-item-meta">{{ $item->variant_name }}</span>@endif
                            <span class="receipt-item-meta">{{ number_format($item->unit_price) }} تومان × {{ $item->quantity }}</span>
                        </div>
                        <strong class="receipt-item-price">{{ number_format($item->line_total) }} تومان</strong>
                    </div>
                @endforeach
            </div>
            <div class="receipt-summary">
                <div class="receipt-summary-row"><span>جمع کالاها</span><strong>{{ number_format($order->subtotal) }} تومان</strong></div>
                @if((int) $order->discount_amount > 0)
                    <div class="receipt-summary-row"><span>تخفیف @if($order->coupon_code) ({{ $order->coupon_code }}) @endif</span><strong>− {{ number_format($order->discount_amount) }} تومان</strong></div>
                @endif
                <div class="receipt-summary-row"><span>هزینه ارسال</span><strong>{{ number_format($order->shipping_amount) }} تومان</strong></div>
                <div class="receipt-summary-row is-total"><span>مبلغ قابل پرداخت</span><strong>{{ number_format($order->total) }} تومان</strong></div>
            </div>
        </section>

        <section class="receipt-panel">
            <h2>وضعیت مالی</h2>
            <div class="receipt-info-list">
                <div class="receipt-info-row"><span>وضعیت پرداخت</span><strong>{{ $paymentStatus }}</strong></div>
                @if($order->paid_at)
                    <div class="receipt-info-row"><span>زمان تأیید پرداخت</span><strong>{{ $order->paid_at->format('Y/m/d - H:i') }}</strong></div>
                @endif
                @if($order->payment_status === 'refunded')
                    <div class="receipt-info-row"><span>شماره مرجع بازپرداخت</span><strong class="receipt-reference">{{ $order->refund_ref_id ?: 'ثبت نشده' }}</strong></div>
                    @if($order->refunded_at)
                        <div class="receipt-info-row"><span>زمان بازپرداخت</span><strong>{{ $order->refunded_at->format('Y/m/d - H:i') }}</strong></div>
                    @endif
                @endif
            </div>
        </section>
    </div>


    @if($order->payment_method === 'card_to_card' && $order->payment_status === 'unpaid')
        <section class="receipt-panel" style="margin-top:24px">
            <h2>پرداخت کارت‌به‌کارت</h2>
            <p>وضعیت رسید: {{ ['pending'=>'در انتظار بررسی','approved'=>'تأییدشده','rejected'=>'ردشده'][$order->receipt_status] ?? 'رسید ثبت نشده' }}</p>
            @if($order->receipt_review_note)<p>{{ $order->receipt_review_note }}</p>@endif
            @if($order->receipt_status !== 'pending')
                <form method="POST" enctype="multipart/form-data" action="{{ URL::temporarySignedRoute('orders.card-transfer.receipt', now()->addDay(), ['order'=>$order->order_number]) }}">
                    @csrf
                    <label>تصویر یا PDF رسید (حداکثر ۵ مگابایت)<input type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf" required></label>
                    <button class="button button-dark" type="submit">ارسال رسید پرداخت</button>
                </form>
            @else
                <p>رسید شما برای بررسی ارسال شده است.</p>
            @endif
        </section>
    @endif
    <div class="receipt-actions">
        <a class="button button-dark" href="{{ route('shop') }}">ادامه خرید <span>←</span></a>
        <a class="receipt-back-link" href="{{ route('orders.track') }}">پیگیری سایر سفارش‌ها</a>
    </div>
</section>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.getElementById('receipt-print')?.addEventListener('click', () => window.print());
</script>
@endsection
