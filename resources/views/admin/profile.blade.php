@extends('layouts.app')
@section('content')
<section class="admin-wrap">
    <div class="admin-top"><div><span class="eyebrow">ACCOUNT SECURITY</span><h1>پروفایل و امنیت حساب</h1><p>اطلاعات حساب کاربری و تغییر رمز عبور</p></div></div>
    @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="admin-panel" style="padding:24px;max-width:760px">
        <h2>اطلاعات حساب</h2>
        <p>نام: {{ auth()->user()->name }}</p>
        <p>شماره موبایل: {{ auth()->user()->mobile }}</p>
        <p>ایمیل: {{ auth()->user()->email ?: 'ثبت نشده' }}</p>
        <hr style="margin:24px 0;opacity:.2">
        <h2>تغییر رمز عبور</h2>
        <p class="settings-hint">برای تغییر رمز، ابتدا رمز فعلی را وارد کن. رمز جدید باید حداقل ۸ کاراکتر باشد.</p>
        <form method="POST" action="{{ route('admin.profile.password.update') }}" class="checkout-form" style="max-width:520px">
            @csrf @method('PUT')
            <label>رمز عبور فعلی<input type="password" name="current_password" required autocomplete="current-password"></label>
            <label>رمز عبور جدید<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
            <label>تکرار رمز عبور جدید<input type="password" name="password_confirmation" minlength="8" required autocomplete="new-password"></label>
            <button class="button button-dark" type="submit">ذخیره رمز جدید</button>
        </form>
        <p style="margin-top:20px"><a href="{{ route('password.recovery') }}">رمز فعلی را فراموش کرده‌ام</a></p>
    </div>
</section>
@endsection
