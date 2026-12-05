@extends('layouts.app')
@section('content')
@php
$catalog = $products->map(fn($product) => [
    'id' => $product->id,
    'name' => $product->name,
    'sku' => $product->sku,
    'price' => $product->price,
    'variants' => $product->variants->map(fn($variant) => [
        'id' => $variant->id,
        'name' => $variant->name,
        'sku' => $variant->sku,
        'price' => $variant->price,
        'stock' => $variant->stock,
    ])->values(),
])->values();
@endphp
<section class="admin-wrap">
 <div class="admin-top"><div><span class="eyebrow">POINT OF SALE</span><h1>فروش حضوری</h1><p>ثبت فروش سریع با کسر موجودی مشترک فروشگاه</p></div><a class="text-link" href="{{ route('admin.dashboard') }}">بازگشت به مدیریت ←</a></div>
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="admin-panel">
  <h2>ثبت فاکتور جدید</h2>
  <form method="POST" action="{{ route('admin.pos.store') }}" id="pos-form">
   @csrf
   <div class="admin-form">
    <label>نام مشتری (اختیاری)<input name="customer_name" maxlength="120" value="{{ old('customer_name') }}"></label>
    <label>موبایل مشتری (اختیاری)<input name="customer_mobile" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" value="{{ old('customer_mobile') }}"></label>
    <label>روش پرداخت<select name="payment_method" required><option value="cash">نقدی</option><option value="card">کارت‌خوان</option></select></label>
   </div>
   <div class="admin-table" style="margin-top:20px">
    <div class="admin-row"><strong>محصول</strong><strong>تنوع</strong><strong>تعداد</strong><strong>عملیات</strong></div>
    <div id="pos-lines"></div>
   </div>
   <button class="button" type="button" id="pos-add-line">افزودن کالا +</button>
   <div class="checkout-total-row" style="margin-top:20px"><span>جمع تقریبی فاکتور</span><strong id="pos-total">۰ تومان</strong></div>
   <p class="settings-hint">قیمت و موجودی نهایی در سمت سرور و داخل تراکنش بررسی می‌شود؛ قیمت ارسالی مرورگر ملاک محاسبه نیست.</p>
   <button class="button button-dark" type="submit">ثبت فروش و کسر موجودی</button>
  </form>
 </div>
 <div class="admin-panel">
  <h2>۲۰ فروش حضوری اخیر</h2>
  <div class="admin-table">
   <div class="admin-row"><strong>شماره رسید</strong><strong>فروشنده</strong><strong>پرداخت</strong><strong>مبلغ</strong><strong>تاریخ</strong></div>
   @forelse($sales as $sale)
   <div class="admin-row">
    <span>{{ $sale->receipt_number }}</span>
    <span>{{ $sale->seller?->name ?: 'کاربر حذف‌شده' }}</span>
    <span>{{ $sale->payment_method==='cash'?'نقدی':'کارت‌خوان' }}</span>
    <strong>{{ number_format($sale->total) }} تومان</strong>
    <span>{{ $sale->created_at->format('Y/m/d H:i') }}</span>
   </div>
   @empty
   <p>هنوز فروش حضوری ثبت نشده است.</p>
   @endforelse
  </div>
 </div>
</section>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
 const catalog = @json($catalog);
 const lines = document.getElementById('pos-lines');
 let rowIndex = 0;
 const total = document.getElementById('pos-total');
 const money = n => new Intl.NumberFormat('fa-IR').format(n) + ' تومان';
 const makeRow = () => {
  const index = rowIndex++;
  const row = document.createElement('div');
  row.className = 'admin-row';
  row.style.alignItems = 'center';
  const product = document.createElement('select');
  product.name = `items[${index}][product_id]`;
  product.required = true;
  const empty = new Option('انتخاب محصول', '');
  product.add(empty);
  catalog.forEach(p => product.add(new Option(p.name + (p.sku ? ' · '+p.sku : ''), p.id)));
  const variant = document.createElement('select');
  variant.name = `items[${index}][variant_id]`;
  variant.add(new Option('بدون تنوع', ''));
  const quantity = document.createElement('input');
  quantity.type = 'number'; quantity.name = `items[${index}][quantity]`;
  quantity.min = '1'; quantity.max = '100'; quantity.value = '1'; quantity.required = true;
  const remove = document.createElement('button');
  remove.type = 'button'; remove.textContent = 'حذف'; remove.className = 'button';
  row.append(product, variant, quantity, remove);
  const updateVariant = () => {
   variant.replaceChildren(new Option('انتخاب تنوع', ''));
   const selected = catalog.find(p => String(p.id) === product.value);
   if (!selected) return;
   if (selected.variants.length) {
    selected.variants.forEach(v => variant.add(new Option(v.name + ' · ' + v.stock + ' عدد', v.id)));
    variant.required = true;
   } else {
    variant.replaceChildren(new Option('بدون تنوع', ''));
    variant.required = false;
   }
   updateTotal();
  };
  product.addEventListener('change', updateVariant);
  quantity.addEventListener('input', updateTotal);
  variant.addEventListener('change', updateTotal);
  remove.addEventListener('click', () => { row.remove(); updateTotal(); });
  lines.append(row);
 };
 const updateTotal = () => {
  let sum = 0;
  [...lines.children].forEach(row => {
   const productId = row.children[0].value;
   const variantId = row.children[1].value;
   const qty = Math.max(0, Number(row.children[2].value || 0));
   const p = catalog.find(item => String(item.id) === productId);
   if (!p) return;
   const v = p.variants.find(item => String(item.id) === variantId);
   const price = v ? Number(v.price || 0) : Number(p.price || 0);
   sum += price * qty;
  });
  total.textContent = money(sum);
 };
 document.getElementById('pos-add-line').addEventListener('click', makeRow);
 makeRow();
})();
</script>
@endsection
