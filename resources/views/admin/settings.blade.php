@extends('layouts.app')
@section('content')
<section class="admin-wrap">
<div class="admin-top"><div><span class="eyebrow">STORE CONFIGURATION</span><h1>تنظیمات فروشگاه</h1></div><div>@if(auth()->user()->is_super_admin)<form method="POST" action="{{ route('admin.deploy.run') }}" style="display:inline-block" onsubmit="return confirm('درخواست انتشار نسخه جدید سایت ثبت شود؟')">@csrf<button class="button button-dark" type="submit">اجرای دیپلوی ←</button></form>　@endif<a class="text-link" href="{{ route('admin.loyalty') }}">تنظیمات باشگاه مشتریان ←</a>　<a class="text-link" href="{{ route('admin.dashboard') }}">بازگشت به مدیریت ←</a></div></div>
@if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="settings-workspace" data-settings-tabs>
<nav class="settings-tabs" role="tablist" aria-label="بخش‌های تنظیمات فروشگاه">
<button type="button" class="settings-tab is-active" role="tab" aria-selected="true" aria-controls="settings-panel-store" data-settings-tab="settings-panel-store"><span>01</span> مشخصات فروشگاه</button>
<button type="button" class="settings-tab" role="tab" aria-selected="false" aria-controls="settings-panel-card" data-settings-tab="settings-panel-card"><span>02</span> کارت‌به‌کارت</button>
<button type="button" class="settings-tab" role="tab" aria-selected="false" aria-controls="settings-panel-shipping" data-settings-tab="settings-panel-shipping"><span>03</span> ارسال رایگان</button>
<button type="button" class="settings-tab" role="tab" aria-selected="false" aria-controls="settings-panel-theme" data-settings-tab="settings-panel-theme"><span>04</span> رنگ‌بندی قالب</button>
<button type="button" class="settings-tab" role="tab" aria-selected="false" aria-controls="settings-panel-delivery" data-settings-tab="settings-panel-delivery"><span>05</span> روش‌های دریافت</button>
<button type="button" class="settings-tab" role="tab" aria-selected="false" aria-controls="settings-panel-services" data-settings-tab="settings-panel-services"><span>06</span> سرویس‌های آنلاین</button>
@if(auth()->user()->is_super_admin)<button type="button" class="settings-tab" role="tab" aria-selected="false" aria-controls="settings-panel-credentials" data-settings-tab="settings-panel-credentials"><span>07</span> اطلاعات اتصال</button>@endif
</nav>
<div class="settings-tab-content">
<div class="settings-tab-panel is-active" id="settings-panel-store" role="tabpanel">
<form class="admin-form settings-form settings-main-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.settings.update') }}">
@csrf @method('PUT')

<section class="store-settings-section">
    <div class="store-settings-section-heading">
        <span class="eyebrow">STORE IDENTITY</span>
        <h3>هویت فروشگاه</h3>
        <p class="settings-hint">نام و معرفی کوتاه فروشگاه که در بخش‌های مختلف سایت نمایش داده می‌شود.</p>
    </div>
    <div class="store-settings-grid">
        <label>نام فروشگاه
            <input name="store_name" value="{{ old('store_name',$settings->store_name) }}" maxlength="150" required>
        </label>
        <label>شعار کوتاه فروشگاه
            <input name="tagline" value="{{ old('tagline',$settings->tagline) }}" maxlength="255">
        </label>
    </div>
</section>

