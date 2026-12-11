@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top">
  <div>
   <span class="eyebrow">INDIVIDUAL PERMISSIONS</span>
   <h1>دسترسی‌های {{ $staff->name }}</h1>
   <p>نقش: {{ $staff->roles->first()?->label ?? 'بدون نقش عملیاتی' }} · شماره همراه: {{ $staff->mobile }}</p>
  </div>
  <a class="text-link" href="{{ route('admin.staff') }}">بازگشت به کاربران ←</a>
 </div>
 @if($errors->any())
  <div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
 @endif
 <form method="POST" action="{{ route('admin.staff.permissions.update', $staff) }}" class="admin-panel" style="padding:22px">
  @csrf
  @method('PUT')
  <div class="settings-hint" style="margin-bottom:18px">
   دسترسی‌های این حساب مستقل از عنوان نقش هستند. با تغییر نقش، مجوزهای قبلی پاک می‌شوند و باید دوباره انتخاب شوند.
  </div>
  @if($permissions->isEmpty())
   <p>در حال حاضر دسترسی قابل اعطایی برای حساب شما وجود ندارد.</p>
  @else
   <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
    @foreach($permissions as $permission)
     <label class="admin-panel" style="display:flex;align-items:center;gap:12px;padding:14px;margin:0;cursor:pointer">
      <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($staff->permissions->contains('id', $permission->id))>
      <span>{{ $permission->label }}</span>
     </label>
    @endforeach
   </div>
  @endif
  <div style="display:flex;gap:10px;align-items:center;margin-top:22px">
   <button class="button button-dark" type="submit">ذخیره دسترسی‌ها</button>
   <a class="text-link" href="{{ route('admin.staff') }}">انصراف</a>
  </div>
 </form>
</section>
@endsection
