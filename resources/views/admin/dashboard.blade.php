@extends('layouts.app')
@section('content')
<section class="admin-wrap admin-dashboard">
 <div class="admin-top"><div><span class="eyebrow">STORE CONTROL CENTER</span><h1>داشبورد فروشگاه</h1><p class="admin-dashboard-subtitle">نمای کلی عملکرد و سفارش‌های فروشگاه</p></div><a class="admin-view-store" href="{{ route('home') }}" target="_blank" rel="noopener">مشاهده فروشگاه ↗</a></div>

 <div class="admin-priority-grid">
  <a class="admin-priority-card shipment" href="{{ route('admin.orders',['status'=>'processing','payment_status'=>'paid']) }}"><span>سفارش‌های منتظر ارسال</span><strong>{{ number_format($awaitingShipmentCount) }}</strong><small>برای آماده‌سازی و ارسال پیگیری کنید ←</small></a>
  <a class="admin-priority-card attention" href="{{ route('admin.orders',['status'=>'pending']) }}"><span>سفارش‌های نیازمند رسیدگی</span><strong>{{ number_format($attentionCount) }}</strong><small>بررسی وضعیت سفارش‌ها ←</small></a>
  <a class="admin-priority-card messages" href="{{ route('admin.messages',['status'=>'unread']) }}"><span>پیام‌های خوانده‌نشده</span><strong>{{ number_format($unreadMessages) }}</strong><small>پاسخ به مشتریان ←</small></a>
 </div>

 <div class="admin-stats admin-dashboard-stats">
  <a href="{{ route('admin.products') }}"><span>کل محصولات</span><b>{{ number_format($products) }}</b></a>
  <a href="{{ route('admin.categories') }}"><span>دسته‌بندی‌ها</span><b>{{ number_format($categories) }}</b></a>
  <a href="{{ route('admin.customers') }}"><span>مشتریان</span><b>{{ number_format($customerCount) }}</b></a>
  <a href="{{ route('admin.orders',['payment_status'=>'paid']) }}"><span>کل فروش ثبت‌شده (تومان)</span><b>{{ number_format($paidRevenue) }}</b></a>
  <a href="{{ route('admin.orders',['payment_status'=>'unpaid']) }}"><span>سفارش‌های پرداخت‌نشده</span><b>{{ number_format($pendingCount) }}</b></a>
  <a href="{{ route('admin.orders') }}"><span>کل سفارش‌ها</span><b>{{ number_format($orderCount) }}</b></a>
  <a href="{{ route('admin.products',['stock_status'=>'low']) }}"><span>محصولات با موجودی کم ({{ number_format($lowStockCount) }})</span><b>{{ number_format($lowStockCount) }}</b></a>
 </div>

 <section class="admin-panel admin-chart-panel">
  <div class="admin-panel-heading"><div><span class="eyebrow">LAST 7 DAYS</span><h2>نمودار فروش هفت روز اخیر</h2></div><a href="{{ route('admin.reports') }}">گزارش کامل فروش ←</a></div>
  <div class="admin-chart">
   @foreach($salesChart as $day)
    <div class="admin-chart-column" title="{{ $day['label'] }} | {{ number_format($day['revenue']) }} تومان | {{ $day['orders'] }} سفارش">
     <strong>{{ $day['revenue'] ? number_format($day['revenue']/1000000,1).'م' : '—' }}</strong>
     <div class="admin-chart-track"><span style="height: {{ $day['revenue'] ? max(5,($day['revenue']/$maxDailyRevenue)*100) : 3 }}%"></span></div>
     <small>{{ $day['label'] }}</small>
    </div>
   @endforeach
  </div>
  <p class="admin-chart-note">مبالغ نمودار به میلیون تومان نمایش داده شده‌اند؛ فقط سفارش‌های پرداخت‌شده محاسبه شده‌اند.</p>
 </section>

 <section class="admin-panel admin-recent-panel">
  <div class="admin-panel-heading"><div><span class="eyebrow">RECENT ACTIVITY</span><h2>آخرین سفارش‌ها</h2></div><a href="{{ route('admin.orders') }}">مشاهده همه سفارش‌ها ←</a></div>
  <div class="admin-table"><div class="admin-row admin-head admin-dashboard-order-row"><span>شماره سفارش</span><span>مشتری</span><span>مبلغ</span><span>وضعیت پرداخت</span><span>وضعیت سفارش</span></div>
   @forelse($orders as $order)
    <a class="admin-row admin-dashboard-order-row" href="{{ route('admin.orders.show',$order) }}"><span>{{ $order->order_number }}</span><span>{{ $order->customer_name }}</span><span>{{ number_format($order->total) }} تومان</span><span>{{ ['paid'=>'پرداخت‌شده','unpaid'=>'پرداخت‌نشده','failed'=>'ناموفق','refunded'=>'بازپرداخت‌شده'][$order->payment_status] ?? $order->payment_status }}</span><span>{{ ['pending'=>'در انتظار','processing'=>'در حال بسته‌بندی','handed_to_shipping'=>'تحویل واحد ارسال','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','paid_stock_issue'=>'مشکل موجودی','refund_required'=>'نیازمند بازپرداخت'][$order->status] ?? $order->status }}</span></a>
   @empty<p class="admin-empty">هنوز سفارشی ثبت نشده است.</p>@endforelse
  </div>
 </section>
</section>
@endsection