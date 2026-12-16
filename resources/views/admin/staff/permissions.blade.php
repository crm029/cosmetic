@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top">
  <div>
   <span class="eyebrow">BUSINESS UNIT ACCESS</span>
   <h1>دسترسی‌های {{ $staff->name }}</h1>
   <p>نقش: {{ $staff->roles->first()?->label ?? 'بدون نقش عملیاتی' }} · شماره همراه: {{ $staff->mobile }}</p>
  </div>
  <a class="text-link" href="{{ route('admin.staff') }}">بازگشت به کاربران ←</a>
 </div>
 @if($errors->any())
  <div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
 @endif
 <form method="POST" action="{{ route('admin.staff.permissions.update', $staff) }}">
  @csrf
  @method('PUT')
  <div class="settings-hint" style="margin-bottom:18px">
   عضویت و دسترسی هر واحد مستقل است. کارمند فقط در واحدهایی که عضو آن‌هاست و مجوز مربوط را دارد امکان انجام عملیات خواهد داشت.
  </div>
  @forelse($units as $unit)
   <section class="admin-panel" style="padding:20px;margin-bottom:16px">
    <label style="display:flex;align-items:center;gap:12px;font-weight:700;margin-bottom:16px">
     <input type="checkbox" name="units[{{ $unit->id }}][member]" value="1" @checked($unit->is_member)>
     عضویت در {{ $unit->name }}
    </label>
    <div style="border-top:1px solid var(--line,#ddd);padding-top:14px">
     <strong style="display:block;margin-bottom:12px">مجوزهای این واحد</strong>
     @if($permissionsByUnit[$unit->id]->isEmpty())
      <p class="muted">مجوز قابل واگذاری در این واحد برای حساب شما وجود ندارد.</p>
     @else
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px">
       @foreach($permissionsByUnit[$unit->id] as $permission)
        <label class="admin-panel" style="display:flex;align-items:center;gap:12px;padding:12px;margin:0;cursor:pointer">
         <input type="checkbox" name="units[{{ $unit->id }}][permissions][]" value="{{ $permission->id }}" @checked(in_array((int) $permission->id, $unit->assigned_permission_ids, true))>
         <span>{{ $permission->label }}</span>
        </label>
       @endforeach
      </div>
     @endif
    </div>
   </section>
  @empty
   <div class="admin-panel" style="padding:20px">واحد قابل مدیریتی برای شما وجود ندارد. ابتدا یک واحد تجاری بسازید یا دسترسی مدیریت واحد را دریافت کنید.</div>
  @endforelse
  @if($units->isNotEmpty())
   <div style="display:flex;gap:10px;align-items:center;margin-top:22px">
    <button class="button button-dark" type="submit">ذخیره عضویت و دسترسی‌ها</button>
    <a class="text-link" href="{{ route('admin.staff') }}">انصراف</a>
   </div>
  @endif
 </form>
</section>
@endsection
