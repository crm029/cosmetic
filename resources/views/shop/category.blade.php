@extends('layouts.app')
@push('head')
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode([
 '@context'=>'https://schema.org',
 '@type'=>'CollectionPage',
 'name'=>$category->name,
 'description'=>$category->seo_description ?: $category->description,
 'url'=>url()->current(),
 'mainEntity'=>[
  '@type'=>'ItemList',
  'numberOfItems'=>$products->count(),
  'itemListElement'=>$products->values()->map(fn($product,$index)=>[
   '@type'=>'ListItem',
   'position'=>$index+1,
   'url'=>route('products.show',$product),
   'name'=>$product->name,
   'image'=>$product->image ? asset('storage/'.$product->image) : null,
  ])->map(fn($item)=>array_filter($item,fn($value)=>$value!==null))->all(),
 ]
],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>[
 ['@type'=>'ListItem','position'=>1,'name'=>'خانه','item'=>route('home')],
 ['@type'=>'ListItem','position'=>2,'name'=>'فروشگاه','item'=>route('shop')],
 ['@type'=>'ListItem','position'=>3,'name'=>$category->name,'item'=>url()->current()]
]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
@endpush
@section('content')
<section class="page-intro"><span class="eyebrow">THE COLLECTION</span><h1>{{ $category->name }}</h1><p>{{ $category->description ?: 'انتخاب‌هایی برای روتین مراقبت روزانه تو.' }}</p>@if($category->image)
<img class="category-hero-image" src="{{ asset('storage/'.$category->image) }}" alt="{{ $category->name }}" loading="lazy">
@endif</section>
<section class="section-block"><div class="section-heading"><div><span class="eyebrow">CURATED FOR YOU</span><h2>محصولات این دسته</h2></div><a class="text-link" href="{{ route('shop') }}">بازگشت به فروشگاه ←</a></div>
<div class="product-grid">@forelse($products as $product)@include('shop.partials.product-card', ['product' => $product, 'cardClass' => 'product-card', 'categoryLabel' => $category->name])@empty<p class="empty-products">هنوز محصولی در این دسته ثبت نشده است.</p>@endforelse</div>
<div class="pagination-wrap">{{ $products->links() }}</div></section>
@endsection