@extends('layouts.app')

@section('content')
<section class="catalog-hero">
    <div>
        <span class="eyebrow">TAHA COSMETIC · THE BEAUTY EDIT</span>
        <h1>دنیای <em>زیبایی</em> تو</h1>
        <p>محصول موردنظرت را پیدا کن؛ از مراقبت پوست و مو تا انتخاب‌های روزانه زیبایی.</p>
    </div>
    <span class="catalog-hero-mark" aria-hidden="true">T</span>
</section>

<section class="section-block shop-layout">
    <aside class="shop-sidebar">
        <form class="shop-filter-form" method="GET" action="{{ route('shop') }}" id="shop-filter-form">
            @if(request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
            @if(request('sort'))<input type="hidden" name="sort" value="{{ request('sort') }}">@endif

            <div class="filter-heading">
                <div><span class="eyebrow">REFINE YOUR ROUTINE</span><h2>فیلتر محصولات</h2></div>
                <a href="{{ route('shop') }}">حذف همه</a>
            </div>

            <details class="filter-group" open>
                <summary>دسته‌بندی</summary>
                <label class="filter-option">
                    <input type="radio" name="category" value="" @checked(!request('category'))>
                    <span>همه دسته‌ها</span>
                </label>
                @foreach($categories as $category)
                    <label class="filter-option">
                        <input type="radio" name="category" value="{{ $category->slug }}" @checked(request('category')===$category->slug)>
                        <span>{{ $category->name }}</span>
                    </label>
                @endforeach
            </details>

            @if($brands->isNotEmpty())
            <details class="filter-group" open>
                <summary>برند</summary>
                <label class="filter-option">
                    <input type="radio" name="brand" value="" @checked(!request('brand'))>
                    <span>همه برندها</span>
                </label>
                @foreach($brands as $brand)
                    <label class="filter-option">
                        <input type="radio" name="brand" value="{{ $brand }}" @checked(request('brand')===$brand)>
                        <span>{{ $brand }}</span>
                    </label>
                @endforeach
            </details>
            @endif

            <details class="filter-group" open>
                <summary>محدوده قیمت <small>تومان</small></summary>
                <div class="price-range-fields">
                    <label>از<input type="number" name="min_price" min="0" value="{{ request('min_price') }}" placeholder="حداقل"></label>
                    <label>تا<input type="number" name="max_price" min="0" value="{{ request('max_price') }}" placeholder="حداکثر"></label>
                </div>
            </details>

            <div class="filter-stock-row">
                <label class="filter-option">
                    <input type="checkbox" name="in_stock" value="1" @checked(request()->boolean('in_stock'))>
                    <span>فقط کالاهای موجود</span>
                </label>
            </div>

            <button class="filter-apply-button" type="submit">اعمال فیلترها <span>←</span></button>
        </form>
    </aside>

    <div class="shop-results">
        @if($errors->any())<p class="notice-error">{{ $errors->first() }}</p>@endif

        <div class="catalog-toolbar">
            <div class="catalog-search-wrap">
                <form class="catalog-search" method="GET" action="{{ route('shop') }}" role="search" autocomplete="off">
                    @foreach(request()->except(['q','page']) as $key=>$value)
                        @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                    @endforeach
                    <span aria-hidden="true">⌕</span>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="نام محصول، برند یا کد محصول را جست‌وجو کن..." aria-label="جست‌وجوی محصولات" data-live-search="{{ route('shop.suggestions') }}" aria-autocomplete="list" aria-controls="catalog-search-suggestions">
                    <button type="submit">جست‌وجو</button>
                </form>
                <div class="catalog-search-suggestions" id="catalog-search-suggestions" role="listbox" hidden></div>
            </div>
            <div class="catalog-results-meta">
                <span>{{ number_format($products->total()) }} محصول</span>
                <label>مرتب‌سازی
                    <select name="sort" form="shop-filter-form" onchange="document.getElementById('shop-filter-form').requestSubmit()">
                        <option value="latest" @selected(request('sort','latest')==='latest')>جدیدترین</option>
                        <option value="price_asc" @selected(request('sort')==='price_asc')>ارزان‌ترین</option>
                        <option value="price_desc" @selected(request('sort')==='price_desc')>گران‌ترین</option>
                    </select>
                </label>
            </div>
        </div>

        @if(request()->hasAny(['category','brand','min_price','max_price','in_stock','q']))
            <div class="active-filter-note">فیلترهای انتخاب‌شده روی نتایج اعمال شده‌اند. <a href="{{ route('shop') }}">نمایش همه محصولات</a></div>
        @endif

        <div class="product-grid">
            @forelse($products as $product)
                <a class="product-card" href="{{ route('products.show',$product) }}">
                    <div class="product-image">
                        @if($product->image)
                            <img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->image_alt ?: $product->name }}" loading="lazy">
                        @else
                            <div class="product-placeholder"><span></span></div>
                        @endif
                    </div>
                    <div class="product-meta"><span>{{ $product->brand ?: ($product->category?->name ?? 'زیبایی') }}</span><span>{{ $product->category?->name }}</span></div>
                    <h3>{{ $product->name }}</h3>
                    @include('components.product-price',['product'=>$product])
                </a>
            @empty
                <div class="catalog-empty">
                    <span>✧</span>
                    <h3>محصولی با این مشخصات پیدا نشد</h3>
                    <p>فیلترها را تغییر بده یا همه محصولات را ببین.</p>
                    <a href="{{ route('shop') }}">نمایش همه محصولات</a>
                </div>
            @endforelse
        </div>
        <div class="pagination-wrap">{{ $products->links() }}</div>
    </div>