<section class="store-settings-section">
    <div class="store-settings-section-heading">
        <span class="eyebrow">BRAND & VISUALS</span>
        <h3>هویت بصری فروشگاه</h3>
        <p class="settings-hint">لوگو در سربرگ و فوتر استفاده می‌شود؛ تصویر ویترین در بخش اصلی صفحه اول نمایش داده می‌شود.</p>
    </div>
    <div class="store-settings-grid">
        <label class="store-settings-upload">لوگوی فروشگاه
            <small>فرمت‌های JPG، PNG، WebP یا AVIF · حداکثر ۲ مگابایت</small>
            <input type="file" name="logo" accept="image/jpeg,image/png,image/webp,image/avif">
        </label>
        @if($settings->logo_path)
            <div class="store-settings-preview">
                <img class="settings-logo-preview" src="{{ asset('storage/'.$settings->logo_path) }}" alt="{{ $settings->store_name }}">
                <label class="store-settings-remove"><input type="checkbox" name="remove_logo" value="1"> حذف لوگوی فعلی</label>
            </div>
        @endif
        <label class="store-settings-upload store-settings-wide">تصویر اصلی ویترین صفحه اول
            <small>تصویر PNG با پس‌زمینه شفاف پیشنهاد می‌شود · حداکثر ۵ مگابایت</small>
            <input type="file" name="hero_image" accept="image/png">
        </label>
        @if($settings->hero_image_path)
            <div class="store-settings-preview store-settings-wide">
                <img class="settings-hero-preview" src="{{ asset('storage/'.$settings->hero_image_path) }}" alt="تصویر فعلی ویترین">
                <label class="store-settings-remove"><input type="checkbox" name="remove_hero_image" value="1"> حذف تصویر فعلی ویترین</label>
            </div>
        @endif
    </div>
</section>

<section class="store-settings-section">
    <div class="store-settings-section-heading">
        <span class="eyebrow">CONTACT INFORMATION</span>
        <h3>راه‌های ارتباطی</h3>
        <p class="settings-hint">این اطلاعات برای پشتیبانی مشتریان و نمایش در فوتر و صفحه تماس استفاده می‌شوند.</p>
    </div>
    <div class="store-settings-grid">
        <label>شماره پشتیبانی
            <input name="support_mobile" value="{{ old('support_mobile',$settings->support_mobile) }}" placeholder="09xxxxxxxxx" inputmode="numeric">
        </label>
        <label>ایمیل پشتیبانی
            <input type="email" name="support_email" value="{{ old('support_email',$settings->support_email) }}">
        </label>
        <label class="store-settings-wide">نشانی فروشگاه
            <textarea name="address" rows="3">{{ old('address',$settings->address) }}</textarea>
        </label>
    </div>
</section>

<div class="store-settings-submit">
    <button class="button button-dark" type="submit">ذخیره مشخصات فروشگاه</button>
