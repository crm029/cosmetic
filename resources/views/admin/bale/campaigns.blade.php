@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top">
  <div><span class="eyebrow">BALE MARKETING</span><h1>کمپین‌های بله</h1><p>ارسال اطلاعیه و تخفیف فقط برای افرادی که ربات را شروع کرده و عضویت تبلیغاتی را فعال کرده‌اند.</p></div>
  <a class="text-link" href="{{ route('admin.settings') }}">بازگشت به تنظیمات ←</a>
 </div>
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="admin-panel" style="padding:20px;margin-bottom:24px">
  <h2>ساخت کمپین جدید</h2>
  <p>اعضای فعال تبلیغاتی: <strong>{{ number_format($subscribers) }}</strong></p>
  <form method="POST" action="{{ route('admin.bale.campaigns.store') }}" class="form-grid">
   @csrf
   <label>عنوان کمپین<input name="title" required maxlength="160" value="{{ old('title') }}"></label>
   <label>متن پیام<textarea name="message" required maxlength="3000" rows="5">{{ old('message') }}</textarea></label>
   <label>محصول مرتبط (اختیاری)
    <select name="product_id">
     <option value="">بدون محصول مشخص</option>
     @foreach($products as $product)
      <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }} — {{ number_format($product->price) }} تومان</option>
     @endforeach
    </select>
   </label>
   <label>عنوان تخفیف (اختیاری)<input name="discount_label" maxlength="120" value="{{ old('discount_label') }}" placeholder="مثلاً ۲۰٪ تخفیف تا پایان هفته"></label>
   <label>لینک تصویر (اختیاری، HTTPS)<input type="url" name="image_url" value="{{ old('image_url') }}" placeholder="https://..."></label>
   <label>زمان ارسال (اختیاری)<input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}"></label>
   <p class="settings-hint">قبل از ارسال، متن و محصول انتخابی را بررسی کن. ارسال فقط برای مشترکان دارای رضایت فعال انجام می‌شود.</p>
   <button class="button button-dark" type="submit">ثبت و زمان‌بندی کمپین</button>
  </form>
 </div>
 <div class="admin-panel">
  <h2 style="padding:18px 18px 0">سوابق کمپین‌ها</h2>
  <div class="admin-table">
   <div class="admin-row"><strong>عنوان</strong><strong>وضعیت</strong><strong>ارسال موفق</strong><strong>ناموفق</strong><strong>زمان</strong></div>
   @forelse($campaigns as $campaign)
    <div class="admin-row"><span>{{ $campaign->title }}</span><span>{{ $campaign->status }}</span><span>{{ number_format($campaign->sent_count) }}</span><span>{{ number_format($campaign->failed_count) }}</span><span>{{ $campaign->scheduled_at ?: $campaign->created_at }}</span></div>
   @empty
    <div class="admin-row"><span>هنوز کمپینی ثبت نشده است.</span></div>
   @endforelse
  </div>
  <div class="pagination-wrap">{{ $campaigns->links() }}</div>
 </div>
</section>
@endsection
