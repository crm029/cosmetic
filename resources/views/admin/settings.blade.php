@extends('layouts.app')
@section('content')
<section class="admin-wrap">
<div class="admin-top"><div><span class="eyebrow">STORE CONFIGURATION</span><h1>تنظیمات فروشگاه</h1></div><a class="text-link" href="{{ route('admin.dashboard') }}">بازگشت به مدیریت ←</a></div>
@if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form class="admin-form settings-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.settings.update') }}">@csrf @method('PUT')
<h3>مشخصات فروشگاه</h3>
<label>نام فروشگاه<input name="store_name" value="{{ old('store_name',$settings->store_name) }}" maxlength="150" required></label>
<label>شعار کوتاه فروشگاه<input name="tagline" value="{{ old('tagline',$settings->tagline) }}" maxlength="255"></label>
<label class="full-field">لوگوی فروشگاه (حداکثر ۲ مگابایت)<input type="file" name="logo" accept="image/jpeg,image/png,image/webp,image/avif"></label>
@if($settings->logo_path)<img class="settings-logo-preview" src="{{ asset('storage/'.$settings->logo_path) }}" alt="{{ $settings->store_name }}"><label class="full-field"><input type="checkbox" name="remove_logo" value="1"> حذف لوگوی فعلی</label>@endif
<label>شماره پشتیبانی<input name="support_mobile" value="{{ old('support_mobile',$settings->support_mobile) }}" placeholder="09xxxxxxxxx"></label>
<label>ایمیل پشتیبانی<input type="email" name="support_email" value="{{ old('support_email',$settings->support_email) }}"></label>
<label class="full-field">نشانی فروشگاه<textarea name="address" rows="3">{{ old('address',$settings->address) }}</textarea></label>
<h3>هزینه ارسال</h3>
<label>هزینه ارسال (تومان)<input type="number" name="shipping_fee_toman" min="0" value="{{ old('shipping_fee_toman',$settings->shipping_fee_toman) }}" required></label>
<label>حداقل خرید برای ارسال رایگان (تومان)<input type="number" name="free_shipping_threshold_toman" min="0" value="{{ old('free_shipping_threshold_toman',$settings->free_shipping_threshold_toman) }}" required></label>
<p class="settings-hint full-field">اگر حداقل خرید ارسال رایگان را صفر بگذاری، ارسال رایگانِ خودکار غیرفعال می‌شود.</p>
<h3>رنگ‌بندی قالب</h3>
<label>رنگ اصلی<input type="color" name="ink_color" value="{{ old('ink_color',$settings->ink_color) }}" required></label>
<label>رنگ تأکیدی<input type="color" name="accent_color" value="{{ old('accent_color',$settings->accent_color) }}" required></label>
<button class="button button-dark" type="submit">ذخیره تنظیمات ←</button>
</form>

<section class="admin-panel integration-settings-panel">
 <h2>وضعیت سرویس‌های آنلاین</h2>
 <p class="settings-hint">مدیران فروشگاه فقط می‌توانند سرویس‌ها را روشن یا خاموش کنند. اطلاعات محرمانه فقط در اختیار سوپرادمین است.</p>
 <form method="POST" action="{{ route('admin.integrations.toggles') }}" class="admin-form">
  @csrf @method('PATCH')
  <input type="hidden" name="sms_enabled" value="0">
  <label class="full-field"><input type="checkbox" name="sms_enabled" value="1" @checked(old('sms_enabled',$integrationSettings->sms_enabled))> فعال‌سازی ارسال پیامک</label>
  <input type="hidden" name="zarinpal_enabled" value="0">
  <label class="full-field"><input type="checkbox" name="zarinpal_enabled" value="1" @checked(old('zarinpal_enabled',$integrationSettings->zarinpal_enabled))> فعال‌سازی درگاه زرین‌پال</label>
  <button class="button button-dark" type="submit">ذخیره وضعیت سرویس‌ها</button>
 </form>
</section>

@if(auth()->user()->is_super_admin)
<section class="admin-panel integration-settings-panel">
 <h2>اطلاعات اتصال سرویس‌ها · ویژه سوپرادمین</h2>
 <p class="settings-hint">رمز پیامک و مرچنت‌آیدی زرین‌پال به‌صورت رمزنگاری‌شده در دیتابیس ذخیره می‌شوند. برای حفظ مقدار قبلی، فیلد رمز را خالی بگذار.</p>
 <form method="POST" action="{{ route('admin.integrations.credentials') }}" class="admin-form">
  @csrf @method('PUT')
  <h3>پنل پیامکی 0098</h3>
  <label class="full-field">آدرس کامل API
   <input type="url" name="sms_endpoint" value="{{ old('sms_endpoint',$integrationSettings->sms_endpoint ?: 'https://www.0098vip.com/sendsmslink.aspx') }}" required maxlength="255">
  </label>
  <label>شماره فرستنده (FROM)<input name="sms_sender" value="{{ old('sms_sender',$integrationSettings->sms_sender) }}" required maxlength="50"></label>
  <label>نام کاربری (USERNAME)<input name="sms_username" value="{{ old('sms_username',$integrationSettings->sms_username) }}" required maxlength="190" autocomplete="off"></label>
  <label>رمز عبور (PASSWORD)<input type="password" name="sms_password" value="" maxlength="500" autocomplete="new-password" placeholder="{{ $integrationSettings->sms_password ? 'رمز ذخیره شده؛ برای تغییر وارد کن' : 'رمز پنل پیامکی' }}"></label>
  <label>پارامتر DOMAIN<input name="sms_domain" value="{{ old('sms_domain',$integrationSettings->sms_domain ?: '0098') }}" maxlength="20"></label>
  <p class="settings-hint full-field">دامنه API در آدرس بالا تنظیم می‌شود؛ مقدار پارامتر DOMAIN طبق مستندات 0098 برابر 0098 است.</p>
  <h3>درگاه زرین‌پال</h3>
  <label class="full-field">مرچنت‌آیدی<input type="password" name="zarinpal_merchant_id" value="" maxlength="36" autocomplete="new-password" placeholder="{{ $integrationSettings->zarinpal_merchant_id ? 'مرچنت‌آیدی ذخیره شده؛ برای تغییر وارد کن' : 'UUID مرچنت‌آیدی زرین‌پال' }}"></label>
  <label>محیط درگاه
   <select name="zarinpal_environment" required>
    <option value="sandbox" @selected(old('zarinpal_environment',$integrationSettings->zarinpal_environment)==='sandbox')>آزمایشی (Sandbox)</option>
    <option value="production" @selected(old('zarinpal_environment',$integrationSettings->zarinpal_environment)==='production')>واقعی (Production)</option>
   </select>
  </label>
  <button class="button button-dark" type="submit">ذخیره اطلاعات محرمانه</button>
 </form>
</section>
@endif
</section>
@endsection