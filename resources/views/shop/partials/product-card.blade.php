@php
    $cardClass = $cardClass ?? 'product-card';
    $categoryLabel = $categoryLabel ?? ($product->category?->name ?? 'THE BEAUTY EDIT');
    $secondaryLabel = $secondaryLabel ?? $product->brand;
    $secondaryLabel = $secondaryLabel && $secondaryLabel !== $categoryLabel ? $secondaryLabel : null;
    $showDescription = $showDescription ?? false;
    $showFeaturedTag = $showFeaturedTag ?? false;
    $activeVariants = $product->variants->where('is_active', true)->values();
    $variantPayload = $activeVariants->map(fn ($variant) => [
        'id' => (int) $variant->id,
        'name' => (string) $variant->name,
        'price' => $variant->price,
        'stock' => (int) ($variant->available_stock ?? $variant->stock),
    ])->values();
    $hasVariants = $activeVariants->isNotEmpty();
    $canAddToCart = $hasVariants
        ? $activeVariants->contains(fn ($variant) => $variant->price !== null && (int) $variant->stock > 0)
        : ($product->price !== null && (int) ($product->available_stock ?? $product->stock) > 0);
@endphp
<article class="{{ $cardClass }} product-card-item" data-product-card>
    <div class="{{ $cardClass === 'taha-product-card' ? 'taha-product-image' : 'product-image' }}">
        <a class="product-card-image-link" href="{{ route('products.show', $product) }}" aria-label="مشاهده {{ $product->name }}">
            @if($product->image)
                <img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->image_alt ?: $product->name }}" loading="lazy">
            @else
                <div class="{{ $cardClass === 'taha-product-card' ? 'taha-product-placeholder' : 'product-placeholder' }}"><span></span></div>
            @endif
        </a>
        @if($showFeaturedTag && $product->is_featured)
            <b class="taha-product-tag">منتخب طاها</b>
        @endif
        @if(!$canAddToCart)
            <b class="{{ $cardClass === 'taha-product-card' ? 'taha-stock-tag' : 'product-tag' }}">ناموجود</b>
        @endif
    </div>

    <div class="product-meta taha-product-meta">
        <span>{{ $categoryLabel }}</span>
        @if($secondaryLabel)<span>{{ $secondaryLabel }}</span>@endif
    </div>

    <h3><a href="{{ route('products.show', $product) }}">{{ $product->name }}</a></h3>

    @if($showDescription && $product->short_description)
        <p>{{ \Illuminate\Support\Str::limit($product->short_description, 78) }}</p>
    @endif

    @include('components.product-price', ['product' => $product])

    <div class="product-card-actions">
        <a class="product-card-view" href="{{ route('products.show', $product) }}">مشاهده محصول <span aria-hidden="true">←</span></a>
        <button
            class="product-card-cart"
            type="button"
            data-cart-open
            data-cart-url="{{ route('cart.add', $product) }}"
            data-cart-name="{{ $product->name }}"
            data-cart-stock="{{ (int) ($product->available_stock ?? $product->stock) }}"
            data-cart-has-variants="{{ $hasVariants ? '1' : '0' }}"
            data-cart-variants="{{ $variantPayload->toJson(JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}"
            aria-label="افزودن {{ $product->name }} به سبد خرید"
            title="افزودن به سبد خرید"
            @disabled(!$canAddToCart)
        >
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M3 3h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 8H6" />
                <circle cx="10" cy="20" r="1.3" />
                <circle cx="18" cy="20" r="1.3" />
            </svg>
        </button>
    </div>

    <p class="product-card-feedback" data-cart-feedback role="status" aria-live="polite" hidden></p>
</article>
