@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top"><div><span class="eyebrow">INVENTORY AUDIT</span><h1>گزارش تغییرات موجودی</h1><p>تمام اصلاحات موجودی از سایت و بله، همراه با ثبت‌کننده و توضیح.</p></div><a class="text-link" href="{{ route('admin.reports') }}">بازگشت به گزارش‌ها ←</a></div>
 <div class="admin-panel">
  <form method="GET" class="admin-form">
   <label>جست‌وجوی محصول<input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="نام یا SKU"></label>
   <label>منبع تغییر<select name="source"><option value="">همه</option><option value="web" @selected(($filters['source'] ?? '')==='web')>سایت</option><option value="bale" @selected(($filters['source'] ?? '')==='bale')>بله</option><option value="system" @selected(($filters['source'] ?? '')==='system')>سیستم</option></select></label>
   <label>واحد تجاری<select name="business_unit_id"><option value="">همه واحدها</option>@foreach($businessUnits as $unit)<option value="{{ $unit->id }}" @selected((string)($filters['business_unit_id'] ?? '')===(string)$unit->id)>{{ $unit->name }}</option>@endforeach</select></label>
   <label>نوع عملیات<select name="type"><option value="">همه</option><option value="adjustment" @selected(($filters['type'] ?? '')==='adjustment')>اصلاح دستی</option><option value="sale" @selected(($filters['type'] ?? '')==='sale')>فروش</option><option value="initial" @selected(($filters['type'] ?? '')==='initial')>موجودی اولیه</option><option value="order" @selected(($filters['type'] ?? '')==='order')>سفارش</option><option value="transfer_out" @selected(($filters['type'] ?? '')==='transfer_out')>ارسال انتقال</option><option value="transfer_in" @selected(($filters['type'] ?? '')==='transfer_in')>دریافت انتقال</option></select></label>
   <label>از تاریخ<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
   <label>تا تاریخ<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
   <button class="button button-dark" type="submit">اعمال فیلتر</button>
   <a class="text-link" href="{{ route('admin.reports.inventory') }}">پاک‌کردن فیلترها</a>
  </form>
 </div>
 <div class="admin-panel"><div class="admin-table">
  <div class="admin-row stock-history-head"><span>زمان</span><span>محصول / تنوع</span><span>تغییر</span><span>قبل ← بعد</span><span>ثبت‌کننده</span><span>منبع / توضیحات</span></div>
  @forelse($movements as $movement)
   <div class="admin-row stock-history-row">
    <span>{{ $movement->created_at?->format('Y/m/d H:i') }}</span>
    <span>{{ $movement->product?->name ?: 'محصول حذف‌شده' }}@if($movement->variant)<small> · {{ $movement->variant->name }}</small>@endif</span>
    <span class="{{ $movement->quantity < 0 ? 'stock-negative' : 'stock-positive' }}">{{ $movement->quantity > 0 ? '+' : '' }}{{ number_format($movement->quantity) }}</span>
    <span>{{ number_format($movement->previous_stock) }} ← {{ number_format($movement->new_stock) }}</span>
    <span>{{ $movement->admin?->name ?: ($movement->order?->order_number ?: 'سیستم') }}</span>
    <span>{{ $movement->businessUnit?->name ?? 'سراسری' }} · {{ ['web'=>'سایت','bale'=>'بله','system'=>'سیستم'][$movement->source ?? 'web'] ?? 'سایت' }} · {{ ['transfer_in'=>'دریافت انتقال','transfer_out'=>'ارسال انتقال','sale'=>'فروش','adjustment'=>'اصلاح موجودی','initial'=>'موجودی اولیه','order'=>'سفارش'][$movement->type] ?? $movement->type }} — {{ $movement->note ?: '—' }}</span>
   </div>
  @empty
   <p style="padding:18px">موردی برای نمایش پیدا نشد.</p>
  @endforelse
 </div><div class="pagination-wrap">{{ $movements->links() }}</div></div>
</section>
@endsection
