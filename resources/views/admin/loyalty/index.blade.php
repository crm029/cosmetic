@extends('layouts.app')

@section('content')
<section class="admin-wrap">
    <div class="admin-top">
        <div><span class="eyebrow">CUSTOMER LOYALTY</span><h1>تنظیمات باشگاه مشتریان</h1></div>
        <a class="text-link" href="{{ route('admin.settings') }}">بازگشت به تنظیمات ←</a>
    </div>
    @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    <form method="POST" action="{{ route('admin.loyalty.update') }}" class="admin-form settings-form">
        @csrf
        @method('PUT')
        <h3>پاداش ورود روزانه</h3>
        <input type="hidden" name="login_enabled" value="0">
        <label class="full-field"><input type="checkbox" name="login_enabled" value="1" @checked(old('login_enabled', $settings->login_enabled))> فعال‌سازی پاداش ورود</label>
        <label>امتیاز هر ورود (فقط یک‌بار در روز)
            <input type="number" name="login_points" min="0" max="100000" value="{{ old('login_points', $settings->login_points) }}" required>
        </label>

        <h3>عضویت در ربات بله</h3>
        <input type="hidden" name="bale_enabled" value="0">
        <label class="full-field"><input type="checkbox" name="bale_enabled" value="1" @checked(old('bale_enabled', $settings->bale_enabled))> فعال‌سازی پاداش اتصال به ربات بله</label>
        <label>امتیاز عضویت
            <input type="number" name="bale_points" min="0" max="100000" value="{{ old('bale_points', $settings->bale_points) }}" required>
        </label>
        <label class="full-field">لینک ربات بله
            <input type="url" name="bale_bot_url" value="{{ old('bale_bot_url', $settings->bale_bot_url) }}" maxlength="500" placeholder="https://ble.ir/YourBot">
        </label>
        <p class="settings-hint full-field">پاداش فقط پس از اتصال موفق حساب سایت به ربات داده می‌شود؛ کلیک روی لینک به‌تنهایی امتیاز ندارد.</p>

        <h3>معرفی دوستان</h3>
        <input type="hidden" name="referral_new_enabled" value="0">
        <label class="full-field"><input type="checkbox" name="referral_new_enabled" value="1" @checked(old('referral_new_enabled', $settings->referral_new_enabled))> پاداش به ثبت‌نام‌کننده جدید</label>
        <label>امتیاز ثبت‌نام‌کننده
            <input type="number" name="referral_new_points" min="0" max="100000" value="{{ old('referral_new_points', $settings->referral_new_points) }}" required>
        </label>
        <input type="hidden" name="referral_owner_enabled" value="0">
        <label class="full-field"><input type="checkbox" name="referral_owner_enabled" value="1" @checked(old('referral_owner_enabled', $settings->referral_owner_enabled))> پاداش به صاحب کد معرف</label>
        <label>امتیاز صاحب کد معرف
            <input type="number" name="referral_owner_points" min="0" max="100000" value="{{ old('referral_owner_points', $settings->referral_owner_points) }}" required>
        </label>

        <h3>خرید</h3>
        <input type="hidden" name="purchase_enabled" value="0">
        <label class="full-field"><input type="checkbox" name="purchase_enabled" value="1" @checked(old('purchase_enabled', $settings->purchase_enabled))> فعال‌سازی امتیاز خرید</label>
        <label class="full-field">مبلغ خرید خالص به تومان برای هر امتیاز
            <input type="number" name="purchase_amount_per_point" min="1" max="1000000000" value="{{ old('purchase_amount_per_point', $settings->purchase_amount_per_point) }}" required>
        </label>
        <p class="settings-hint full-field">تغییر این اعداد فقط روی پاداش‌های آینده اثر می‌گذارد و امتیازهای قبلی را تغییر نمی‌دهد.</p>

        <button class="button button-dark" type="submit">ذخیره تنظیمات باشگاه مشتریان</button>
    </form>
</section>
@endsection
