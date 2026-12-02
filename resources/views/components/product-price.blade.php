<div class="product-price-line">
    @php($startingPrice = $product->variants->where('is_active', true)->whereNotNull('price')->min('price'))
    @if($product->price !== null)
        @if($product->compare_price && $product->compare_price > $product->price)
            <del>{{ number_format($product->compare_price) }}</del>
            <span class="sale-badge">پیشنهاد ویژه</span>
        @endif
        <strong>{{ number_format($product->price) }} <small>تومان</small></strong>
    @elseif($startingPrice !== null)
        <strong><small>شروع از</small> {{ number_format($startingPrice) }} <small>تومان</small></strong>
    @else
        <strong>تماس بگیرید</strong>
    @endif
    @if(($product->stock ?? 0) < 1 && !$product->variants->where('is_active', true)->where('stock','>',0)->count())
        <span class="stock-badge">ناموجود</span>
    @endif
</div>