</div>
</form>
</div>
<div class="settings-tab-panel" id="settings-panel-card" role="tabpanel" hidden>
<form class="admin-form settings-form" method="POST" action="{{ route('admin.integrations.card-to-card') }}">@csrf @method('PUT')
<h3>اطلاعات کارت‌به‌کارت</h3>
<p class="settings-hint full-field">تا دو کارت بانکی می‌توانی ثبت کنی؛ هر دو در فاکتور پرداخت کارت‌به‌کارت نمایش داده می‌شوند تا در صورت اختلال یکی، مشتری از کارت دیگر استفاده کند.</p>
<label>نام صاحب کارت اول<input name="card_to_card_holder" value="{{ old('card_to_card_holder',$integrationSettings->card_to_card_holder) }}" maxlength="160"></label>
<label>شماره کارت اول<input name="card_to_card_number" value="{{ old('card_to_card_number',$integrationSettings->card_to_card_number) }}" maxlength="24" inputmode="numeric" placeholder="۱۶ رقم"></label>
<label class="full-field">شماره شبا اول (اختیاری)<input name="card_to_card_iban" value="{{ old('card_to_card_iban',$integrationSettings->card_to_card_iban) }}" maxlength="26"></label>
<label>نام صاحب کارت دوم<input name="card_to_card2_holder" value="{{ old('card_to_card2_holder',$integrationSettings->card_to_card2_holder) }}" maxlength="160"></label>
<label>شماره کارت دوم<input name="card_to_card2_number" value="{{ old('card_to_card2_number',$integrationSettings->card_to_card2_number) }}" maxlength="24" inputmode="numeric" placeholder="۱۶ رقم"></label>
<label class="full-field">شماره شبا دوم (اختیاری)<input name="card_to_card2_iban" value="{{ old('card_to_card2_iban',$integrationSettings->card_to_card2_iban) }}" maxlength="26"></label>
<button class="button button-dark" type="submit">ذخیره اطلاعات کارت‌به‌کارت</button>
</form>
</div>
<div class="settings-tab-panel" id="settings-panel-shipping" role="tabpanel" hidden>
<form class="admin-form settings-form" method="POST" action="{{ route('admin.settings.shipping') }}">@csrf @method('PUT')
<h3>ارسال رایگان بر اساس مبلغ خرید</h3>
<label class="full-field">حداقل مبلغ خرید برای رایگان شدن روش‌های ارسال (تومان)<input type="number" name="free_shipping_threshold_toman" min="0" value="{{ old('free_shipping_threshold_toman',$settings->free_shipping_threshold_toman) }}" required></label>
<p class="settings-hint full-field">برای غیرفعال‌کردن ارسال رایگان خودکار، مقدار را صفر قرار بده. هزینه هر روش از بخش «مدیریت روش‌های دریافت» تعیین می‌شود.</p>
<button class="button button-dark" type="submit">ذخیره تنظیمات ارسال</button>
</form>
</div>
<div class="settings-tab-panel" id="settings-panel-theme" role="tabpanel" hidden>
<form class="admin-form settings-form" method="POST" action="{{ route('admin.settings.theme') }}">@csrf @method('PUT')
<h3>رنگ‌بندی قالب</h3>
<label>رنگ اصلی<input type="color" name="ink_color" value="{{ old('ink_color',$settings->ink_color) }}" required></label>
<label>رنگ تأکیدی<input type="color" name="accent_color" value="{{ old('accent_color',$settings->accent_color) }}" required></label>
<button class="button button-dark" type="submit">ذخیره رنگ‌بندی قالب ←</button>
</form>
</div>
<div class="settings-tab-panel" id="settings-panel-delivery" role="tabpanel" hidden>
<section class="admin-panel delivery-admin-panel">
 <div class="delivery-admin-heading"><div><span class="eyebrow">DELIVERY CONFIGURATION</span><h2>مدیریت روش‌های دریافت</h2><p class="settings-hint">روش‌های فعال در صفحه تسویه‌حساب مشتری نمایش داده می‌شوند. قیمت هر روش مستقل است و با انتخاب آن در مبلغ سفارش محاسبه می‌شود.</p></div></div>
 @foreach($deliveryOptions as $option)
 <form class="delivery-admin-item" method="POST" action="{{ route('admin.delivery-options.update',$option) }}">
  @csrf @method('PUT')
  <div class="delivery-admin-fields">
   <label>عنوان روش<input name="name" value="{{ $option->name }}" required maxlength="120"></label>
   <label>نوع دریافت<select name="type"><option value="shipping" @selected($option->type==='shipping')>ارسال به نشانی مشتری</option><option value="pickup" @selected($option->type==='pickup')>تحویل حضوری</option></select></label>
   <label>هزینه (تومان)<input type="number" name="price_toman" min="0" max="100000000" value="{{ $option->price_toman }}" required></label>
   <label>ترتیب نمایش<input type="number" name="sort_order" min="0" max="100000" value="{{ $option->sort_order }}"></label>
   <label class="delivery-admin-description">توضیحات کوتاه<input name="description" value="{{ $option->description }}" maxlength="255" placeholder="مثلاً تحویل ۲ تا ۴ روز کاری"></label>
   <input type="hidden" name="is_active" value="0">
   <label class="delivery-admin-active"><input type="checkbox" name="is_active" value="1" @checked($option->is_active)> نمایش به مشتری</label>
  </div>
  <div class="delivery-admin-actions"><button class="button button-dark" type="submit">ذخیره تغییرات</button></div>
 </form>
 <div class="delivery-admin-secondary">
  <form method="POST" action="{{ route('admin.delivery-options.toggle',$option) }}">@csrf @method('PATCH')<button type="submit">{{ $option->is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }}</button></form>
  <form method="POST" action="{{ route('admin.delivery-options.delete',$option) }}" onsubmit="return confirm('این روش دریافت حذف شود؟')">@csrf @method('DELETE')<button type="submit">حذف روش</button></form>
 </div>
 @endforeach
 <h3>افزودن روش دریافت جدید</h3>
 <form class="admin-form delivery-admin-create" method="POST" action="{{ route('admin.delivery-options.store') }}">
  @csrf
  <label>عنوان روش<input name="name" required maxlength="120" placeholder="مثلاً ارسال فوری با پیک"></label>
  <label>نوع دریافت<select name="type" required><option value="shipping">ارسال به نشانی مشتری</option><option value="pickup">تحویل حضوری</option></select></label>
  <label>هزینه (تومان)<input type="number" name="price_toman" min="0" max="100000000" value="0" required></label>
  <label>ترتیب نمایش<input type="number" name="sort_order" min="0" value="0"></label>
  <label class="full-field">توضیحات کوتاه<input name="description" maxlength="255" placeholder="مثلاً تحویل در روز کاری بعد"></label>
  <input type="hidden" name="is_active" value="0">
  <label class="full-field delivery-admin-active"><input type="checkbox" name="is_active" value="1" checked> بلافاصله برای مشتریان فعال شود</label>
  <button class="button button-dark" type="submit">افزودن روش دریافت</button>
 </form>
