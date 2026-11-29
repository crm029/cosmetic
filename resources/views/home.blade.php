@extends('layouts.app')
@push('head')
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'WebSite','name'=>config('app.name'),'url'=>route('home'),'inLanguage'=>'fa-IR'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'Organization','name'=>config('app.name'),'url'=>route('home')],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
@endpush
@section('content')
<section class="hero"><div class="hero-copy"><span class="eyebrow"><i></i> THE ART OF EVERYDAY CARE</span><h1>زیبایی،<br><em>در تعادل</em> معنا می‌شود.</h1><p>مجموعه‌ای از انتخاب‌های هوشمندانه برای مراقبت از پوست، مو و لحظه‌های کوچکِ حال خوب.</p><a class="button button-dark" href="{{ route('shop') }}">کشف مجموعه <span>←</span></a><div class="hero-note"><span>01 / 03</span><span>CURATED FOR YOU</span></div></div>
<div class="hero-art immersive-stage" aria-label="نمایش سه‌بعدی محصول منتخب فروشگاه">
<div class="stage-ring"></div><div class="stage-disc"></div>
@if($products->first()?->image)
<img class="stage-product" src="{{ asset('storage/'.$products->first()->image) }}" alt="{{ $products->first()->name }}">
<div class="stage-label">{{ $products->first()->name }}</div>
@else
<div class="stage-label">YOUR NEXT BEAUTY RITUAL</div>
@endif
</div><div class="hero-side-label">SKINCARE · HAIRCARE · WELLNESS</div></section>
<section class="trust-strip"><span>✳ انتخاب آگاهانه</span><span>✳ تجربه خرید ساده</span><span>✳ مراقبت روزانه</span><span>✳ زیبایی ماندگار</span></section>
<section class="section-block"><div class="section-heading"><div><span class="eyebrow">EXPLORE BY CATEGORY</span><h2>دنیای مراقبت تو</h2></div><a class="text-link" href="{{ route('shop') }}">مشاهده همه ←</a></div><div class="category-grid">
@forelse($categories as $category)<a class="category-card" href="{{ route('categories.show',$category) }}"><div class="category-art category-tone-{{ $loop->iteration % 4 }}">@if($category->image)<img src="{{ asset('storage/'.$category->image) }}" alt="{{ $category->name }}" loading="lazy">@endif<span>{{ str_pad($loop->iteration,2,'0',STR_PAD_LEFT) }}</span></div><h3>{{ $category->name }}</h3><small>مشاهده محصولات ←</small></a>
@empty @foreach(['مراقبت پوست','مراقبت مو','آرایشی','بهداشت و بدن'] as $label)<a class="category-card" href="{{ route('shop') }}"><div class="category-art category-tone-{{ $loop->iteration % 4 }}"><span>0{{ $loop->iteration }}</span></div><h3>{{ $label }}</h3><small>به‌زودی در مجموعه ←</small></a>@endforeach @endforelse</div></section>
<section class="editorial" id="story"><div class="editorial-art"><div class="editorial-disc"></div><span>LESS, BUT<br>BETTER.</span></div><div class="editorial-copy"><span class="eyebrow">A MORE MINDFUL ROUTINE</span><h2>مراقبت، یک<br><em>حس خوب</em> است.</h2><p>قرار نیست روتین پیچیده باشد. ما اینجا هستیم تا پیدا کردن انتخاب مناسب، ساده‌تر و لذت‌بخش‌تر شود.</p><a class="text-link" href="{{ route('shop') }}">شروع کشف کردن ←</a></div></section>
<section class="section-block"><div class="section-heading"><div><span class="eyebrow">THE CURRENT EDIT</span><h2>انتخاب‌های تازه</h2></div><a class="text-link" href="{{ route('shop') }}">همه محصولات ←</a></div><div class="product-grid">
@forelse($products as $product)<a class="product-card" href="{{ route('products.show',$product) }}"><div class="product-image">@if($product->image)<img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->name }}" loading="lazy">@else<div class="product-placeholder"><span></span></div>@endif @if($product->is_featured)<b class="product-tag">منتخب</b>@endif</div><div class="product-meta"><span>{{ $product->category?->name ?? 'مجموعه زیبایی' }}</span><span>♡</span></div><h3>{{ $product->name }}</h3>@include('components.product-price',['product'=>$product])</a>
@empty <div class="empty-products">محصولات فروشگاه پس از ثبت توسط مدیر، در این بخش نمایش داده می‌شوند.</div>@endforelse</div></section>
@endsection