</section>

@push('head')
<style>
.catalog-hero{position:relative;overflow:hidden;min-height:220px;padding:48px clamp(24px,9vw,140px);display:flex;align-items:center;justify-content:space-between;background:linear-gradient(115deg,var(--taha-surface),var(--taha-bg));color:var(--taha-text)}
.catalog-hero .eyebrow{color:var(--taha-accent)}.catalog-hero h1{font-size:clamp(34px,4vw,54px);font-weight:400;margin:12px 0 5px}.catalog-hero h1 em{font-family:Georgia,serif;color:var(--taha-accent);font-weight:400}.catalog-hero p{margin:0;color:var(--taha-muted);font-size:13px;line-height:2}.catalog-hero-mark{font:italic 160px Georgia,serif;color:var(--taha-accent);opacity:.12;line-height:1}
.shop-layout{display:grid;grid-template-columns:265px minmax(0,1fr);gap:34px;align-items:start}.shop-sidebar{min-width:0}.shop-filter-form{position:sticky;top:18px;padding:22px;border:1px solid var(--taha-line);border-radius:16px;background:var(--taha-surface);color:var(--taha-text);box-shadow:0 12px 35px #0000000b}.filter-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;padding-bottom:15px;border-bottom:1px solid var(--taha-line)}.filter-heading h2{font-size:17px;font-weight:500;margin:5px 0 0}.filter-heading a,.active-filter-note a{font-size:10px;color:var(--taha-accent);text-decoration:underline;text-underline-offset:4px}.filter-group{padding:17px 0;border-bottom:1px solid var(--taha-line)}.filter-group summary{display:flex;justify-content:space-between;align-items:center;cursor:pointer;list-style:none;font-size:12px;font-weight:500}.filter-group summary::-webkit-details-marker{display:none}.filter-group summary:after{content:'＋';color:var(--taha-accent);font-size:15px}.filter-group[open] summary:after{content:'−'}.filter-group summary small{margin-right:auto;margin-left:8px;color:var(--taha-muted);font-size:9px}.filter-option{display:flex;align-items:center;gap:9px;padding:9px 0 0;color:var(--taha-muted);font-size:11px;cursor:pointer}.filter-option input{accent-color:var(--taha-accent);width:15px;height:15px;margin:0}.price-range-fields{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:13px}.price-range-fields label{display:grid;gap:6px;color:var(--taha-muted);font-size:10px}.price-range-fields input{width:100%;min-width:0;padding:10px 8px;border:1px solid var(--taha-line);border-radius:8px;background:var(--taha-bg);color:var(--taha-text);font:11px Vazirmatn}.filter-stock-row{padding:13px 0}.filter-apply-button{width:100%;padding:12px 15px;border:0;border-radius:9px;background:var(--taha-accent);color:#211b16;font:500 12px Vazirmatn;cursor:pointer}.filter-apply-button span{margin-right:8px}.catalog-toolbar{display:grid;gap:18px;margin-bottom:20px}.catalog-search-wrap{position:relative;z-index:3}.catalog-search{display:flex;align-items:center;gap:10px;padding:7px 15px;border:1px solid var(--taha-line);border-radius:12px;background:var(--taha-surface);box-shadow:0 8px 25px #00000008}.catalog-search>span{font-size:25px;color:var(--taha-accent)}.catalog-search input{flex:1;min-width:0;padding:10px 0;border:0;outline:0;background:transparent;color:var(--taha-text);font:12px Vazirmatn}.catalog-search input::placeholder{color:var(--taha-muted)}.catalog-search button{padding:9px 16px;border:0;border-radius:8px;background:var(--taha-accent);color:#211b16;font:11px Vazirmatn;cursor:pointer}.catalog-search-suggestions{position:absolute;top:calc(100% + 7px);right:0;left:0;overflow:hidden;border:1px solid var(--taha-line);border-radius:12px;background:var(--taha-surface);box-shadow:0 18px 45px #0002}.catalog-suggestion{display:flex;align-items:center;gap:12px;padding:10px 14px;border-bottom:1px solid var(--taha-line);color:var(--taha-text)}.catalog-suggestion:last-child{border-bottom:0}.catalog-suggestion:hover{background:var(--taha-bg)}.catalog-suggestion img,.catalog-suggestion-placeholder{width:44px;height:44px;flex:0 0 44px;border-radius:8px;object-fit:cover;background:var(--taha-bg)}.catalog-suggestion-copy{display:grid;gap:3px;min-width:0}.catalog-suggestion-copy strong{font-size:11px;font-weight:500}.catalog-suggestion-copy small{font-size:9px;color:var(--taha-muted)}.catalog-suggestion-empty{padding:15px;color:var(--taha-muted);font-size:11px}.catalog-results-meta{display:flex;justify-content:space-between;align-items:center;color:var(--taha-muted);font-size:11px}.catalog-results-meta label{display:flex;align-items:center;gap:9px}.catalog-results-meta select{padding:8px 11px;border:1px solid var(--taha-line);border-radius:8px;background:var(--taha-surface);color:var(--taha-text);font:11px Vazirmatn}.active-filter-note{margin:0 0 18px;padding:10px 13px;border-radius:8px;background:var(--taha-surface);color:var(--taha-muted);font-size:10px}.shop-results .product-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:22px}.catalog-empty{grid-column:1/-1;text-align:center;padding:65px 20px;border:1px dashed var(--taha-line);border-radius:15px;color:var(--taha-muted)}.catalog-empty>span{font-size:35px;color:var(--taha-accent)}.catalog-empty h3{color:var(--taha-text);font-size:17px;font-weight:500}.catalog-empty p{font-size:11px}.catalog-empty a{display:inline-block;margin-top:10px;padding:10px 17px;border-radius:8px;background:var(--taha-accent);color:#211b16;font-size:11px}
@media(max-width:1050px){.shop-layout{grid-template-columns:235px minmax(0,1fr);gap:22px}.shop-results .product-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:700px){.catalog-hero{min-height:185px;padding:34px 22px}.catalog-hero-mark{font-size:105px}.shop-layout{grid-template-columns:1fr;gap:22px;padding-top:35px}.shop-filter-form{position:static;padding:16px}.shop-results .product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:15px 10px}.catalog-search{padding:6px 10px}.catalog-search input{font-size:11px}.catalog-search button{padding:8px 10px}.catalog-results-meta{font-size:10px}.catalog-results-meta select{max-width:130px}.catalog-suggestion{padding:9px}.catalog-suggestion img,.catalog-suggestion-placeholder{width:38px;height:38px;flex-basis:38px}}
</style>
@endpush

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded',function(){
    const input=document.querySelector('[data-live-search]');
    const panel=document.getElementById('catalog-search-suggestions');
    if(!input||!panel)return;
    let timer=null,controller=null,lastQuery='';
    const close=()=>{panel.hidden=true;panel.replaceChildren();};
    const money=value=>Number(value).toLocaleString('fa-IR')+' تومان';
    input.addEventListener('input',function(){
        const query=input.value.trim();
        clearTimeout(timer);
        if(query.length<2){close();return;}
        timer=setTimeout(async()=>{
            if(controller)controller.abort();
            controller=new AbortController();
            lastQuery=query;
            try{
                const response=await fetch(input.dataset.liveSearch+'?q='+encodeURIComponent(query),{headers:{'Accept':'application/json'},signal:controller.signal});
                if(!response.ok)throw new Error('search failed');
                const payload=await response.json();
                if(input.value.trim()!==lastQuery)return;
                panel.replaceChildren();
                if(!payload.results.length){
                    const empty=document.createElement('div');empty.className='catalog-suggestion-empty';empty.textContent='محصولی با این عبارت پیدا نشد.';panel.append(empty);
                }else{
                    payload.results.forEach(item=>{
                        const link=document.createElement('a');link.className='catalog-suggestion';link.href=item.url;link.setAttribute('role','option');
                        if(item.image){const img=document.createElement('img');img.src=item.image;img.alt='';img.loading='lazy';link.append(img);}
                        else{const placeholder=document.createElement('span');placeholder.className='catalog-suggestion-placeholder';link.append(placeholder);}
                        const copy=document.createElement('span');copy.className='catalog-suggestion-copy';
                        const name=document.createElement('strong');name.textContent=item.name;copy.append(name);
                        const meta=document.createElement('small');meta.textContent=[item.brand,item.category,item.price!==null?money(item.price):'استعلام قیمت'].filter(Boolean).join(' · ');copy.append(meta);
                        link.append(copy);panel.append(link);
                    });
                }
                panel.hidden=false;
            }catch(error){if(error.name!=='AbortError')close();}
        },260);
    });
    input.addEventListener('keydown',event=>{if(event.key==='Escape')close();});
    document.addEventListener('click',event=>{if(!panel.contains(event.target)&&event.target!==input)close();});
});
</script>
@endpush
@endsection
