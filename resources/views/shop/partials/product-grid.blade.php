@forelse($products as $product)
    @include('shop.partials.product-card', ['product' => $product, 'cardClass' => 'product-card', 'categoryLabel' => $product->brand ?: ($product->category?->name ?? 'زیبایی'), 'secondaryLabel' => $product->category?->name])
@empty
    <div class="catalog-empty">
        <span>✧</span>
        <h3>محصولی با این مشخصات پیدا نشد</h3>
        <p>عبارت جست‌وجو را تغییر بده یا همه محصولات را ببین.</p>
        <a href="{{ route('shop') }}">نمایش همه محصولات</a>
    </div>
@endforelse
