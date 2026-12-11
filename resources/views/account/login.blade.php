@extends('layouts.app')
@section('content')
<section class="page-intro"><span class="eyebrow">YOUR BEAUTY ACCOUNT</span><h1>ثبت‌نام / ورود به <em>حساب کاربری</em></h1><p>برای ثبت‌نام، شماره موبایل را تأیید کن و رمز عبور بساز. کاربران قبلی همچنان می‌توانند با کد یک‌بارمصرف وارد شوند.</p></section>
<section class="section-block account-panel">
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('otp_sent'))<p class="notice-success">{{ session('otp_sent') }}</p>@endif
<form method="POST" action="{{ route('customer.send-code') }}" class="checkout-form">@csrf
<label>شماره موبایل<input name="mobile" value="{{ old('mobile',session('customer_otp_mobile')) }}" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" placeholder="09123456789" required></label>
<div style="display:flex;gap:10px;flex-wrap:wrap">
 <button class="button button-dark" type="submit" name="channel" value="bale">ارسال کد از طریق بله ←</button>
 <button class="button button-light" type="submit" name="channel" value="sms">ارسال کد از طریق پیامک (۸ صبح تا ۱۰ شب)</button>
 </div></form>
@if(session('customer_otp_mobile'))
<form method="POST" action="{{ route('customer.verify') }}" class="checkout-form">@csrf
<input type="hidden" name="mobile" value="{{ session('customer_otp_mobile') }}">
<label>کد شش‌رقمی تأیید<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label>
<label>نام و نام خانوادگی (برای ثبت‌نام جدید)<input name="name" value="{{ old('name') }}" maxlength="120" placeholder="نام شما"></label>
<label>رمز عبور (برای ثبت‌نام جدید، حداقل ۸ کاراکتر)<input type="password" name="password" minlength="8" autocomplete="new-password"></label>
<label>تکرار رمز عبور<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password"></label>
<button class="button button-dark" type="submit">تأیید شماره و ورود به حساب</button></form>@endif
<p><a href="{{ route('password.recovery') }}">رمز عبورم را فراموش کرده‌ام</a></p>
<p class="settings-hint">توجه: این فرم فقط حساب مشتری می‌سازد. ساخت حساب کارکنان و تعیین سطح دسترسی فقط از پنل سوپرادمین انجام می‌شود.</p>
</section>
@endsection
