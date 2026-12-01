@extends('layouts.app')
@push('head')
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'WebSite','name'=>$storeSettings->store_name,'url'=>route('home'),'inLanguage'=>'fa-IR'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'Organization','name'=>$storeSettings->store_name,'url'=>route('home')],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
@endpush
@section('content')
<div class="taha-home">
<section class="taha-hero" id="home">
 <div class="taha-hero-copy">
  <span class="taha-kicker">THE NEW BEAUTY EXPERIENCE</span>
  <h1>زیبایی،<br><em>فراتر از انتظار</em></h1>
  <p>به دنیای محصولات منتخب زیبایی خوش آمدید؛ مجموعه‌ای از انتخاب‌های باکیفیت برای مراقبت، زیبایی و حال خوب شما.</p>
  <div class="taha-hero-actions"><a class="taha-primary" href="{{ route('shop') }}">مشاهده محصولات <span>←</span></a><a class="taha-secondary" href="#categories">کشف مجموعه‌ها</a></div>
  <div class="taha-hero-note"><span>TAHA COSMETIC</span><span>·</span><span>BEAUTY & CARE COLLECTION</span></div>
 </div>
 <div class="taha-scene" aria-label="ترکیب هنری سه‌بعدی محصولات زیبایی">
  <div class="taha-scene-glow"></div><div class="taha-orbit taha-orbit-one"></div><div class="taha-orbit taha-orbit-two"></div>
  <div class="taha-pedestal"></div><div class="taha-bottle taha-bottle-main"><i></i><b>TAHA</b><small>BEAUTY</small></div><div class="taha-bottle taha-bottle-small"><i></i></div><div class="taha-orb"></div>
  <span class="taha-scene-caption">01 / SIGNATURE COLLECTION</span>
 </div>
</section>
<div class="taha-marquee" aria-label="دسته‌بندی‌های فروشگاه"><div class="taha-marquee-track">
 @forelse($categories as $category)<span>{{ $category->name }}</span>@empty<span>SKINCARE</span><span>MAKEUP</span><span>HAIRCARE</span><span>BEAUTY & CARE</span>@endforelse
 @forelse($categories as $category)<span>{{ $category->name }}</span>@empty<span>SKINCARE</span><span>MAKEUP</span><span>HAIRCARE</span><span>BEAUTY & CARE</span>@endforelse
</div></div>
<section class="taha-section" id="categories">
 <div class="taha-section-head"><div><span class="taha-kicker">EXPLORE COLLECTIONS</span><h2>دنیای محصولات</h2></div><p>انتخابی برای هر سلیقه و هر سبک زندگی</p></div>
 <div class="taha-category-grid">
 @forelse($categories as $category)
 <a class="taha-category-card" href="{{ route('categories.show',$category) }}">
  <div class="taha-category-art tone-{{ $loop->iteration % 4 }}">@if($category->image)<img src="{{ asset('storage/'.$category->image) }}" alt="{{ $category->name }}" loading="lazy">@else<span>{{ str_pad($loop->iteration,2,'0',STR_PAD_LEFT) }}</span><i></i>@endif</div>
  <div class="taha-category-meta"><small>{{ str_pad($loop->iteration,2,'0',STR_PAD_LEFT) }} / COLLECTION</small><h3>{{ $category->name }}</h3><span>مشاهده محصولات ←</span></div>
 </a>
 @empty
 <div class="taha-empty">دسته‌بندی‌ها پس از ثبت در پنل مدیریت، در این بخش نمایش داده می‌شوند.</div>
 @endforelse
 </div>
</section>
<section class="taha-editorial">
 <div class="taha-editorial-art"><div class="taha-editorial-ring"></div><span>LESS, BUT<br>BETTER.</span><i></i></div>
 <div class="taha-editorial-copy"><span class="taha-kicker">A MORE MINDFUL ROUTINE</span><h2>مراقبت، یک<br><em>حس خوب</em> است.</h2><p>قرار نیست انتخاب محصولات زیبایی پیچیده باشد. در طاها کازمتیک تلاش می‌کنیم تجربه‌ای ساده و دلنشین برای کشف محصولات مورد علاقه‌تان فراهم کنیم.</p><a class="taha-text-link" href="{{ route('about') }}">داستان طاها کازمتیک ←</a></div>
</section>
<section class="taha-section" id="products">
 <div class="taha-section-head"><div><span class="taha-kicker">THE CURRENT EDIT</span><h2>انتخاب‌های تازه</h2></div><a class="taha-text-link" href="{{ route('shop') }}">مشاهده همه محصولات ←</a></div>
 <div class="taha-product-grid">
 @forelse($products as $product)
 <a class="taha-product-card" href="{{ route('products.show',$product) }}">
  <div class="taha-product-image">
   @if($product->image)<img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->name }}" loading="lazy">@else<div class="taha-product-placeholder"><span></span></div>@endif
   @if($product->is_featured)<b class="taha-product-tag">منتخب طاها</b>@endif
   @if($product->stock < 1)<b class="taha-stock-tag">ناموجود</b>@endif
  </div>
  <div class="taha-product-meta"><span>{{ $product->category?->name ?? 'مجموعه زیبایی' }}</span><span>مشاهده محصول ↗</span></div>
  <h3>{{ $product->name }}</h3>
  @if($product->short_description)<p>{{ \Illuminate\Support\Str::limit($product->short_description,78) }}</p>@endif
  @include('components.product-price',['product'=>$product])
 </a>
 @empty<div class="taha-empty">محصولات فروشگاه پس از ثبت توسط مدیر، در این بخش نمایش داده می‌شوند.</div>@endforelse
 </div>
</section>
@if($featuredProduct)
<section class="taha-featured">
 <div class="taha-featured-visual">
  @if($featuredProduct->image)<img src="{{ asset('storage/'.$featuredProduct->image) }}" alt="{{ $featuredProduct->name }}" loading="lazy">@else<div class="taha-featured-bottle"><span>TAHA</span></div>@endif
  <span class="taha-featured-stamp">TAHA<br>EDIT</span>
 </div>
 <div class="taha-featured-copy"><span class="taha-kicker">TAHA EDITOR'S PICK</span><h2>پیشنهاد ویژه<br><em>طاها کازمتیک</em></h2><h3>{{ $featuredProduct->name }}</h3>@if($featuredProduct->short_description)<p>{{ $featuredProduct->short_description }}</p>@endif @include('components.product-price',['product'=>$featuredProduct])<a class="taha-primary" href="{{ route('products.show',$featuredProduct) }}">مشاهده جزئیات محصول <span>←</span></a></div>
</section>
@endif
<section class="taha-about" id="about">
 <div><span class="taha-kicker">ABOUT TAHA COSMETIC</span><h2>زیبایی با<br><em>انتخابی مطمئن</em></h2></div>
 <div><p>طاها کازمتیک با رویکردی حرفه‌ای در زمینه عرضه محصولات آرایشی و بهداشتی فعالیت می‌کند. هدف ما ایجاد تجربه‌ای متمایز در کشف و انتخاب محصولات باکیفیت و فراهم کردن خریدی ساده و مطمئن است.</p><div class="taha-values"><span>QUALITY</span><span>AUTHENTICITY</span><span>GLOBAL BEAUTY</span></div><a class="taha-text-link" href="{{ route('about') }}">بیشتر درباره ما ←</a></div>
</section>
</div>
@endsection