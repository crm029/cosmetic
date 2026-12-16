@extends('layouts.app')

@section('content')
<section class="admin-wrap">
    <div class="admin-top">
        <div>
            <span class="eyebrow">UNIT INVENTORY</span>
            <h1>موجودی واحد: {{ $unit->name }}</h1>
            <p>موجودی هر واحد مستقل است. رزرو سفارش‌ها از موجودی آزاد همین واحد کم می‌شود.</p>
        </div>
        <a class="text-link" href="{{ route('admin.business-units.index') }}">مدیریت واحدها ←</a>
    </div>

    <div class="admin-panel">
        <form method="GET" class="admin-form">
            <label>جست‌وجوی محصول
                <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="نام یا SKU">
            </label>
            <button class="button button-dark" type="submit">جست‌وجو</button>
            <a class="text-link" href="{{ route('admin.unit-inventory') }}">پاک‌کردن</a>
        </form>
    </div>

    <div class="admin-panel">
        @forelse($products as $product)
            <article class="unit-stock-product">
                <div class="unit-stock-product-head">
                    <div>
                        <strong>{{ $product->name }}</strong>
                        <small>SKU: {{ $product->sku ?: 'ثبت نشده' }}</small>
                    </div>
                    @if(!$product->is_unit_managed)
                        <span class="badge badge-warning">موجودی قدیمی</span>
                    @else
                        <span class="badge badge-success">مدیریت واحدی</span>
                    @endif
                </div>

                @if(!$product->is_unit_managed)
                    <p class="muted">موجودی فعلی سراسری: {{ $product->variants->isNotEmpty() ? 'تنوع‌ها' : number_format($product->stock) }}</p>
                    @if($product->variants->isNotEmpty())
                        <div class="unit-stock-variant-list">
                            @foreach($product->variants as $variant)
                                <div>{{ $variant->name }} — موجودی قدیمی: {{ number_format($variant->stock) }}</div>
                            @endforeach
                        </div>
                    @endif
                    <form method="POST" action="{{ route('admin.unit-inventory.initialize', $product) }}" onsubmit="return confirm('موجودی قدیمی این محصول به واحد فعال منتقل و موجودی سراسری آن صفر شود؟')">
                        @csrf
                        <button class="button button-outline" type="submit">انتقال موجودی قدیمی به {{ $unit->name }}</button>
                    </form>
                @else
                    @if($product->variants->isNotEmpty())
                        @if($product->variants->contains(fn ($variant) => !$variant->is_unit_managed))
                            <form method="POST" action="{{ route('admin.unit-inventory.initialize', $product) }}" onsubmit="return confirm('موجودی قدیمی تنوع‌های منتقل‌نشده به واحد فعال منتقل شود؟')">
                                @csrf
                                <button class="button button-outline" type="submit">انتقال تنوع‌های قدیمی به {{ $unit->name }}</button>
                            </form>
                        @endif
                        @foreach($product->variants as $variant)
                            <div class="unit-stock-row">
                                <div>
                                    <strong>{{ $variant->name }}</strong>
                                    @if($variant->is_unit_managed)
                                        <small>موجودی فیزیکی: {{ number_format($variant->unit_stock?->quantity ?? 0) }} | آزاد: {{ number_format($variant->unit_available) }}</small>
                                    @else
                                        <small>موجودی قدیمی منتقل‌نشده: {{ number_format($variant->stock) }}</small>
                                    @endif
                                </div>
                                <form method="POST" action="{{ route('admin.unit-inventory.adjust', $product) }}" class="unit-stock-adjust-form">
                                    @csrf
                                    <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                                    <select name="direction" aria-label="جهت اصلاح">
                                        <option value="add">افزایش</option>
                                        <option value="remove">کاهش</option>
                                    </select>
                                    <input type="number" name="quantity" min="1" max="1000000" required placeholder="تعداد">
                                    <input type="text" name="note" required minlength="3" maxlength="500" placeholder="توضیح عملیات">
                                    <button class="button button-dark" type="submit">ثبت</button>
                                </form>
                            </div>
                        @endforeach
                    @else
                        <div class="unit-stock-row">
                            <div>
                                <strong>موجودی این واحد</strong>
                                <small>فیزیکی: {{ number_format($product->unit_stock?->quantity ?? 0) }} | آزاد: {{ number_format($product->unit_available) }}</small>
                            </div>
                            <form method="POST" action="{{ route('admin.unit-inventory.adjust', $product) }}" class="unit-stock-adjust-form">
                                @csrf
                                <select name="direction" aria-label="جهت اصلاح">
                                    <option value="add">افزایش</option>
                                    <option value="remove">کاهش</option>
                                </select>
                                <input type="number" name="quantity" min="1" max="1000000" required placeholder="تعداد">
                                <input type="text" name="note" required minlength="3" maxlength="500" placeholder="توضیح عملیات">
                                <button class="button button-dark" type="submit">ثبت</button>
                            </form>
                        </div>
                    @endif
                @endif
            </article>
            @if(!$loop->last)<hr>@endif
        @empty
            <p>محصولی برای نمایش پیدا نشد.</p>
        @endforelse
        <div class="pagination-wrap">{{ $products->links() }}</div>
    </div>
</section>
@endsection
