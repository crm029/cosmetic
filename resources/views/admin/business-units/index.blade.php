@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top">
  <div><span class="eyebrow">BUSINESS UNITS</span><h1>واحدهای تجاری</h1><p>نام، نوع و اولویت تأمین هر واحد را خودتان تنظیم کنید. عدد اولویت کمتر یعنی تأمین زودتر.</p></div>
 </div>
 @if(session('success'))<div class="notice-success">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <form method="POST" action="{{ route('admin.business-units.store') }}" class="admin-panel" style="padding:18px;margin-bottom:18px">
  @csrf
  <label for="business-unit-name">نام واحد جدید</label>
  <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
   <input id="business-unit-name" name="name" required maxlength="120" placeholder="مثلاً پخش عمده یا شعبه مرکزی" style="flex:1;min-width:220px">
   <select name="unit_type" aria-label="نوع واحد"><option value="dispatch">پخش / عمده</option><option value="retail" selected>خرده‌فروشی</option><option value="other">سایر</option></select>
   <label>اولویت تأمین <input type="number" name="fulfillment_priority" min="0" max="9999" value="100" style="width:90px"></label>
   <button class="button button-dark" type="submit">افزودن واحد</button>
  </div>
 </form>
 <div style="display:grid;gap:12px">
  @forelse($units as $unit)
   <article class="admin-panel" style="padding:16px">
    <form method="POST" action="{{ route('admin.business-units.update',$unit) }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
     @csrf @method('PUT')
     <input name="name" value="{{ $unit->name }}" required maxlength="120" style="flex:1;min-width:200px">
     <select name="unit_type" aria-label="نوع واحد">
      <option value="dispatch" @selected($unit->unit_type === 'dispatch')>پخش / عمده</option>
      <option value="retail" @selected($unit->unit_type === 'retail')>خرده‌فروشی</option>
      <option value="other" @selected($unit->unit_type === 'other')>سایر</option>
     </select>
     <label>اولویت <input type="number" name="fulfillment_priority" min="0" max="9999" value="{{ $unit->fulfillment_priority ?? 100 }}" style="width:90px"></label>
     <span class="muted">{{ $unit->users_count }} کارمند</span>
     <button class="button button-outline" type="submit">ذخیره تنظیمات</button>
    </form>
    <form method="POST" action="{{ route('admin.business-units.toggle',$unit) }}" style="margin-top:10px">
     @csrf @method('PATCH')
     <button class="button {{ $unit->is_active ? 'button-outline' : 'button-dark' }}" type="submit">{{ $unit->is_active ? 'غیرفعال‌کردن واحد' : 'فعال‌کردن واحد' }}</button>
     <span class="muted">{{ $unit->is_active ? 'فعال' : 'غیرفعال' }}</span>
    </form>
   </article>
  @empty
   <div class="admin-panel" style="padding:20px">هنوز واحدی ثبت نشده است.</div>
  @endforelse
 </div>
</section>
@endsection
