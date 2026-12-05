@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top"><div><span class="eyebrow">STAFF ACCESS CONTROL</span><h1>کاربران و دسترسی‌ها</h1><p>اختصاص نقش، فعال‌سازی حساب عملیاتی و اتصال شناسه عددی بله</p></div><a class="text-link" href="{{ route('admin.settings') }}">بازگشت به تنظیمات ←</a></div>
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="admin-panel">
  <div class="admin-table">
   <div class="admin-row"><strong>کاربر</strong><strong>نقش عملیاتی</strong><strong>شناسه عددی بله</strong><strong>وضعیت</strong><strong>ذخیره</strong></div>
   @foreach($users as $user)
    <form class="admin-row" method="POST" action="{{ route('admin.staff.update',$user) }}">
     @csrf @method('PUT')
     <span>{{ $user->name }}<small>{{ $user->mobile }} · {{ $user->email ?: 'بدون ایمیل' }}</small></span>
     @if($user->is_super_admin)
      <strong>سوپرادمین · محافظت‌شده</strong>
      <span>{{ $user->bale_user_id ?: 'ثبت نشده' }}</span>
      <span>فعال</span>
      <span>—</span>
     @else
      <select name="role_id">
       <option value="">بدون دسترسی پنل</option>
       @foreach($roles as $role)
       <option value="{{ $role->id }}" @selected($user->roles->contains('id',$role->id))>{{ $role->label }}</option>
       @endforeach
      </select>
      <input name="bale_user_id" value="{{ $user->bale_user_id }}" maxlength="32" inputmode="numeric" pattern="[0-9]{1,32}" placeholder="شناسه عددی بله">
      <label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($user->is_active)> فعال</label>
      <button class="button button-dark" type="submit">ذخیره</button>
     @endif
    </form>
   @endforeach
  </div>
  <div class="pagination-wrap">{{ $users->links() }}</div>
 </div>
 <p class="settings-hint">برای اتصال بات، شناسه عددی کاربر بله را در حساب مربوط ثبت کن. ربات فقط به کاربران فعال و دارای نقش، مطابق مجوزهای همان نقش، پاسخ می‌دهد.</p>
</section>
@endsection
