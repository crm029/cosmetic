@extends('layouts.app')
@section('content')
<section class="admin-wrap">
<div class="admin-top"><div><span class="eyebrow">INVENTORY AUDIT</span><h1>تاریخچه موجودی</h1><p>{{ $product->name }} — موجودی فعلی: {{ number_format($product->variants->isNotEmpty() ? $product->variants->sum('stock') : $product->stock) }}</p></div>@if(auth()->user()->hasPermission('catalog.manage'))<a class="text-link" href="{{ route('admin.products.edit',$product) }}">ویرایش محصول ←</a>@endif</div>
@if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(auth()->user()->hasPermission('inventory.manage'))
<div class="admin-panel">
 <h2>اصلاح موجودی انبار</h2>
 <form method="POST" action="{{ route('admin.products.stock-adjustment',$product) }}" class="admin-form">
  @csrf
  @if($product->variants->where('is_active',true)->isNotEmpty())
  <label class="full-field">تنوع محصول
   <select name="variant_id" required>
    <option value="">انتخاب تنوع</option>
    @foreach($product->variants->where('is_active',true) as $variant)
    <option value="{{ $variant->id }}" @selected(old('variant_id')==$variant->id)>{{ $variant->name }} — موجودی: {{ $variant->stock }}</option>
    @endforeach
   </select>
  </label>
  @endif
  <label>نوع عملیات<select name="direction" required><option value="add" @selected(old('direction')==='add')>افزایش موجودی</option><option value="remove" @selected(old('direction')==='remove')>کاهش موجودی</option></select></label>
  <label>تعداد<input type="number" name="quantity" min="1" max="1000000" value="{{ old('quantity',1) }}" required></label>
  <label class="full-field">علت اصلاح<input name="note" maxlength="500" minlength="3" value="{{ old('note') }}" placeholder="مثلاً شمارش دوره‌ای انبار یا ثبت کالای ورودی" required></label>
  <button class="button button-dark" type="submit">ثبت اصلاح موجودی</button>
 </form>
</div>
@endif
<div class="admin-panel"><div class="admin-table">
<div class="admin-row stock-history-head"><span>زمان</span><span>نوع تغییر / تنوع</span><span>تغییر</span><span>قبل / بعد</span><span>ثبت‌کننده / سفارش</span><span>توضیحات</span></div>
@forelse($movements as $movement)
<div class="admin-row stock-history-row">
<span>{{ $movement->created_at->format('Y/m/d H:i') }}</span>
<span>{{ ['initial'=>'موجودی اولیه','adjustment'=>'اصلاح دستی','sale'=>'فروش'][$movement->type] ?? $movement->type }}@if($movement->variant)<small> — {{ $movement->variant->name }}</small>@endif</span>
<span class="{{ $movement->quantity<0?'stock-negative':'stock-positive' }}">{{ $movement->quantity>0?'+':'' }}{{ number_format($movement->quantity) }}</span>
<span>{{ number_format($movement->previous_stock) }} ← {{ number_format($movement->new_stock) }}</span>
<span>{{ $movement->admin?->name ?: ($movement->order?->order_number ?: 'سیستم') }}</span>
<span>{{ $movement->note ?: '—' }}</span>
</div>
@empty
<p>هنوز تغییری برای موجودی این محصول ثبت نشده است.</p>
@endforelse
</div><div class="pagination-wrap">{{ $movements->links() }}</div></div>
</section>
@endsection