</section>
</div>
<div class="settings-tab-panel" id="settings-panel-services" role="tabpanel" hidden>
<section class="admin-panel integration-settings-panel">
 <h2>وضعیت سرویس‌های آنلاین</h2>
 <p class="settings-hint">مدیران فروشگاه فقط می‌توانند سرویس‌ها را روشن یا خاموش کنند. اطلاعات محرمانه فقط در اختیار سوپرادمین است.</p>
 <form method="POST" action="{{ route('admin.integrations.toggles') }}" class="admin-form">
  @csrf @method('PATCH')
  <input type="hidden" name="sms_enabled" value="0">
  <label class="full-field"><input type="checkbox" name="sms_enabled" value="1" @checked(old('sms_enabled',$integrationSettings->sms_enabled))> فعال‌سازی ارسال پیامک</label>
  <input type="hidden" name="card_to_card_enabled" value="0">
  <label class="full-field"><input type="checkbox" name="card_to_card_enabled" value="1" @checked(old('card_to_card_enabled',$integrationSettings->card_to_card_enabled))> فعال‌سازی پرداخت کارت‌به‌کارت</label>
  <input type="hidden" name="bale_bot_enabled" value="0">
  <label class="full-field"><input type="checkbox" name="bale_bot_enabled" value="1" @checked(old('bale_bot_enabled',$integrationSettings->bale_bot_enabled))> فعال‌سازی ربات تعاملی بله</label>
  <input type="hidden" name="zarinpal_enabled" value="0">
  <label class="full-field"><input type="checkbox" name="zarinpal_enabled" value="1" @checked(old('zarinpal_enabled',$integrationSettings->zarinpal_enabled))> فعال‌سازی درگاه زرین‌پال</label>
  <button class="button button-dark" type="submit">ذخیره وضعیت سرویس‌ها</button>
 </form>
 <form method="POST" action="{{ route('admin.integrations.sms.test') }}" class="admin-form">
  @csrf
  <h3>تست ارسال پیامک</h3>
  <p class="settings-hint">پیامک آزمایشی به شماره موبایل ثبت‌شده برای حساب مدیر فعلی در دیتابیس ارسال می‌شود.</p>
  <button class="button button-dark" type="submit">ارسال پیامک آزمایشی به شماره من</button>
 </form>
</section>

