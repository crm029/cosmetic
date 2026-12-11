@extends('layouts.app')
@section('content')
<section class="page-intro">
 <span class="eyebrow">ORDER CARE</span>
 <h1>پیگیری <em>سفارش</em></h1>
 <p>حتی اگر شماره سفارش را نداری یا به‌صورت مهمان خرید کرده‌ای، با شماره موبایل خریدار سفارش‌هایت را پیدا کن.</p>
</section>
<section class="section-block tracking-wrap">
 @if($errors->any())<p class="notice-error">{{ $errors->first() }}</p>@endif
 @if(session('tracking_otp_sent'))<p class="notice-info">{{ session('tracking_otp_sent') }}</p>@endif
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif

 @if(!$verifiedMobile && !(auth()->check() && !auth()->user()->isStaffAccount()))
  <div class="tracking-form-wrap">
   <h2>بازیابی سفارش با شماره موبایل</h2>
   <p>کد تأیید فقط به شماره موبایل خریدار ارسال می‌شود؛ شماره گیرنده به‌تنهایی دسترسی پیگیری ایجاد نمی‌کند.</p>
   <form method="POST" action="{{ route('orders.track.send-code') }}" class="tracking-form">
    @csrf
    <label>شماره موبایل خریدار
     <input name="mobile" value="{{ old('mobile',session('tracking_otp_mobile')) }}" inputmode="numeric" autocomplete="tel" placeholder="0912xxxxxxx" pattern="09[0-9]{9}" required>
    </label>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
     <button class="button button-dark" type="submit" name="channel" value="bale">ارسال کد از طریق بله ←</button>
     <button class="button button-light" type="submit" name="channel" value="sms">ارسال کد از طریق پیامک (۸ صبح تا ۱۰ شب)</button>
    </div>
   </form>
   @if(session('tracking_otp_mobile'))
    <form method="POST" action="{{ route('orders.track.verify-code') }}" class="tracking-form">
     @csrf
     <input type="hidden" name="mobile" value="{{ session('tracking_otp_mobile') }}">
     <label>کد شش‌رقمی تأیید
      <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required>
     </label>
     <button class="button button-dark" type="submit">تأیید و مشاهده سفارش‌ها</button>
    </form>
   @endif
  </div>
 @else
  <div class="tracking-verified">
   <p class="notice-success">شماره خریدار تأیید شد: <strong>{{ auth()->check() && !auth()->user()->isStaffAccount() ? auth()->user()->mobile : $verifiedMobile }}</strong></p>
   @if($orders->isEmpty())
    <p class="notice-info">سفارشی با این شماره موبایل پیدا نشد.</p>
   @else
    <h2>سفارش‌های شما</h2>
    @foreach($orders as $order)
     <article class="tracking-result">
      <span class="eyebrow">ORDER {{ $order->order_number }}</span>
      <h2>سفارش {{ $order->order_number }}</h2>
      <p>تاریخ ثبت: {{ $order->created_at?->format('Y/m/d H:i') }}</p>
      <p>وضعیت سفارش: <strong>{{ ['pending'=>'در انتظار پرداخت','processing'=>'در حال بسته‌بندی','handed_to_shipping'=>'تحویل واحد ارسال','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','paid_stock_issue'=>'نیازمند بررسی پشتیبانی','refund_required'=>'پرداخت موفق؛ بازپرداخت در حال بررسی'][$order->status] ?? $order->status }}</strong></p>
      <p>وضعیت پرداخت: {{ ['paid'=>'پرداخت‌شده','unpaid'=>'پرداخت‌نشده','failed'=>'ناموفق','refunded'=>'بازپرداخت‌شده'][$order->payment_status] ?? $order->payment_status }}</p>
      <div class="tracking-price-breakdown">
       <p>جمع کالاها: <strong>{{ number_format($order->subtotal) }} تومان</strong></p>
       <p>هزینه ارسال: <strong>{{ number_format($order->shipping_amount) }} تومان</strong></p>
       <p>مبلغ نهایی: <strong>{{ number_format($order->total) }} تومان</strong></p>
      </div>
      @if($order->shipping_carrier || $order->tracking_code)
       <div class="shipment-tracking"><h3>اطلاعات ارسال</h3>
        @if($order->shipping_carrier)<p>روش ارسال: {{ $order->shipping_carrier }}</p>@endif
        @if($order->tracking_code)<p>کد رهگیری: <strong>{{ $order->tracking_code }}</strong></p>@endif
        @if($order->shipped_at)<p>تاریخ ارسال: {{ $order->shipped_at->format('Y/m/d H:i') }}</p>@endif
        @if($order->delivered_at)<p>تاریخ تحویل: {{ $order->delivered_at->format('Y/m/d H:i') }}</p>@endif
       </div>
      @endif
      <div class="tracking-items"><h3>اقلام سفارش</h3>
       @foreach($order->items as $item)<p>{{ $item->product_name }} × {{ $item->quantity }} — {{ number_format($item->line_total) }} تومان</p>@endforeach
      </div>
      @if($order->payment_status!=='paid' && $order->status==='pending' && $order->payment_method==='zarinpal' && $order->payment_channel==='online')
       <form method="POST" action="{{ URL::temporarySignedRoute('orders.guest-retry',now()->addMinutes(15),['order'=>$order->order_number]) }}">
        @csrf
        <input type="hidden" name="mobile" value="{{ auth()->check() && !auth()->user()->isStaffAccount() ? auth()->user()->mobile : $verifiedMobile }}">
        <button class="button button-dark" type="submit">ادامه و تکمیل پرداخت ←</button>
       </form>
      @endif
     </article>
    @endforeach
   @endif
   @if(!auth()->check() || auth()->user()->isStaffAccount())
    <form method="POST" action="{{ route('orders.track.logout') }}">@csrf<button class="button button-light" type="submit">خروج از پیگیری</button></form>
   @endif
  </div>
 @endif
</section>
@endsection