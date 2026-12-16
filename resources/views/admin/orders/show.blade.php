@extends('layouts.app')
@section('content')
<section class="admin-wrap">@if($errors->any())<p class="notice-error">{{ $errors->first() }}</p>@endif<div class="admin-top"><div><span class="eyebrow">ORDER DETAILS</span><h1>{{ $order->order_number }}</h1><p><strong>نوع سفارش:</strong> {{ ($order->payment_channel ?? '') === 'in_person' ? 'فروش حضوری' : 'سفارش اینترنتی' }}</p>@if(($order->payment_channel ?? '') === 'in_person')<p><strong>ثبت‌کننده:</strong> {{ $order->seller_user_id ? \App\Models\User::find($order->seller_user_id)?->name : 'نامشخص' }}</p>@endif</div><a class="text-link" href="{{ route('admin.orders') }}">بازگشت به سفارش‌ها ←</a></div>
<div class="admin-panel"><h2>مشخصات خریدار</h2><p>{{ $order->customer_name }} — {{ $order->mobile }}</p><h2>مشخصات گیرنده و اعلان</h2><p>{{ $order->recipient_name ?: $order->customer_name }} — {{ $order->recipient_mobile ?: $order->mobile }}</p><p class="settings-hint">تمام اعلان‌های وضعیت این سفارش فقط به شماره موبایل گیرنده ارسال می‌شوند.</p><p>ایمیل: {{ $order->email ?: 'ثبت نشده' }}</p><p>تاریخ ثبت: {{ $order->created_at?->format('Y/m/d H:i') }}</p><p>نشانی ارسال: {{ $order->shipping_address }}</p>@if($order->postal_code)<p>کد پستی: {{ $order->postal_code }}</p>@endif<h2>اقلام سفارش</h2>@foreach($order->items as $item)<p>{{ $item->product_name }}@if($item->variant_name) — {{ $item->variant_name }}@endif × {{ $item->quantity }} — هر عدد {{ number_format($item->unit_price) }} تومان | جمع {{ number_format($item->line_total) }} تومان</p>@endforeach

@if($order->unitFulfillments->isNotEmpty())
<hr>
<h2>تخصیص موجودی و انتقال بین واحدها</h2>
@foreach($order->unitFulfillments as $allocation)
    <p>
        <strong>{{ $allocation->orderItem?->product_name ?? 'کالای سفارش' }}</strong>
        × {{ $allocation->quantity }}
        — مبدأ: {{ $allocation->source?->name ?? 'نامشخص' }}
        @if($allocation->destination)
            — مقصد نهایی: {{ $allocation->destination->name }}
        @endif
        — وضعیت: {{ ['reserved'=>'رزرو شده','transfer_pending'=>'در انتظار ارسال انتقال','in_transit'=>'در مسیر انتقال','transferred'=>'به مقصد رسیده','completed'=>'تکمیل شده','cancelled'=>'لغو شده'][$allocation->status] ?? $allocation->status }}
    </p>
    @if($allocation->transfer)
        <p class="settings-hint">
            حواله {{ $allocation->transfer->transfer_number }}
            — {{ ['pending'=>'در انتظار ارسال','in_transit'=>'در مسیر','received'=>'دریافت‌شده','cancelled'=>'لغوشده'][$allocation->transfer->status] ?? $allocation->transfer->status }}
        </p>
        @if(auth()->user()->hasPermission('inventory.manage') && (int) session('active_business_unit_id') === (int) $allocation->transfer->source_business_unit_id && $allocation->transfer->status === 'pending')
            <form method="POST" action="{{ route('admin.transfers.dispatch', $allocation->transfer) }}" class="order-status-form">
                @csrf
                <button class="button button-dark" type="submit">ثبت ارسال حواله از {{ $allocation->transfer->source?->name }}</button>
            </form>
        @endif
        @if(auth()->user()->hasPermission('inventory.manage') && (int) session('active_business_unit_id') === (int) $allocation->transfer->destination_business_unit_id && $allocation->transfer->status === 'in_transit')
            <form method="POST" action="{{ route('admin.transfers.receive', $allocation->transfer) }}" class="order-status-form">
                @csrf
                <button class="button button-dark" type="submit">ثبت دریافت حواله در {{ $allocation->transfer->destination?->name }}</button>
            </form>
        @endif
    @endif
@endforeach
@endif

