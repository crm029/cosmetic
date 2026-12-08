@extends('layouts.app')


@push('head')
<style>
.receipt-print-document{display:none}
@media print{
    @page{size:A4;margin:8mm}
    html,body{width:auto!important;height:auto!important;margin:0!important;padding:0!important;background:#fff!important}
    body{font-family:"Vazirmatn",sans-serif!important;color:#111!important;background:#fff!important;-webkit-print-color-adjust:economy!important;print-color-adjust:economy!important}
    .taha-announcement,.taha-header,.announcement,.site-header,.taha-footer,.site-footer,.global-notice,.order-receipt-page{display:none!important}
    main{display:block!important;width:100%!important;margin:0!important;padding:0!important}
    .receipt-print-document{display:block!important;width:100%;margin:0 auto;padding:0;font-size:9px;line-height:1.55;direction:rtl;color:#111!important;background:#fff!important}
    .receipt-print-document *{box-sizing:border-box;color:#111!important;background-color:transparent!important;box-shadow:none!important;text-shadow:none!important}
    .receipt-print-head{display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #111;padding-bottom:7px;margin-bottom:7px}
    .receipt-print-logo{display:block;max-width:145px;max-height:58px;object-fit:contain;object-position:right center;filter:grayscale(1)!important}
    .receipt-print-store-name{font-size:18px;font-weight:800}
    .receipt-print-store-caption{font-size:8px}
    .receipt-print-title{text-align:left}
    .receipt-print-title strong{display:block;font-size:15px}
    .receipt-print-title span{font-size:8px}
    .receipt-print-section{border:1px solid #555;border-radius:0;padding:5px 7px;margin-bottom:5px;break-inside:avoid;page-break-inside:avoid}
    .receipt-print-section-title{font-size:10px;font-weight:800;padding-bottom:3px;margin-bottom:5px;border-bottom:1px solid #777}
    .receipt-print-grid{display:grid;gap:5px 10px;align-items:baseline}
    .receipt-print-cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}
    .receipt-print-cols-3{grid-template-columns:repeat(3,minmax(0,1fr))}
    .receipt-print-cols-4{grid-template-columns:repeat(4,minmax(0,1fr))}
    .receipt-print-field{display:flex;align-items:baseline;gap:4px;min-width:0;font-size:9px}
    .receipt-print-label{font-weight:400;flex-shrink:0}
    .receipt-print-value{font-weight:700;min-width:0;overflow-wrap:anywhere}
    .receipt-print-address{margin-top:5px}
    .receipt-print-table{width:100%;border-collapse:collapse;font-size:9px}
    .receipt-print-table th,.receipt-print-table td{border:1px solid #555;padding:5px 6px;text-align:right}
    .receipt-print-table th{background:#eee!important;font-weight:700}
    .receipt-print-table .center{text-align:center}
    .receipt-print-table .left{text-align:left}
    .receipt-print-product-name{font-weight:700}
    .receipt-print-variant{display:block;font-size:7px}
    .receipt-print-money td{border:0;border-bottom:1px solid #aaa;padding:4px}
    .receipt-print-money td:last-child{text-align:left;font-weight:700}
    .receipt-print-money .is-final td{background:#eee!important;font-weight:800;font-size:11px;border:1px solid #111;padding:6px}
    .receipt-print-footer{display:flex;justify-content:space-between;border-top:1px solid #555;margin-top:8px;padding-top:5px;font-size:8px}
}
</style>
@endpush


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


@php
    $seller = $storeSettings;
    $printPaymentMethod = match ($order->payment_method) {
        'card_to_card' => 'کارت‌به‌کارت',
        'zarinpal', 'online' => 'پرداخت آنلاین',
        default => $order->payment_method ?: 'ثبت نشده',
    };
    $printPaymentGateway = in_array($order->payment_method, ['zarinpal', 'online'], true)
        ? 'زرین‌پال'
        : ($order->payment_method === 'card_to_card' ? 'کارت‌به‌کارت' : '—');
@endphp

<!-- نسخه مخصوص چاپ فاکتور؛ اطلاعات از سفارش و تنظیمات واقعی فروشگاه خوانده می‌شود -->
<div class="receipt-print-document">

    <header class="receipt-print-head">
        <div>
            @if($seller->logo_path)
                <img class="receipt-print-logo" src="{{ asset('storage/'.$seller->logo_path) }}" alt="{{ $seller->store_name }}">
            @else
                <div class="receipt-print-store-name">{{ $seller->store_name }}</div>
            @endif
            <div class="receipt-print-store-caption">فروشگاه اینترنتی محصولات آرایشی و بهداشتی</div>
        </div>
        <div class="receipt-print-title">
            <strong>فاکتور فروش</strong>
            <span>نسخه مشتری</span>
        </div>
    </header>

    <section class="receipt-print-section">
        <div class="receipt-print-grid receipt-print-cols-2">
            <div class="receipt-print-field">
                <span class="receipt-print-label">شماره فاکتور:</span>
                <span class="receipt-print-value" dir="ltr">{{ $order->order_number }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">تاریخ ثبت:</span>
                <span class="receipt-print-value">{{ $order->created_at?->format('Y/m/d - H:i') }}</span>
            </div>
        </div>
    </section>

    <section class="receipt-print-section">
        <div class="receipt-print-section-title">اطلاعات فروشنده</div>
        <div class="receipt-print-grid receipt-print-cols-3">
            <div class="receipt-print-field">
                <span class="receipt-print-label">نام فروشگاه:</span>
                <span class="receipt-print-value">{{ $seller->store_name }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">شماره تماس:</span>
                <span class="receipt-print-value" dir="ltr">{{ $seller->support_mobile ?: '—' }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">ایمیل:</span>
                <span class="receipt-print-value" dir="ltr">{{ $seller->support_email ?: '—' }}</span>
            </div>
        </div>
        <div class="receipt-print-field receipt-print-address">
            <span class="receipt-print-label">نشانی فروشگاه:</span>
            <span class="receipt-print-value">{{ $seller->address ?: '—' }}</span>
        </div>
    </section>

    <section class="receipt-print-section">
        <div class="receipt-print-section-title">اطلاعات خریدار</div>
        <div class="receipt-print-grid receipt-print-cols-3">
            <div class="receipt-print-field">
                <span class="receipt-print-label">نام و نام خانوادگی:</span>
                <span class="receipt-print-value">{{ $order->customer_name }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">شماره تماس:</span>
                <span class="receipt-print-value" dir="ltr">{{ $order->mobile }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">ایمیل:</span>
                <span class="receipt-print-value" dir="ltr">{{ $order->email ?: '—' }}</span>
            </div>
        </div>

        <div class="receipt-print-section-title" style="margin-top:8px">اطلاعات گیرنده</div>
        <div class="receipt-print-grid receipt-print-cols-2">
            <div class="receipt-print-field">
                <span class="receipt-print-label">نام گیرنده:</span>
                <span class="receipt-print-value">{{ $order->recipient_name ?: $order->customer_name }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">شماره تماس گیرنده:</span>
                <span class="receipt-print-value" dir="ltr">{{ $order->recipient_mobile ?: $order->mobile }}</span>
            </div>
        </div>

        @if(!$isPickup)
            <div class="receipt-print-grid receipt-print-cols-2 receipt-print-address">
                <div class="receipt-print-field">
                    <span class="receipt-print-label">نشانی گیرنده:</span>
                    <span class="receipt-print-value">{{ $order->shipping_address ?: '—' }}</span>
                </div>
                <div class="receipt-print-field">
                    <span class="receipt-print-label">کد پستی:</span>
                    <span class="receipt-print-value" dir="ltr">{{ $order->postal_code ?: '—' }}</span>
                </div>
            </div>
        @else
            <div class="receipt-print-grid receipt-print-cols-2 receipt-print-address">
                <div class="receipt-print-field">
                    <span class="receipt-print-label">روش دریافت:</span>
                    <span class="receipt-print-value">{{ $order->delivery_option_name ?: 'تحویل حضوری' }}</span>
                </div>
                <div class="receipt-print-field">
                    <span class="receipt-print-label">محل دریافت:</span>
                    <span class="receipt-print-value">{{ $order->delivery_option_description ?: 'تحویل حضوری از شعبه' }}</span>
                </div>
            </div>
        @endif
    </section>

    <section class="receipt-print-section">
        <div class="receipt-print-section-title">مشخصات اقلام سفارش</div>
        <table class="receipt-print-table">
            <thead>
                <tr>
                    <th class="center" style="width:32px">ردیف</th>
                    <th>شرح کالا</th>
                    <th class="center" style="width:50px">تعداد</th>
                    <th class="left" style="width:112px">قیمت واحد (تومان)</th>
                    <th class="left" style="width:118px">مبلغ کل (تومان)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td class="center">{{ $loop->iteration }}</td>
                        <td>
                            <span class="receipt-print-product-name">{{ $item->product_name }}</span>
                            @if($item->variant_name)
                                <span class="receipt-print-variant">{{ $item->variant_name }}</span>
                            @endif
                        </td>
                        <td class="center">{{ number_format($item->quantity) }}</td>
                        <td class="left">{{ number_format($item->unit_price) }}</td>
                        <td class="left">{{ number_format($item->line_total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="receipt-print-section">
        <div class="receipt-print-section-title">نحوه پرداخت</div>
        <div class="receipt-print-grid receipt-print-cols-4">
            <div class="receipt-print-field">
                <span class="receipt-print-label">روش پرداخت:</span>
                <span class="receipt-print-value">{{ $printPaymentMethod }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">درگاه:</span>
                <span class="receipt-print-value">{{ $printPaymentGateway }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">وضعیت:</span>
                <span class="receipt-print-value">{{ $paymentStatus }}</span>
            </div>
            <div class="receipt-print-field">
                <span class="receipt-print-label">کد پیگیری:</span>
                <span class="receipt-print-value" dir="ltr">{{ $order->payment_ref_id ?: '—' }}</span>
            </div>
        </div>
    </section>

    <section class="receipt-print-section">
        <div class="receipt-print-section-title">مبلغ و جزئیات</div>
        <table class="receipt-print-table receipt-print-money">
            <tr>
                <td>جمع مبلغ کالاها</td>
                <td>{{ number_format($order->subtotal) }} تومان</td>
            </tr>
            <tr>
                <td>تخفیف @if($order->coupon_code) ({{ $order->coupon_code }}) @endif</td>
                <td>{{ number_format($order->discount_amount) }} تومان</td>
            </tr>
            <tr>
                <td>هزینه ارسال</td>
                <td>{{ number_format($order->shipping_amount) }} تومان</td>
            </tr>
            <tr class="is-final">
                <td>مبلغ نهایی سفارش</td>
                <td>{{ number_format($order->total) }} تومان</td>
            </tr>
        </table>
    </section>

    <footer class="receipt-print-footer">
        <span>از خرید شما سپاسگزاریم</span>
        <span>{{ $seller->store_name }}</span>
    </footer>

</div>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.getElementById('receipt-print')?.addEventListener('click', () => window.print());
</script>
@endsection
