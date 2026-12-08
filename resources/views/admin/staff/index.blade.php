@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top"><div><span class="eyebrow">STAFF ACCESS CONTROL</span><h1>کاربران و دسترسی‌ها</h1><p>اختصاص نقش، فعال‌سازی حساب عملیاتی و اتصال شناسه عددی بله</p></div><a class="text-link" href="{{ route('admin.settings') }}">بازگشت به تنظیمات ←</a></div>
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="admin-panel">
  <div style="padding:16px 16px 0">
   <input id="staff-search" type="search" value="{{ request('q') }}" placeholder="جست‌وجو بر اساس نام، نام خانوادگی یا شماره موبایل..." autocomplete="off" style="width:100%;max-width:520px">
   <small id="staff-search-status" aria-live="polite">با تایپ، فهرست به‌صورت زنده فیلتر می‌شود.</small>
  </div>
  <div class="admin-table" id="staff-results">
   @include('admin.staff.rows')
  </div>
  <div class="pagination-wrap" id="staff-pagination">@include('admin.staff.pagination')</div>
 </div>
 <p class="settings-hint">برای اتصال بات، شناسه عددی کاربر بله را در حساب مربوط ثبت کن. ربات فقط به کاربران فعال و دارای نقش، مطابق مجوزهای همان نقش، پاسخ می‌دهد.</p>
</section>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('staff-search');
    const results = document.getElementById('staff-results');
    const pagination = document.getElementById('staff-pagination');
    const status = document.getElementById('staff-search-status');
    if (!input || !results || !pagination) return;

    let timer;
    let controller;

    const loadResults = async (url = null) => {
        if (controller) controller.abort();
        controller = new AbortController();
        const target = new URL(url || @json(route('admin.staff.search')), window.location.origin);
        if (!url) {
            const query = input.value.trim();
            if (query) target.searchParams.set('q', query);
            else target.searchParams.delete('q');
        }
        status.textContent = 'در حال جست‌وجو...';
        try {
            const response = await fetch(target, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal
            });
            if (!response.ok) throw new Error('Search failed');
            const data = await response.json();
            results.innerHTML = data.html;
            pagination.innerHTML = data.pagination;
            status.textContent = input.value.trim() ? 'نتایج جست‌وجو' : 'نمایش همه کاربران';
            window.history.replaceState({}, '', target.search ? target.search : window.location.pathname);
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = 'جست‌وجو انجام نشد؛ دوباره تلاش کن.';
        }
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => loadResults(), 250);
    });

    pagination.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link) return;
        event.preventDefault();
        loadResults(link.href);
    });
});
</script>
@endsection