@if($order->payment_method === 'card_to_card')
<hr><h2>رسید کارت‌به‌کارت</h2>
<p>وضعیت رسید: {{ $order->receipt_status ?: 'ثبت نشده' }}</p>
@if($order->receipt_path && auth()->user()->hasPermission('receipts.review'))
<a href="{{ route('admin.orders.receipt-file',$order) }}">مشاهده / دانلود رسید</a>
@endif
@if($order->receipt_status === 'pending' && $order->payment_status === 'unpaid' && auth()->user()->hasPermission('receipts.review'))
<form method="POST" action="{{ route('admin.orders.receipt-review',$order) }}" class="order-status-form">
@csrf
<label>یادداشت بررسی<textarea name="note" maxlength="1000"></textarea></label>
<button class="button button-dark" name="decision" value="approve" type="submit">تأیید و ثبت پرداخت</button>
<button class="button" name="decision" value="reject" type="submit">رد رسید</button>
</form>
@endif
@endif
<hr><p>جمع کالاها: {{ number_format($order->subtotal) }} تومان</p><p>روش دریافت: {{ $order->shipping_method==='pickup'?'تحویل حضوری':'ارسال با پست / پیک' }}</p><p>هزینه ارسال: {{ number_format($order->shipping_amount) }} تومان</p>@if($order->coupon_code)<p>کد تخفیف: {{ $order->coupon_code }} — مبلغ تخفیف: {{ number_format($order->discount_amount) }} تومان</p>@endif<p>جمع کل: <strong>{{ number_format($order->total) }} تومان</strong></p><p>وضعیت پرداخت: {{ ['unpaid'=>'پرداخت‌نشده','paid'=>'پرداخت‌شده','failed'=>'ناموفق','refunded'=>'بازپرداخت‌شده'][$order->payment_status] ?? $order->payment_status }}</p>
@if($order->payment_status==='refunded')<p>مرجع بازپرداخت: {{ $order->refund_ref_id }}</p><p>تاریخ ثبت بازپرداخت: {{ $order->refunded_at?->format('Y/m/d H:i') }}</p><p>یادداشت بازپرداخت: {{ $order->refund_note }}</p>@endif<p>وضعیت سفارش: {{ ['pending'=>'در انتظار','processing'=>'در حال بسته‌بندی','handed_to_shipping'=>'تحویل واحد ارسال','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','paid_stock_issue'=>'مشکل موجودی؛ نیازمند بررسی دستی','awaiting_transfer'=>'در انتظار انتقال کالا به شعبه مقصد','refund_required'=>'پرداخت موفق؛ بازپرداخت وجه نیازمند اقدام دستی'][$order->status] ?? $order->status }}</p>@if(($order->payment_channel ?? '') !== 'in_person')<div class="order-sms-status">
<p>اعلان تأیید پرداخت: {{ $order->sms_sent_at ? $order->sms_sent_at->format('Y/m/d H:i') : 'ارسال نشده' }}</p>
@if(auth()->user()->hasPermission('orders.manage') && !$order->sms_sent_at && $order->payment_status==='paid' && !in_array($order->status,['refund_required','cancelled'],true))
<form method="POST" action="{{ route('admin.orders.sms.retry',[$order,'payment']) }}">@csrf<button class="button button-dark" type="submit">تلاش مجدد اعلان پرداخت</button></form>
@endif
<p>اعلان مرحله بسته‌بندی: {{ $order->processing_sms_sent_at ? $order->processing_sms_sent_at->format('Y/m/d H:i') : 'ارسال نشده' }}</p>
@if(auth()->user()->hasPermission('orders.manage') && !$order->processing_sms_sent_at && $order->payment_status==='paid' && in_array($order->status,['processing','handed_to_shipping','shipped','delivered'],true))
<form method="POST" action="{{ route('admin.orders.sms.retry',[$order,'processing']) }}">@csrf<button class="button button-dark" type="submit">تلاش مجدد اعلان بسته‌بندی</button></form>
@endif
<p>اعلان تحویل به واحد ارسال: {{ $order->shipping_handoff_sms_sent_at ? $order->shipping_handoff_sms_sent_at->format('Y/m/d H:i') : 'ارسال نشده' }}</p>
@if(auth()->user()->hasPermission('orders.manage') && !$order->shipping_handoff_sms_sent_at && $order->payment_status==='paid' && in_array($order->status,['handed_to_shipping','shipped','delivered'],true))
<form method="POST" action="{{ route('admin.orders.sms.retry',[$order,'handoff']) }}">@csrf<button class="button button-dark" type="submit">تلاش مجدد اعلان تحویل به واحد ارسال</button></form>
@endif
<p>اعلان ارسال مرسوله: {{ $order->shipment_sms_sent_at ? $order->shipment_sms_sent_at->format('Y/m/d H:i') : 'ارسال نشده' }}</p>
@if(auth()->user()->hasPermission('orders.manage') && !$order->shipment_sms_sent_at && $order->payment_status==='paid' && in_array($order->status,['shipped','delivered'],true))
<form method="POST" action="{{ route('admin.orders.sms.retry',[$order,'shipment']) }}">@csrf<button class="button button-dark" type="submit">تلاش مجدد اعلان ارسال</button></form>
@endif
<p>اعلان تأیید تحویل: {{ $order->delivery_sms_sent_at ? $order->delivery_sms_sent_at->format('Y/m/d H:i') : 'ارسال نشده' }}</p>
@if(auth()->user()->hasPermission('orders.manage') && !$order->delivery_sms_sent_at && $order->payment_status==='paid' && $order->status==='delivered')
<form method="POST" action="{{ route('admin.orders.sms.retry',[$order,'delivery']) }}">@csrf<button class="button button-dark" type="submit">تلاش مجدد اعلان تحویل</button></form>
@endif
</div>@endif
@if(auth()->user()->hasPermission('inventory.manage') && $order->payment_status==='paid' && !$order->stock_deducted_at && $order->status!=='refund_required')
<form method="POST" action="{{ route('admin.orders.reconcile',$order) }}" class="order-status-form">
@csrf
<button class="button button-dark" type="submit">تلاش مجدد برای کسر موجودی و آماده‌سازی</button>
</form>
@endif
@if($order->status==='refund_required' && auth()->user()->hasPermission('receipts.review'))
<p class="notice-error">وجه در درگاه پرداخت شده اما سفارش قبلاً لغو شده است. ابتدا بازپرداخت را در پنل زرین‌پال انجام بده؛ سپس شماره مرجع بازپرداخت را در این بخش ثبت کن. این فرم خودش پولی مسترد نمی‌کند.</p>
<form method="POST" action="{{ route('admin.orders.refund',$order) }}" class="order-status-form">
@csrf
<label>شماره مرجع بازپرداخت درگاه<input name="refund_ref_id" maxlength="120" required></label>
<label>یادداشت / توضیح بازپرداخت<textarea name="refund_note" minlength="5" maxlength="1000" required></textarea></label>
<button class="button button-dark" type="submit">ثبت بازپرداخت انجام‌شده</button>
</form>
@endif
@if(in_array($order->status,['paid_stock_issue','refund_required','cancelled'],true))
<p class="notice-error">@if($order->status==='paid_stock_issue')تا زمان رفع مشکل موجودی، تغییر وضعیت سفارش غیرفعال است.@elseif($order->status==='refund_required')تا زمان ثبت بازپرداخت، تغییر وضعیت سفارش غیرفعال است.@else این سفارش لغو شده و امکان فعال‌سازی مجدد آن وجود ندارد.@endif</p>
@elseif(auth()->user()->hasPermission('orders.manage'))
<form method="POST" action="{{ route('admin.orders.update',$order) }}" class="order-status-form">@csrf @method('PATCH')
<label>شرکت یا روش ارسال<input name="shipping_carrier" value="{{ old('shipping_carrier',$order->shipping_carrier) }}" maxlength="100" placeholder="پست، تیپاکس، پیک فروشگاه..."></label>
<label>کد رهگیری مرسوله<input name="tracking_code" value="{{ old('tracking_code',$order->tracking_code) }}" maxlength="120"></label>
<label>وضعیت سفارش<select name="status">
@php
$statusOptions=match($order->status){
'pending'=>['pending'=>'در انتظار','processing'=>'در حال بسته‌بندی']+($order->payment_status==='paid'?[]:['cancelled'=>'لغوشده']),
'processing'=>$order->shipping_method==='pickup'?['processing'=>'در حال بسته‌بندی','delivered'=>'تحویل حضوری انجام شد']:['processing'=>'در حال بسته‌بندی','handed_to_shipping'=>'تحویل واحد ارسال'],
'handed_to_shipping'=>['handed_to_shipping'=>'تحویل واحد ارسال','shipped'=>'ارسال‌شده'],
'shipped'=>['shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده'],
'delivered'=>['delivered'=>'تحویل‌شده'],
default=>[],
};
@endphp
@foreach($statusOptions as $value=>$label)<option value="{{ $value }}" @selected($order->status===$value)>{{ $label }}</option>@endforeach
</select></label><button class="button button-dark">ذخیره وضعیت</button></form>
@else
<p class="settings-hint">این حساب فقط اجازه مشاهده جزئیات سفارش را دارد.</p>
@endif
<hr>
<section class="order-history">
    <h2>تاریخچه تغییرات سفارش</h2>
    @php
        $statusLabels = [
            'pending' => 'در انتظار پرداخت',
            'processing' => 'در حال بسته‌بندی',
            'handed_to_shipping' => 'تحویل به واحد ارسال',
            'shipped' => 'ارسال‌شده',
            'delivered' => 'تحویل‌شده',
            'cancelled' => 'لغوشده',
            'paid_stock_issue' => 'مشکل موجودی',\n            'awaiting_transfer' => 'در انتظار انتقال کالا به شعبه مقصد',
            'refund_required' => 'نیازمند بازپرداخت',
        ];
        $actorLabels = ['admin' => 'مدیر فروشگاه', 'system' => 'سیستم', 'payment_gateway' => 'درگاه پرداخت', 'customer' => 'مشتری'];
    @endphp
    @forelse($order->statusHistory as $history)
        <article class="order-history-item">
            <div class="order-history-marker"></div>
            <div>
                <strong>{{ $statusLabels[$history->to_status] ?? $history->to_status }}</strong>
                @if($history->from_status)
                    <span>از {{ $statusLabels[$history->from_status] ?? $history->from_status }}</span>
                @endif
                <p>{{ $history->note ?: 'وضعیت سفارش تغییر کرد.' }}</p>
                <small>{{ $actorLabels[$history->actor_type] ?? $history->actor_type }}@if($history->admin) — {{ $history->admin->name }}@endif · {{ $history->created_at->format('Y/m/d H:i') }}</small>
            </div>
        </article>
    @empty
        <p>هنوز تغییری برای این سفارش ثبت نشده است.</p>
    @endforelse
</section>
</div></section>
@endsection