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
        <p>عبارت جست‌وجو را تغییر بده یا همه محصولات را ببین.</p>
        <a href="{{ route('shop') }}">نمایش همه محصولات</a>
    </div>
@endforelse
