@extends('layouts.app')

@push('head')
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode($productSchema, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) !!}</script>
@endpush

@section('content')
<section class="section-block product-detail">
    <div class="detail-image">
        @if($product->model_3d)
            <div class="product-3d-viewer" role="region" aria-label="نمایش سه‌بعدی محصول؛ برای چرخاندن لمس یا ماوس را حرکت دهید" data-model-url="{{ asset('storage/'.$product->model_3d) }}">
                @if($product->image)
                    <img class="product-3d-fallback" src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->image_alt ?: $product->name }}">
                @else
                    <div class="product-3d-fallback product-placeholder detail-placeholder"><span></span></div>
                @endif
            </div>
        @else
            @if($product->image)
                <img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->image_alt ?: $product->name }}">
            @else
                <div class="product-placeholder detail-placeholder" data-3d-placeholder="true"><span></span></div>
            @endif
        @endif

        @if($product->gallery)
            <div class="product-gallery">
                @foreach($product->gallery as $image)
                    <img src="{{ asset('storage/'.$image) }}" alt="{{ ($product->image_alt ?: $product->name) }} - تصویر {{ $loop->iteration }}" loading="lazy">
                @endforeach
            </div>
        @endif
    </div>

    <div class="detail-copy">
        <span class="eyebrow">{{ $product->category?->name ?? 'THE BEAUTY EDIT' }}</span>
        <h1>{{ $product->name }}</h1>
        @if($product->brand)<p class="product-brand">برند: {{ $product->brand }}</p>@endif
        <p>{{ $product->short_description }}</p>
        @if($variants->isNotEmpty())
            <label class="variant-select-label">انتخاب نوع / حجم / رنگ
                <select name="variant_id" id="product-variant-select" form="variant-cart-form">
                    <option value="">ابتدا تنوع موردنظر را انتخاب کنید</option>
                    @foreach($variants as $variant)
                        <option value="{{ $variant->id }}" data-price="{{ $variant->price ?? '' }}" data-compare="{{ $variant->compare_price ?? '' }}" data-stock="{{ $variant->available_stock }}" @selected(old('variant_id')==$variant->id)>
                            {{ $variant->name }}@if($variant->attributes) — {{ collect($variant->attributes)->except(['مقدار','واحد'])->map(fn($value,$key)=>$key.': '.$value)->when(isset($variant->attributes['مقدار'],$variant->attributes['واحد']),fn($items)=>$items->push('اندازه: '.$variant->attributes['مقدار'].' '.$variant->attributes['واحد']))->implode('، ') }}@endif
                        </option>
                    @endforeach
                </select>
            </label>
        @endif
        <div class="product-detail-price" id="product-detail-price">
            @if(!$variants->isNotEmpty())
                @if($product->compare_price && $product->price !== null && $product->compare_price > $product->price)<del>{{ number_format($product->compare_price) }} تومان</del><span class="sale-badge">پیشنهاد ویژه</span>@endif
                <strong class="detail-price">{{ $product->price !== null ? number_format($product->price).' تومان' : 'تماس بگیرید' }}</strong>
            @else
                <strong class="detail-price">انتخاب تنوع</strong>
            @endif
        </div>
        <p class="stock-note" id="product-stock-note">{{ $variants->isNotEmpty() ? 'برای مشاهده قیمت و موجودی، تنوع را انتخاب کنید.' : ($availableStock > 0 ? 'موجود در فروشگاه' : 'در حال حاضر ناموجود یا رزروشده') }}</p>
        @if($variants->isNotEmpty())
            <form method="POST" action="{{ route('cart.add',$product) }}" class="add-cart-form product-purchase-form" id="variant-cart-form">
                @csrf
                <label>تعداد<input type="number" name="quantity" id="product-quantity" min="1" max="20" value="1"></label>
                <div class="purchase-actions">
                    <button class="button button-dark" type="submit" name="intent" value="add" id="product-add-button" disabled>افزودن به سبد خرید</button>
                    <button class="button button-outline" type="submit" name="intent" value="buy_now" id="product-buy-button" disabled>خرید آنلاین ←</button>
                </div>
            </form>
            <a class="button button-outline" id="product-contact-link" href="{{ route('contact.index') }}" hidden>استعلام قیمت و خرید</a>
        @elseif($product->price !== null && $availableStock > 0)
            <form method="POST" action="{{ route('cart.add',$product) }}" class="add-cart-form product-purchase-form" id="variant-cart-form">
                @csrf
                <label>تعداد<input type="number" name="quantity" min="1" max="{{ min(20,$availableStock) }}" value="1"></label>
                <div class="purchase-actions">
                    <button class="button button-dark" type="submit" name="intent" value="add" id="product-add-button">افزودن به سبد خرید</button>
                    <button class="button button-outline" type="submit" name="intent" value="buy_now" id="product-buy-button">خرید آنلاین ←</button>
                </div>
            </form>
        @elseif($product->price !== null)
            <button class="button button-dark" type="button" disabled>ناموجود</button>
        @else
            <a class="button button-dark" href="{{ route('contact.index') }}">استعلام قیمت و خرید</a>
        @endif
        <p class="cart-feedback" id="product-cart-feedback" role="status" aria-live="polite" hidden></p>
        <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.addEventListener('DOMContentLoaded',function(){
            const select=document.getElementById('product-variant-select');
            const form=document.getElementById('variant-cart-form');
            const addButton=document.getElementById('product-add-button');
            const buyButton=document.getElementById('product-buy-button');
            const quantity=document.getElementById('product-quantity');
            const feedback=document.getElementById('product-cart-feedback');
            const contactLink=document.getElementById('product-contact-link');
            const priceBox=document.getElementById('product-detail-price');
            const stockNote=document.getElementById('product-stock-note');

            function refresh(){
                if(!select)return;
                const option=select.options[select.selectedIndex];
                const chosen=!!option.value;
                const price=option.dataset.price;
                const stock=parseInt(option.dataset.stock||'0',10);
                const compare=option.dataset.compare;
                const canBuy=chosen&&price!==''&&stock>0;
                priceBox.innerHTML=!chosen?'<strong class="detail-price">انتخاب تنوع</strong>':(price===''?'<strong class="detail-price">تماس بگیرید</strong>':(compare&&Number(compare)>Number(price)?'<del>'+Number(compare).toLocaleString('fa-IR')+' تومان</del> <strong class="detail-price">'+Number(price).toLocaleString('fa-IR')+' تومان</strong>':'<strong class="detail-price">'+Number(price).toLocaleString('fa-IR')+' تومان</strong>'));
                stockNote.textContent=!chosen?'برای مشاهده قیمت و موجودی، تنوع را انتخاب کنید.':(stock>0?'موجودی: '+stock.toLocaleString('fa-IR')+' عدد':'این تنوع ناموجود است.');
                quantity.max=String(Math.max(1,Math.min(20,stock)));
                if(Number(quantity.value)>Number(quantity.max))quantity.value=quantity.max;
                addButton.disabled=!canBuy;
                buyButton.disabled=!canBuy;
                if(contactLink)contactLink.hidden=!(chosen&&price==='');
            }
            if(select){select.addEventListener('change',refresh);refresh();}

            if(form&&addButton){
                form.addEventListener('submit',async function(event){
                    if(event.submitter&&event.submitter.value==='buy_now')return;
                    event.preventDefault();
                    const data=new FormData(form);data.set('intent','add');
                    addButton.disabled=true;
                    if(buyButton)buyButton.disabled=true;
                    feedback.hidden=false;feedback.textContent='در حال افزودن محصول به سبد خرید…';
                    try{
                        const response=await fetch(form.action,{method:'POST',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:data,credentials:'same-origin'});
                        const result=await response.json();
                        if(!response.ok)throw new Error(result.message||'افزودن محصول انجام نشد.');
                        feedback.textContent=result.message;
                        const cartCount=document.querySelector('.taha-cart span');
                        if(cartCount)cartCount.textContent=Number(result.cart_count).toLocaleString('fa-IR');
                    }catch(error){feedback.textContent=error.message||'خطا در ارتباط با فروشگاه. دوباره تلاش کن.';}
                    finally{if(select)refresh();else addButton.disabled=false;if(buyButton&&!select)buyButton.disabled=false;}
                });
            }
        });
        </script>
        <div class="detail-description">{!! nl2br(e($product->description)) !!}</div>
    </div>
</section>

@include('shop.partials.reviews')

@if($relatedProducts->isNotEmpty())
<section class="section-block related-products">
    <div class="section-heading">
        <div><span class="eyebrow">YOU MAY ALSO LIKE</span><h2>شاید این‌ها را هم دوست داشته باشی</h2></div>
        <a class="text-link" href="{{ route('shop') }}">مشاهده همه محصولات ←</a>
    </div>
    <div class="product-grid">
        @foreach($relatedProducts as $relatedProduct)
            <a class="product-card" href="{{ route('products.show',$relatedProduct) }}">
                <div class="product-image">
                    @if($relatedProduct->image)
                        <img src="{{ asset('storage/'.$relatedProduct->image) }}" alt="{{ $relatedProduct->name }}" loading="lazy">
                    @else
                        <div class="product-placeholder"><span></span></div>
                    @endif
                </div>
                <div class="product-meta"><span>{{ $relatedProduct->category?->name ?? 'THE BEAUTY EDIT' }}</span></div>
                <h3>{{ $relatedProduct->name }}</h3>
                @include('components.product-price',['product'=>$relatedProduct])
            </a>
        @endforeach
    </div>
</section>
@endif
@endsection
