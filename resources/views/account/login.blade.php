@extends('layouts.app')
@section('content')
<section class="page-intro"><span class="eyebrow">YOUR BEAUTY ACCOUNT</span><h1>ثبت‌نام / ورود به <em>حساب کاربری</em></h1><p>اگر قبلاً حساب نساخته‌ای، با تأیید شماره موبایل همین‌جا حساب کاربری‌ات به‌صورت خودکار ساخته می‌شود. رمز عبور لازم نیست.</p></section>
<section class="section-block account-panel">
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('otp_sent'))<p class="notice-success">{{ session('otp_sent') }}</p>@endif
<form method="POST" action="{{ route('customer.send-code') }}" class="checkout-form">@csrf
<label>شماره موبایل<input name="mobile" value="{{ old('mobile',session('customer_otp_mobile')) }}" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" placeholder="09123456789" required></label>
<div style="display:flex;gap:10px;flex-wrap:wrap">
<button class="button button-dark" type="submit" name="channel" value="bale">ارسال کد از طریق بله ←</button>
<button class="button button-outline" type="submit" name="channel" value="sms">عضو ربات نیستم؛ ارسال کد با پیامک</button>
</div></form>
@if(session('customer_otp_mobile'))
<form method="POST" action="{{ route('customer.verify') }}" class="checkout-form">@csrf
<input type="hidden" name="mobile" value="{{ session('customer_otp_mobile') }}">
<label>کد شش‌رقمی تأیید<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label>
<label>نام و نام خانوادگی (فقط برای ثبت‌نام جدید)<input name="name" value="{{ old('name') }}" maxlength="120" placeholder="نام شما"></label>
<button class="button button-dark" type="submit">تأیید شماره و ورود به حساب</button></form>@endif
<p class="settings-hint">ارسال کد به‌صورت پیش‌فرض از ربات بله انجام می‌شود؛ در صورت نداشتن عضویت، می‌توانی پیامک را انتخاب کنی. این فرم فقط حساب مشتری می‌سازد.</p>
</section>
@endsection