</div>
<div class="settings-tab-panel" id="settings-panel-credentials" role="tabpanel" hidden>
@if(auth()->user()->is_super_admin)
<section class="admin-panel integration-settings-panel">
 <h2>اطلاعات اتصال سرویس‌ها · ویژه سوپرادمین</h2>
 <p class="settings-hint">رمز پیامک و مرچنت‌آیدی زرین‌پال به‌صورت رمزنگاری‌شده در دیتابیس ذخیره می‌شوند. برای حفظ مقدار قبلی، فیلد رمز را خالی بگذار.</p>
 <form method="POST" action="{{ route('admin.integrations.sms.credentials') }}" class="admin-form">
  @csrf @method('PUT')
  <h3>پنل پیامکی 0098</h3>
  <label class="full-field">آدرس کامل API<input type="url" name="sms_endpoint" value="{{ old('sms_endpoint',$integrationSettings->sms_endpoint ?: 'https://www.0098vip.com/sendsmslink.aspx') }}" required maxlength="255"></label>
  <label>شماره فرستنده (FROM)<input name="sms_sender" value="{{ old('sms_sender',$integrationSettings->sms_sender) }}" required maxlength="50"></label>
  <label>نام کاربری (USERNAME)<input name="sms_username" value="{{ old('sms_username',$integrationSettings->sms_username) }}" required maxlength="190" autocomplete="off"></label>
  <label>رمز عبور (PASSWORD)<input type="password" name="sms_password" value="" maxlength="500" autocomplete="new-password" placeholder="{{ $integrationSettings->sms_password ? 'رمز ذخیره شده؛ برای تغییر وارد کن' : 'رمز پنل پیامکی' }}"></label>
  <label>پارامتر DOMAIN<input name="sms_domain" value="{{ old('sms_domain',$integrationSettings->sms_domain ?: '0098') }}" maxlength="20" required></label>
  <button class="button button-dark" type="submit">ذخیره اطلاعات پیامک</button>
 </form>
 <form method="POST" action="{{ route('admin.integrations.bale.credentials') }}" class="admin-form">
  @csrf @method('PUT')
  <h3>ربات تعاملی بله</h3>
  <label class="full-field">توکن ربات بله<input type="password" name="bale_bot_token" value="" maxlength="500" autocomplete="new-password" placeholder="{{ $integrationSettings->bale_bot_token ? 'توکن ذخیره شده؛ برای تغییر وارد کن' : 'توکن دریافتی از BotFather' }}"></label>
  <label class="full-field">کلید محرمانه وب‌هوک<input type="password" name="bale_webhook_secret" value="" minlength="32" maxlength="128" autocomplete="new-password" placeholder="{{ $integrationSettings->bale_webhook_secret ? 'کلید ذخیره شده؛ برای تغییر وارد کن' : 'یک کلید تصادفی حداقل ۳۲ کاراکتری' }}"></label>
  <button class="button button-dark" type="submit">ذخیره اطلاعات بله</button>
 </form>
 <form method="POST" action="{{ route('admin.integrations.zarinpal.credentials') }}" class="admin-form">
  @csrf @method('PUT')
  <h3>درگاه زرین‌پال</h3>
  <label class="full-field">مرچنت‌آیدی<input type="password" name="zarinpal_merchant_id" value="" maxlength="36" autocomplete="new-password" placeholder="{{ $integrationSettings->zarinpal_merchant_id ? 'مرچنت‌آیدی ذخیره شده؛ برای تغییر وارد کن' : 'UUID مرچنت‌آیدی زرین‌پال' }}"></label>
  <label>محیط درگاه<select name="zarinpal_environment" required>
   <option value="sandbox" @selected(old('zarinpal_environment',$integrationSettings->zarinpal_environment)==='sandbox')>آزمایشی (Sandbox)</option>
   <option value="production" @selected(old('zarinpal_environment',$integrationSettings->zarinpal_environment)==='production')>واقعی (Production)</option>
  </select></label>
  <button class="button button-dark" type="submit">ذخیره اطلاعات زرین‌پال</button>
 </form>
 <form method="POST" action="{{ route('admin.integrations.bale.register') }}" class="admin-form">
  @csrf
  <h3>ثبت وب‌هوک بله</h3>
  <p class="settings-hint">ابتدا توکن و کلید محرمانه را در فرم بالا ذخیره کن؛ سپس وب‌هوک را ثبت یا به‌روزرسانی کن.</p>
  <button class="button button-dark" type="submit">ثبت / به‌روزرسانی وب‌هوک بله</button>
 </form>
</section>
@endif
</div>
</div>
</div>
</div>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-settings-tabs]').forEach(function (workspace) {
        const tabs = Array.from(workspace.querySelectorAll('[data-settings-tab]'));
        const panels = Array.from(workspace.querySelectorAll('.settings-tab-panel'));
        function activate(id, moveFocus) {
            tabs.forEach(function (tab) {
                const active = tab.dataset.settingsTab === id;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
                tab.tabIndex = active ? 0 : -1;
                if (active && moveFocus) tab.focus();
            });
            panels.forEach(function (panel) {
                const active = panel.id === id;
                panel.classList.toggle('is-active', active);
                panel.hidden = !active;
            });
        }
        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () { activate(tab.dataset.settingsTab, false); });
            tab.addEventListener('keydown', function (event) {
                if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp' && event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
                event.preventDefault();
                const next = (index + (event.key === 'ArrowDown' || event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                activate(tabs[next].dataset.settingsTab, true);
            });
        });
        activate(tabs.find(tab => tab.classList.contains('is-active'))?.dataset.settingsTab || tabs[0]?.dataset.settingsTab, false);
    });
});
</script>
@endsection