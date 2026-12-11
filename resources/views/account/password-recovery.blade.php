@extends('layouts.app')
@section('content')
<section class="page-intro"><span class="eyebrow">ACCOUNT SECURITY</span><h1>بازیابی <em>رمز عبور</em></h1><p>با کد تأییدی که به شماره موبایل ثبت‌شده ارسال می‌شود، رمز جدید بساز.</p></section>
<section class="section-block account-panel" style="max-width:620px;margin:0 auto 70px">
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('recovery_sent'))<p class="notice-success">{{ session('recovery_sent') }}</p>@endif
<form method="POST" action="{{ route('password.recovery.send') }}" class="checkout-form">
 @csrf
 <label>شماره موبایل<input name="mobile" value="{{ old('mobile',session('password_recovery_mobile')) }}" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" required placeholder="09123456789"></label>
 <div style="display:flex;gap:10px;flex-wrap:wrap"><button class="button button-dark" name="channel" value="bale">ارسال کد از طریق بله</button><button class="button button-light" name="channel" value="sms">ارسال کد از طریق پیامک</button></div>
</form>
@if(session('password_recovery_mobile'))
<form method="POST" action="{{ route('password.recovery.reset') }}" class="checkout-form" style="margin-top:24px">
 @csrf
 <input type="hidden" name="mobile" value="{{ session('password_recovery_mobile') }}">
 <label>کد شش‌رقمی بازیابی<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"></label>
 <label>رمز عبور جدید<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
 <label>تکرار رمز عبور جدید<input type="password" name="password_confirmation" minlength="8" required autocomplete="new-password"></label>
 <button class="button button-dark" type="submit">ثبت رمز جدید</button>
</form>
@endif
<p style="margin-top:18px"><a href="{{ route('customer.login') }}">بازگشت به صفحه ورود</a></p>
</section>
@endsection
