@extends('layouts.app')
@section('content')
<section class="admin-wrap"><div class="admin-top"><div><span class="eyebrow">PRODUCT EDITOR</span><h1>{{ $product->exists?'ویرایش محصول':'افزودن محصول' }}</h1></div><a class="text-link" href="{{ route('admin.products') }}">بازگشت ←</a></div>
@if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form class="admin-form" method="POST" enctype="multipart/form-data" action="{{ $product->exists?route('admin.products.update',$product):route('admin.products.store') }}">@csrf @if($product->exists)@method('PUT')@endif
<label>نام محصول<input name="name" value="{{ old('name',$product->name) }}" required></label><label>برند<input name="brand" value="{{ old('brand',$product->brand) }}" maxlength="120" placeholder="مثلاً لورآل، نوت، مای"></label><label>آدرس انگلیسی (slug)<input name="slug" value="{{ old('slug',$product->slug) }}" placeholder="sample-product"></label><label>کد محصول / SKU<input name="sku" value="{{ old('sku',$product->sku) }}"></label>
<label>دسته‌بندی<select name="category_id"><option value="">بدون دسته</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id',$product->category_id)==$category->id)>{{ $category->name }}</option>@endforeach</select></label>
<div class="form-hint">اگر محصول تنوع ندارد، قیمت و موجودی پایه را وارد کن. اگر تنوع دارد، قیمت و موجودی هر ردیف در بخش تنوع‌ها جداگانه ثبت می‌شود. خالی بودن قیمت یعنی «تماس بگیرید» و محصول رایگان محسوب نمی‌شود.</div>
<label>قیمت فروش پایه (تومان)<input type="number" name="price" min="0" value="{{ old('price',$product->price) }}" placeholder="برای استعلام قیمت خالی بگذار"></label><label>قیمت قبل از تخفیف پایه<input type="number" name="compare_price" min="0" value="{{ old('compare_price',$product->compare_price) }}"></label>@if(auth()->user()->hasPermission('inventory.manage'))<label>موجودی پایه (فقط محصول بدون تنوع)<input type="number" name="stock" min="0" value="{{ old('stock',$product->stock??0) }}"></label>@else<p class="form-hint">موجودی پایه: {{ number_format($product->stock??0) }} (فقط مشاهده)</p><input type="hidden" name="stock" value="{{ $product->stock??0 }}">@endif
<div class="variant-editor">
<h3>تنوع‌ها (رنگ، حجم، وزن و ...)</h3><p class="form-hint">رنگ و حجم را در فیلدهای جدا وارد کن. مثلاً برای کرم با دو رنگ و دو حجم، چهار ردیف مستقل بساز: مشکی ۳۰ میلی‌لیتر، مشکی ۵۰ میلی‌لیتر، سفید ۳۰ میلی‌لیتر و سفید ۵۰ میلی‌لیتر. قیمت و موجودی هر ترکیب جدا ثبت می‌شود.</p>
<input type="hidden" name="variants_present" value="1">
<div id="variant-rows">
@php
$variantRows = old('variants', $product->exists ? $product->variants->map(fn($v) => ['id'=>$v->id,'name'=>$v->name,'color'=>$v->attributes['رنگ']??'','attributes_text'=>collect($v->attributes ?? [])->except(['رنگ','مقدار','واحد'])->map(fn($value,$key)=>$key.': '.$value)->implode('، '),'measurement_value'=>$v->attributes['مقدار']??'','measurement_unit'=>$v->attributes['واحد']??'','sku'=>$v->sku,'price'=>$v->price,'compare_price'=>$v->compare_price,'stock'=>$v->stock,'is_active'=>$v->is_active])->all() : []);
@endphp
@foreach($variantRows as $i=>$variant)
<div class="variant-row">
<input type="hidden" name="variants[{{ $i }}][id]" value="{{ $variant['id'] ?? '' }}">
<label>عنوان تنوع<input name="variants[{{ $i }}][name]" value="{{ $variant['name'] ?? '' }}" required placeholder="مثلاً ۱۰۰ میلی‌لیتر"></label>
<label>رنگ محصول<input data-variant-color value="{{ $variant['color'] ?? '' }}" placeholder="مثلاً مشکی، نچرال، رزگلد"></label>
<label>حجم / مقدار<input type="number" min="0.001" step="0.001" name="variants[{{ $i }}][measurement_value]" value="{{ $variant['measurement_value'] ?? '' }}" placeholder="مثلاً ۱۰۰"></label>
<label>واحد حجم / مقدار<select name="variants[{{ $i }}][measurement_unit]"><option value="">بدون واحد</option><option value="ml" @selected(($variant['measurement_unit'] ?? '')==='ml')>میلی‌لیتر</option><option value="g" @selected(($variant['measurement_unit'] ?? '')==='g')>گرم</option><option value="mg" @selected(($variant['measurement_unit'] ?? '')==='mg')>میلی‌گرم</option></select></label>
<label>سایر ویژگی‌ها (اختیاری)<input data-variant-extra value="{{ $variant['attributes_text'] ?? '' }}" placeholder="مثلاً نوع پوست: خشک"></label>
<input type="hidden" data-variant-attributes name="variants[{{ $i }}][attributes_text]" value="">
<label>SKU<input name="variants[{{ $i }}][sku]" value="{{ $variant['sku'] ?? '' }}"></label>
<label>قیمت فروش<input type="number" min="0" name="variants[{{ $i }}][price]" value="{{ $variant['price'] ?? '' }}" placeholder="خالی = تماس بگیرید"></label>
<label>قیمت قبل از تخفیف<input type="number" min="0" name="variants[{{ $i }}][compare_price]" value="{{ $variant['compare_price'] ?? '' }}"></label>
@if(auth()->user()->hasPermission('inventory.manage'))<label>موجودی این تنوع<input type="number" min="0" name="variants[{{ $i }}][stock]" value="{{ $variant['stock'] ?? 0 }}" required></label>@else<p class="form-hint">موجودی این تنوع: {{ number_format($variant['stock'] ?? 0) }} (فقط مشاهده)</p><input type="hidden" name="variants[{{ $i }}][stock]" value="{{ $variant['stock'] ?? 0 }}">@endif
<label class="variant-active"><input type="checkbox" name="variants[{{ $i }}][is_active]" value="1" @checked($variant['is_active'] ?? true)> فعال برای فروش</label>
@if(auth()->user()->hasPermission('inventory.manage'))<button type="button" class="button button-outline remove-variant">حذف این تنوع</button>@endif
</div>
@endforeach
</div>
@if(auth()->user()->hasPermission('inventory.manage') || !$product->exists)<button type="button" class="button button-outline" id="add-variant">+ افزودن تنوع جدید</button>@endif
<template id="variant-template"><div class="variant-row">
<input type="hidden" name="variants[__INDEX__][id]" value="">
<label>عنوان تنوع<input name="variants[__INDEX__][name]" required placeholder="مثلاً ۱۰۰ میلی‌لیتر"></label>
<label>رنگ محصول<input data-variant-color placeholder="مثلاً مشکی، نچرال، رزگلد"></label>
<label>حجم / مقدار<input type="number" min="0.001" step="0.001" name="variants[__INDEX__][measurement_value]" placeholder="مثلاً ۱۰۰"></label>
<label>واحد حجم / مقدار<select name="variants[__INDEX__][measurement_unit]"><option value="">بدون واحد</option><option value="ml">میلی‌لیتر</option><option value="g">گرم</option><option value="mg">میلی‌گرم</option></select></label>
<label>سایر ویژگی‌ها (اختیاری)<input data-variant-extra placeholder="مثلاً نوع پوست: خشک"></label>
<input type="hidden" data-variant-attributes name="variants[__INDEX__][attributes_text]" value="">
<label>SKU<input name="variants[__INDEX__][sku]"></label>
<label>قیمت فروش<input type="number" min="0" name="variants[__INDEX__][price]" placeholder="خالی = تماس بگیرید"></label>
<label>قیمت قبل از تخفیف<input type="number" min="0" name="variants[__INDEX__][compare_price]"></label>
@if(auth()->user()->hasPermission('inventory.manage'))<label>موجودی این تنوع<input type="number" min="0" name="variants[__INDEX__][stock]" value="0" required></label>@else<input type="hidden" name="variants[__INDEX__][stock]" value="0">@endif
<label class="variant-active"><input type="checkbox" name="variants[__INDEX__][is_active]" value="1" checked> فعال برای فروش</label>
<button type="button" class="button button-outline remove-variant">حذف این تنوع</button>
</div></template>
</div>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded',function(){
 const wrap=document.getElementById('variant-rows'),tpl=document.getElementById('variant-template'),add=document.getElementById('add-variant');
 if(!wrap||!tpl||!add)return;
 let nextIndex={{ count($variantRows) }};
 add.addEventListener('click',function(){const html=tpl.innerHTML.replaceAll('__INDEX__',String(nextIndex++));wrap.insertAdjacentHTML('beforeend',html);});
 wrap.addEventListener('click',function(event){if(event.target.closest('.remove-variant'))event.target.closest('.variant-row').remove();});
 const form=wrap.closest('form');
 if(form)form.addEventListener('submit',function(){
   wrap.querySelectorAll('.variant-row').forEach(function(row){
     const color=row.querySelector('[data-variant-color]')?.value.trim()||'';
     const extra=row.querySelector('[data-variant-extra]')?.value.trim()||'';
     const hidden=row.querySelector('[data-variant-attributes]');
     if(hidden)hidden.value=[color?'رنگ: '+color:'',extra].filter(Boolean).join('، ');
   });
 });
});
</script>
<label>توضیح کوتاه<textarea name="short_description" rows="2">{{ old('short_description',$product->short_description) }}</textarea></label><label>توضیحات کامل<textarea name="description" rows="5">{{ old('description',$product->description) }}</textarea></label>
<label>متن جایگزین تصویر (SEO Alt)<input name="image_alt" value="{{ old('image_alt',$product->image_alt) }}" maxlength="190" placeholder="اگر خالی باشد از نام محصول ساخته می‌شود"></label><label>تصویر اصلی محصول (حداکثر ۵ مگابایت)<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/avif"></label>@if($product->image)<img class="admin-preview" src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->name }}"><label><input type="checkbox" name="remove_image" value="1"> حذف تصویر فعلی</label>@endif
<label>تصاویر گالری محصول (حداکثر ۸ تصویر، هرکدام ۵ مگابایت)<input type="file" name="gallery_images[]" accept="image/jpeg,image/png,image/webp,image/avif" multiple></label>@if($product->gallery)<div class="admin-gallery-grid">@foreach($product->gallery as $index=>$image)<label class="admin-gallery-item"><img src="{{ asset('storage/'.$image) }}" alt="تصویر گالری {{ $index+1 }}"><span><input type="checkbox" name="remove_gallery[]" value="{{ $index }}"> حذف تصویر</span></label>@endforeach</div>@endif
<label>مدل سه‌بعدی محصول (فایل GLB استاندارد glTF 2.0، حداکثر ۲۰ مگابایت)<input type="file" name="model_3d" accept=".glb,model/gltf-binary"></label>@if($product->model_3d)<small>مدل فعلی: {{ basename($product->model_3d) }}</small><label><input type="checkbox" name="remove_model_3d" value="1"> حذف مدل سه‌بعدی فعلی</label>@endif
<div class="admin-checks"><label><input type="checkbox" name="is_active" value="1" @checked(old('is_active',$product->is_active))> انتشار محصول</label><label><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured',$product->is_featured))> محصول منتخب</label></div>
<h3>تنظیمات سئو</h3><p class="form-hint">اگر این دو فیلد خالی باشند، عنوان و توضیحات سئو هنگام ذخیره از نام، برند و توضیحات محصول ساخته می‌شوند. مقدار دستی شما همیشه حفظ می‌شود.</p><label>عنوان سئو<input name="seo_title" value="{{ old('seo_title',$product->seo_title) }}" maxlength="190"></label><label>توضیحات متا<textarea name="seo_description" rows="2" maxlength="300">{{ old('seo_description',$product->seo_description) }}</textarea></label><label>Canonical URL<input name="canonical_url" type="url" value="{{ old('canonical_url',$product->canonical_url) }}"></label>
<button class="button button-dark" type="submit">ذخیره محصول ←</button></form></section>
@endsection