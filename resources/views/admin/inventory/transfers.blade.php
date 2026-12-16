@extends('layouts.app')

@section('content')
<section class="admin-wrap">
    <div class="admin-top">
        <div>
            <span class="eyebrow">INTERNAL STOCK TRANSFERS</span>
            <h1>انتقال بین واحدها</h1>
            <p>واحد فعال مبدأ انتقال است. موجودی تا زمان ارسال حواله از موجودی آزاد مبدأ کنار گذاشته می‌شود.</p>
        </div>
        <span class="badge badge-success">مبدأ: {{ $unit->name }}</span>
    </div>

    <div class="admin-panel">
        <h2>ایجاد حواله انتقال داخلی</h2>
        <form method="POST" action="{{ route('admin.transfers.store') }}" class="admin-form">
            @csrf
            <label>واحد مقصد
                <select name="destination_business_unit_id" required>
                    <option value="">انتخاب واحد مقصد</option>
                    @foreach($destinations as $destination)
                        <option value="{{ $destination->id }}" @selected((string)old('destination_business_unit_id')===(string)$destination->id)>{{ $destination->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>محصول
                <select name="product_id" id="transfer-product" required>
                    <option value="">انتخاب محصول</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" @selected((string)old('product_id')===(string)$product->id)>{{ $product->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>تنوع (در صورت وجود)
                <select name="product_variant_id" id="transfer-variant">
                    <option value="">بدون تنوع</option>
                    @foreach($products as $product)
                        @foreach($product->variants as $variant)
                            <option value="{{ $variant->id }}" data-product-id="{{ $product->id }}" @selected((string)old('product_variant_id')===(string)$variant->id)>{{ $product->name }} — {{ $variant->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </label>
            <label>تعداد
                <input type="number" name="quantity" min="1" max="1000000" value="{{ old('quantity', 1) }}" required>
            </label>
            <label>توضیحات
                <input type="text" name="note" maxlength="500" value="{{ old('note') }}" placeholder="مثلاً تأمین موجودی شعبه">
            </label>
            <button class="button button-dark" type="submit">ایجاد حواله</button>
        </form>
        <p class="muted">حواله پس از ثبت، موجودی آزاد مبدأ را کاهش می‌دهد. موجودی فیزیکی مبدأ هنگام ثبت ارسال کسر و هنگام دریافت به موجودی مقصد اضافه می‌شود.</p>
    </div>

    <div class="admin-panel">
        <h2>حواله‌های مرتبط با {{ $unit->name }}</h2>
        @forelse($transfers as $transfer)
            <article class="unit-stock-product">
                <div class="unit-stock-product-head">
                    <div>
                        <strong>{{ $transfer->transfer_number }}</strong>
                        <small>{{ $transfer->source?->name }} ← {{ $transfer->destination?->name }}</small>
                        @if($transfer->order)
                            <small>سفارش مرتبط: {{ $transfer->order->order_number }}</small>
                        @else
                            <small>انتقال داخلی دستی</small>
                        @endif
                    </div>
                    <span class="badge {{ $transfer->status === 'received' ? 'badge-success' : 'badge-warning' }}">
                        {{ ['pending'=>'در انتظار ارسال','in_transit'=>'در مسیر','received'=>'دریافت‌شده','cancelled'=>'لغوشده'][$transfer->status] ?? $transfer->status }}
                    </span>
                </div>
                @foreach($transfer->items as $item)
                    <p>{{ $item->product?->name }}{{ $item->variant ? ' — '.$item->variant->name : '' }} × {{ number_format($item->quantity) }}</p>
                @endforeach
                @if((int)session('active_business_unit_id') === (int)$transfer->source_business_unit_id && $transfer->status === 'pending' && !$transfer->order_id)
                    <form method="POST" action="{{ route('admin.transfers.cancel', $transfer) }}" style="display:inline" onsubmit="return confirm('این حواله لغو شود و موجودی آن آزاد گردد؟')">
                        @csrf
                        <button class="button button-outline" type="submit">لغو حواله</button>
                    </form>
                @endif
                @if((int)session('active_business_unit_id') === (int)$transfer->source_business_unit_id && $transfer->status === 'pending')
                    <form method="POST" action="{{ route('admin.transfers.dispatch', $transfer) }}">
                        @csrf
                        <button class="button button-dark" type="submit">ثبت ارسال از {{ $transfer->source?->name }}</button>
                    </form>
                @elseif((int)session('active_business_unit_id') === (int)$transfer->destination_business_unit_id && $transfer->status === 'in_transit')
                    <form method="POST" action="{{ route('admin.transfers.receive', $transfer) }}">
                        @csrf
                        <button class="button button-dark" type="submit">ثبت دریافت در {{ $transfer->destination?->name }}</button>
                    </form>
                @endif
            </article>
            @if(!$loop->last)<hr>@endif
        @empty
            <p>حواله‌ای برای این واحد ثبت نشده است.</p>
        @endforelse
        <div class="pagination-wrap">{{ $transfers->links() }}</div>
    </div>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const product = document.getElementById('transfer-product');
    const variant = document.getElementById('transfer-variant');
    if (!product || !variant) return;
    const refresh = () => {
        Array.from(variant.options).forEach(option => {
            if (!option.value) return;
            option.hidden = option.dataset.productId !== product.value;
            if (option.hidden && option.selected) variant.value = '';
        });
    };
    product.addEventListener('change', refresh);
    refresh();
});
</script>
@endsection
