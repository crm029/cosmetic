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
            @php
                $variantGroups = [];
                $variantPickerData = [];
                foreach ($variants as $variant) {
                    $attributes = collect($variant->attributes ?? []);
                    if ($attributes->has('مقدار') && $attributes->has('واحد')) {
                        $attributes->put('اندازه', trim($attributes->get('مقدار').' '.$attributes->get('واحد')));
                        $attributes->forget(['مقدار', 'واحد']);
                    }
                    if ($attributes->isEmpty()) {
                        $attributes->put('نوع', $variant->name);
                    }
                    $normalized = [];
                    foreach ($attributes as $key => $value) {
                        if (is_scalar($value) && trim((string) $value) !== '') {
                            $normalized[(string) $key] = trim((string) $value);
                            $variantGroups[(string) $key][trim((string) $value)] = true;
                        }
                    }
                    $variantPickerData[] = [
                        'id' => $variant->id,
                        'attributes' => $normalized,
                        'price' => $variant->price,
                        'compare' => $variant->compare_price,
                        'stock' => (int) $variant->available_stock,
                        'unitManaged' => (bool) $variant->unit_managed,
                        'unitStocks' => $variant->unit_stock_breakdown,
                        'name' => $variant->name,
                    ];
                }
                $variantGroups = collect($variantGroups)->map(fn ($values) => array_keys($values))->all();
                $colorMap = [
                    'مشکی' => '#202020', 'سیاه' => '#202020', 'سفید' => '#ffffff',
                    'قرمز' => '#c62828', 'زرشکی' => '#800020', 'صورتی' => '#e88ca8',
                    'گلبهی' => '#e9a18d', 'نارنجی' => '#ed8b23', 'زرد' => '#f2cf45',
                    'طلایی' => '#c9a84c', 'نقره‌ای' => '#c0c0c0', 'نقره ای' => '#c0c0c0',
                    'قهوه‌ای' => '#795548', 'قهوه ای' => '#795548', 'بژ' => '#d8c3a5',
                    'کرم' => '#eadcc8', 'بنفش' => '#8054a1', 'یاسی' => '#b9a0d1',
                    'آبی' => '#2876b9', 'سرمه‌ای' => '#172b4d', 'سرمه ای' => '#172b4d',
                    'سبز' => '#43845b', 'زیتونی' => '#777744', 'شفاف' => '#e8ecec',
                ];
            @endphp
            <div class="variant-picker" id="product-variant-picker"
                 data-variants='@json($variantPickerData, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG)'>
                @foreach($variantGroups as $groupName => $values)
                    <fieldset class="variant-option-group" data-variant-group="{{ $groupName }}">
                        <legend>{{ $groupName }}:</legend>
                        <div class="variant-option-list">
                            @foreach($values as $value)
                                @php
                                    $isColor = mb_stripos($groupName, 'رنگ') !== false;
                                    $swatchColor = $isColor ? ($colorMap[$value] ?? null) : null;
                                @endphp
                                <button type="button"
                                        class="variant-choice {{ $swatchColor ? 'variant-choice-swatch' : '' }}"
                                        data-variant-value="{{ $value }}"
                                        @if($swatchColor) style="--variant-swatch: {{ $swatchColor }}" @endif
                                        aria-pressed="false"
                                        title="{{ $value }}">
                                    @if($swatchColor)
                                        <span class="variant-swatch-dot" aria-hidden="true"></span>
                                        <span class="variant-choice-text">{{ $value }}</span>
                                    @else
                                        {{ $value }}
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <input type="hidden" name="variant_id" id="product-variant-id" form="variant-cart-form" value="">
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
        @if($variants->isEmpty() && $productUnitManaged)
            <div class="unit-stock-breakdown">
                <strong>موجودی در شعبه‌ها</strong>
                @foreach($businessUnitAvailability as $unitStock)
                    <p>{{ $unitStock['name'] }}: <b>{{ number_format($unitStock['available']) }}</b> عدد</p>
                @endforeach
            </div>
        @elseif($variants->isNotEmpty())
            <div class="unit-stock-breakdown" id="variant-unit-stock-breakdown" hidden>
                <strong>موجودی تنوع انتخاب‌شده در شعبه‌ها</strong>
                @foreach($businessUnits as $unit)
                    <p data-unit-stock-id="{{ $unit->id }}">{{ $unit->name }}: <b>—</b></p>
                @endforeach
            </div>
        @endif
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
            const picker=document.getElementById('product-variant-picker');
            const variantInput=document.getElementById('product-variant-id');
            const form=document.getElementById('variant-cart-form');
            const addButton=document.getElementById('product-add-button');
            const buyButton=document.getElementById('product-buy-button');
            const quantity=document.getElementById('product-quantity');
            const feedback=document.getElementById('product-cart-feedback');
            const contactLink=document.getElementById('product-contact-link');
            const priceBox=document.getElementById('product-detail-price');
            const stockNote=document.getElementById('product-stock-note');
            const unitStockBreakdown=document.getElementById('variant-unit-stock-breakdown');
            const variants=picker?JSON.parse(picker.dataset.variants||'[]'):[];
            const groups=picker?[...picker.querySelectorAll('[data-variant-group]')]:[];
            const selections={};

            function matches(variant,exceptGroup=null){
                return groups.every(group=>{
                    const key=group.dataset.variantGroup;
                    return key===exceptGroup||!selections[key]||variant.attributes[key]===selections[key];
                });
            }
            function refresh(){
                if(!picker)return;
                groups.forEach(group=>{
                    const key=group.dataset.variantGroup;
                    group.querySelectorAll('.variant-choice').forEach(button=>{
                        const value=button.dataset.variantValue;
                        const possible=variants.some(variant=>variant.stock>0&&variant.attributes[key]===value&&matches(variant,key));
                        button.disabled=!possible;
                        button.classList.toggle('is-selected',selections[key]===value);
                        button.setAttribute('aria-pressed',selections[key]===value?'true':'false');
                    });
                });
                const complete=groups.every(group=>!!selections[group.dataset.variantGroup]);
                const selected=complete?variants.find(variant=>matches(variant)):null;
                if(variantInput)variantInput.value=selected?selected.id:'';
                const chosen=!!selected;
                const price=selected?selected.price:null;
                const stock=selected?Number(selected.stock||0):0;
                const compare=selected?selected.compare:null;
                const canBuy=chosen&&price!==null&&stock>0;
                priceBox.innerHTML=!chosen?'<strong class="detail-price">انتخاب گزینه‌ها</strong>':(price===null?'<strong class="detail-price">تماس بگیرید</strong>':(compare&&Number(compare)>Number(price)?'<del>'+Number(compare).toLocaleString('fa-IR')+' تومان</del> <strong class="detail-price">'+Number(price).toLocaleString('fa-IR')+' تومان</strong>':'<strong class="detail-price">'+Number(price).toLocaleString('fa-IR')+' تومان</strong>'));
                stockNote.textContent=!chosen?'ابتدا گزینه‌های موردنظر را انتخاب کنید.':(stock>0?'موجودی آزاد کل: '+stock.toLocaleString('fa-IR')+' عدد':'این ترکیب ناموجود است.');
                if(unitStockBreakdown){
                    unitStockBreakdown.hidden=!(selected&&selected.unitManaged);
                    if(selected&&selected.unitManaged){
                        unitStockBreakdown.querySelectorAll('[data-unit-stock-id]').forEach(row=>{
                            const id=row.getAttribute('data-unit-stock-id');
                            const item=(selected.unitStocks||[]).find(unit=>String(unit.id)===String(id));
                            const value=row.querySelector('b');
                            if(value)value.textContent=item?Number(item.available||0).toLocaleString('fa-IR')+' عدد':'0 عدد';
                        });
                    }
                }
                if(quantity){quantity.max=String(Math.max(1,Math.min(20,stock)));if(Number(quantity.value)>Number(quantity.max))quantity.value=quantity.max;}
                if(addButton)addButton.disabled=!canBuy;
                if(buyButton)buyButton.disabled=!canBuy;
                if(contactLink)contactLink.hidden=!(chosen&&price===null);
            }
            if(picker){
                groups.forEach(group=>group.querySelectorAll('.variant-choice').forEach(button=>{
                    button.addEventListener('click',function(){
                        const key=group.dataset.variantGroup;
                        const value=button.dataset.variantValue;
                        if(selections[key]===value)delete selections[key];else selections[key]=value;
                        // Keep only selections that still have at least one matching variant.
                        groups.forEach(other=>{
                            const otherKey=other.dataset.variantGroup;
                            if(selections[otherKey]&&!variants.some(variant=>variant.attributes[otherKey]===selections[otherKey]&&matches(variant)))delete selections[otherKey];
                        });
                        refresh();
                    });
                }));
                refresh();
            }

            if(form&&addButton){
                form.addEventListener('submit',async function(event){
                    if(event.submitter&&event.submitter.value==='buy_now')return;
                    event.preventDefault();
                    if(!variantInput||!variantInput.value){feedback.hidden=false;feedback.textContent='لطفاً ابتدا گزینه‌های محصول را انتخاب کنید.';return;}
                    const data=new FormData(form);data.set('intent','add');
                    addButton.disabled=true;if(buyButton)buyButton.disabled=true;
                    feedback.hidden=false;feedback.textContent='در حال افزودن محصول به سبد خرید…';
                    try{
                        const response=await fetch(form.action,{method:'POST',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},body:data,credentials:'same-origin'});
                        const result=await response.json();
                        if(!response.ok)throw new Error(result.message||'افزودن محصول انجام نشد.');
                        feedback.textContent=result.message;
                        const cartCount=document.querySelector('.taha-cart span');
                        if(cartCount)cartCount.textContent=Number(result.cart_count).toLocaleString('fa-IR');
                    }catch(error){feedback.textContent=error.message||'خطا در ارتباط با فروشگاه. دوباره تلاش کن.';}
                    finally{refresh();}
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
            @include('shop.partials.product-card', ['product' => $relatedProduct, 'cardClass' => 'product-card', 'categoryLabel' => $relatedProduct->category?->name ?? 'THE BEAUTY EDIT'])
        @endforeach
    </div>
</section>
@endif
@endsection
