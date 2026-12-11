@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top"><div><span class="eyebrow">POINT OF SALE</span><h1>فروش حضوری</h1><p>ثبت فروش سریع با کسر موجودی مشترک فروشگاه</p></div><a class="text-link" href="{{ route('admin.dashboard') }}">بازگشت به مدیریت ←</a></div>
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="admin-panel pos-form-panel">
  <div class="pos-section-heading"><span class="pos-section-icon">＋</span><div><h2>ثبت فاکتور جدید</h2><p>اطلاعات مشتری و اقلام خرید را وارد کن.</p></div></div>
  <form method="POST" action="{{ route('admin.pos.store') }}" id="pos-form" class="pos-form">
   @csrf
   <div class="admin-form pos-customer-fields">
    <label>نام مشتری (اختیاری)<input name="customer_name" maxlength="120" value="{{ old('customer_name') }}"></label>
    <label>موبایل مشتری (اختیاری)<input name="customer_mobile" inputmode="numeric" pattern="09[0-9]{9}" maxlength="11" value="{{ old('customer_mobile') }}"></label>
    <label>روش پرداخت<select name="payment_method" required><option value="cash">نقدی</option><option value="card">کارت‌خوان</option></select></label>
   </div>
   <div class="pos-items-heading"><div><strong>اقلام فاکتور</strong><small>برای هر محصول یک ردیف اضافه کن.</small></div><button class="button pos-add-button" type="button" id="pos-add-line">＋ افزودن کالا</button></div>
   <div id="pos-lines" class="pos-lines"></div>
   <div class="checkout-total-row pos-total-row"><span>جمع تقریبی فاکتور</span><strong id="pos-total">۰ تومان</strong></div>
   <p class="settings-hint pos-hint">موجودی آزاد یعنی موجودی کل منهای کالاهایی که برای سفارش‌های اینترنتی رزرو شده‌اند. ثبت نهایی هم دوباره در سرور کنترل می‌شود.</p>
   <button class="button button-dark pos-submit-button" type="submit">ثبت فروش و کسر موجودی <span>←</span></button>
  </form>
 </div>
 <div class="admin-panel pos-recent-sales"><div class="pos-section-heading"><span class="pos-section-icon">◷</span><div>
  <h2>{{ $canViewAllSales ? '۲۰ فروش حضوری اخیر' : '۲۰ فروش حضوری اخیر من' }}</h2><p>{{ $canViewAllSales ? 'رسیدهای ثبت‌شده توسط همه کاربران' : 'فقط رسیدهایی که خودت ثبت کرده‌ای' }}</p></div></div>
  <div class="admin-table">
   <div class="admin-row"><strong>شماره رسید</strong><strong>فروشنده</strong><strong>پرداخت</strong><strong>مبلغ</strong><strong>تاریخ</strong></div>
   @forelse($sales as $sale)
   <div class="admin-row"><span>{{ $sale->receipt_number }}</span><span>{{ $sale->seller?->name ?: 'کاربر حذف‌شده' }}</span><span>{{ $sale->payment_method==='cash'?'نقدی':'کارت‌خوان' }}</span><strong>{{ number_format($sale->total) }} تومان</strong><span>{{ $sale->created_at->format('Y/m/d H:i') }}</span></div>
   @empty<p>هنوز فروش حضوری ثبت نشده است.</p>@endforelse
  </div>
 </div>
</section>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
 const lines=document.getElementById('pos-lines'), total=document.getElementById('pos-total');
 const endpoint=@json(route('admin.pos.products'));
 let rowIndex=0;
 const money=n=>new Intl.NumberFormat('fa-IR').format(n)+' تومان';
 const updateTotal=()=>{let sum=0;lines.querySelectorAll('.pos-line').forEach(row=>{const p=row._product;if(!p)return;const v=p.variants.find(x=>String(x.id)===row.querySelector('.pos-variant').value);sum+=(v?Number(v.price||0):Number(p.price||0))*Math.max(0,Number(row.querySelector('.pos-quantity').value||0));});total.textContent=money(sum);};
 const makeRow=()=>{
  const index=rowIndex++,row=document.createElement('div');row.className='pos-line';
  const wrap=document.createElement('div');wrap.className='pos-product-search';
  const search=document.createElement('input');search.type='search';search.placeholder='جست‌وجوی نام یا کد محصول';search.autocomplete='off';search.setAttribute('aria-label','جست‌وجوی محصول');
  const hidden=document.createElement('input');hidden.type='hidden';hidden.name=`items[${index}][product_id]`;
  const results=document.createElement('div');results.className='pos-search-results';results.hidden=true;
  const selected=document.createElement('small');selected.className='pos-selected-product';wrap.append(search,hidden,results,selected);
  const variant=document.createElement('select');variant.className='pos-variant';variant.name=`items[${index}][variant_id]`;variant.add(new Option('ابتدا محصول را انتخاب کن',''));
  const quantity=document.createElement('input');quantity.className='pos-quantity';quantity.type='number';quantity.name=`items[${index}][quantity]`;quantity.min='1';quantity.max='100';quantity.value='1';quantity.required=true;quantity.setAttribute('aria-label','تعداد');
  const remove=document.createElement('button');remove.type='button';remove.className='button pos-remove';remove.textContent='حذف';
  row.append(wrap,variant,quantity,remove);lines.append(row);
  let timer,controller;
  const choose=p=>{row._product=p;hidden.value=p.id;search.value=p.name;selected.textContent=(p.sku?'کد: '+p.sku+' · ':'')+(p.variants.length?'تنوع‌ها را انتخاب کن':'موجودی آزاد: '+p.available_stock);results.hidden=true;variant.replaceChildren();if(p.variants.length){variant.add(new Option('انتخاب تنوع',''));p.variants.forEach(v=>{const option=new Option(v.name+' · موجودی آزاد '+v.available_stock,v.id);option.disabled=v.available_stock<1;variant.add(option);});variant.required=true;}else{variant.add(new Option('بدون تنوع · موجودی آزاد '+p.available_stock,''));variant.required=false;}updateTotal();};
  search.addEventListener('input',()=>{clearTimeout(timer);if(controller)controller.abort();hidden.value='';row._product=null;selected.textContent='';variant.replaceChildren(new Option('ابتدا محصول را انتخاب کن',''));variant.required=false;updateTotal();const q=search.value.trim();if(!q){results.hidden=true;return;}timer=setTimeout(async()=>{controller=new AbortController();results.hidden=false;results.textContent='در حال جست‌وجو...';try{const url=new URL(endpoint,window.location.origin);url.searchParams.set('q',q);const response=await fetch(url,{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});if(!response.ok)throw new Error('Search failed');const products=await response.json();results.replaceChildren();if(!products.length){results.textContent='محصولی پیدا نشد.';return;}products.forEach(p=>{const button=document.createElement('button');button.type='button';button.textContent=p.name+(p.sku?' · '+p.sku:'')+(p.variants.length?' · دارای تنوع':' · موجودی آزاد '+p.available_stock);button.disabled=!p.variants.length&&p.available_stock<1;button.addEventListener('click',()=>choose(p));results.append(button);});}catch(e){if(e.name!=='AbortError')results.textContent='خطا در جست‌وجو؛ دوباره تلاش کن.';}},220);});
  variant.addEventListener('change',updateTotal);quantity.addEventListener('input',updateTotal);remove.addEventListener('click',()=>{if(controller)controller.abort();row.remove();updateTotal();});
 };
 document.getElementById('pos-add-line').addEventListener('click',makeRow);makeRow();
})();
</script>
@endsection
