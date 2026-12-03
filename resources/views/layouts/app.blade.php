<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
 <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
 <title>{{ $seoTitle ?? $storeSettings->store_name }}</title>
 <meta name="description" content="{{ $seoDescription ?? 'فروشگاه تخصصی محصولات زیبایی و مراقبت پوست و مو.' }}">
 <meta name="robots" content="{{ $noIndex ? 'noindex,nofollow' : 'index,follow' }}"><link rel="canonical" href="{{ $canonicalUrl }}">
 <meta name="theme-color" content="#29251f"><meta property="og:type" content="{{ isset($product) ? 'product' : 'website' }}"><meta property="og:url" content="{{ $canonicalUrl }}"><meta property="og:title" content="{{ $seoTitle ?? $storeSettings->store_name }}"><meta property="og:description" content="{{ $seoDescription ?? 'فروشگاه تخصصی محصولات زیبایی.' }}">
 @if($socialImage)<meta property="og:image" content="{{ $socialImage }}">@endif
 <meta name="twitter:card" content="{{ $socialImage ? 'summary_large_image' : 'summary' }}"><meta name="twitter:title" content="{{ $seoTitle ?? $storeSettings->store_name }}"><meta name="twitter:description" content="{{ $seoDescription ?? 'فروشگاه تخصصی محصولات زیبایی.' }}">
 <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
 <link rel="stylesheet" href="{{ asset('assets/css/store.css') }}">
 <link rel="stylesheet" href="{{ asset('assets/css/theme-palettes.css') }}">@stack('head')
 <script nonce="{{ request()->attributes->get('csp_nonce') }}" type="importmap">{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.180.0/build/three.module.js","three/addons/":"https://cdn.jsdelivr.net/npm/three@0.180.0/examples/jsm/"}}</script>
</head>
<body class="{{ request()->is('admin*') ? 'admin-shell' : 'storefront' }}" style="--ink: {{ $storeSettings->ink_color }}; --clay: {{ $storeSettings->accent_color }};">
@if(!request()->is('admin*'))
 <div class="taha-announcement">{{ $storeSettings->tagline ?: 'زیبایی، فراتر از انتظار' }} <span>✦</span> تجربه‌ای تازه در دنیای زیبایی</div>
 <header class="taha-header">
  <a class="taha-brand" href="{{ route('home') }}">
   @if($storeSettings->logo_path)<img src="{{ asset('storage/'.$storeSettings->logo_path) }}" alt="{{ $storeSettings->store_name }}">@else<span class="taha-brand-mark">T</span>@endif
   <span><b>TAHA <i>COSMETIC</i></b><small>THE BEAUTY EXPERIENCE</small></span>
  </a>
  <nav class="taha-nav" aria-label="منوی اصلی"><a href="{{ route('home') }}">خانه</a><a href="{{ route('shop') }}">فروشگاه</a><a href="{{ route('about') }}">درباره ما</a><a href="{{ route('faq') }}">سؤالات متداول</a><a href="{{ route('contact.index') }}">تماس با ما</a></nav>
  <form class="taha-search" action="{{ route('shop') }}" method="GET"><input type="search" name="q" value="{{ request('q') }}" placeholder="جست‌وجوی محصولات..." aria-label="جست‌وجوی محصولات"><button type="submit" aria-label="جستجو">⌕</button></form>
  <div class="taha-actions">
   <div class="taha-palettes" aria-label="انتخاب تم رنگی"><button type="button" data-theme="champagne" aria-label="شامپاینی" title="Champagne"></button><button type="button" data-theme="burgundy" aria-label="زرشکی" title="Burgundy"></button><button type="button" data-theme="botanical" aria-label="سبز گیاهی" title="Botanical"></button><button type="button" data-theme="pearl" aria-label="مرواریدی" title="Pearl"></button><button type="button" data-theme="soft-neutral" aria-label="پاستیلی خنثی" title="Soft Neutral Pastel"></button><button type="button" data-theme="blush-lilac" aria-label="صورتی و یاسی" title="Blush & Lilac"></button><button type="button" data-theme="pomegranate" aria-label="گل اناری" title="Persian Pomegranate"></button></div>
   <time class="tehran-clock" id="tehran-clock" aria-label="تاریخ و ساعت تهران" dir="ltr">----</time>
   <a class="taha-account" href="{{ auth()->check()&&!auth()->user()->is_admin?route('account.index'):route('customer.login') }}">ورود</a>
   <a class="taha-cart" href="{{ route('cart.index') }}">سبد خرید <span>{{ array_sum(session('cart',[])) }}</span></a>
  </div>
 </header>
@else
 <div class="announcement">{{ $storeSettings->tagline ?: 'زیبایی، از جزئیات آغاز می‌شود' }} <span>✦</span> پنل مدیریت فروشگاه</div>
 <header class="site-header">
  <a class="brand" href="{{ route('home') }}">@if($storeSettings->logo_path)<img class="brand-logo" src="{{ asset('storage/'.$storeSettings->logo_path) }}" alt="{{ $storeSettings->store_name }}">@else<span class="brand-mark">T</span>@endif<span>{{ $storeSettings->store_name }}<small>ADMINISTRATION</small></span></a>
  <nav class="main-nav"><a href="{{ route('home') }}">مشاهده سایت</a><a href="{{ route('admin.dashboard') }}">داشبورد</a></nav>
  <div class="header-actions"><a href="{{ route('admin.dashboard') }}">پنل مدیریت</a></div>
 </header>
@endif
@if(session('success'))<div class="global-notice">{{ session('success') }}</div>@endif
<main>
@if(request()->is('admin*') && auth()->check() && auth()->user()->is_admin)
 <div class="admin-layout">
  <aside class="admin-sidebar" aria-label="منوی مدیریت">
   <div class="admin-sidebar-brand"><span class="admin-sidebar-mark">T</span><div><b>TAHA COSMETIC</b><small>CONTROL PANEL</small></div></div>
   <div class="admin-sidebar-label">مدیریت فروشگاه</div>
   <a class="admin-side-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span>▦</span> نمای کلی</a>
   <a class="admin-side-link {{ request()->routeIs('admin.orders*') ? 'active' : '' }}" href="{{ route('admin.orders') }}"><span>▤</span> سفارش‌ها <i>{{ \App\Models\Order::where('status','processing')->where('payment_status','paid')->count() }}</i></a>
   <a class="admin-side-link {{ request()->routeIs('admin.products*') ? 'active' : '' }}" href="{{ route('admin.products') }}"><span>◇</span> محصولات</a>
   <a class="admin-side-link {{ request()->routeIs('admin.categories*') ? 'active' : '' }}" href="{{ route('admin.categories') }}"><span>▧</span> دسته‌بندی‌ها</a>
   <a class="admin-side-link {{ request()->routeIs('admin.customers*') ? 'active' : '' }}" href="{{ route('admin.customers') }}"><span>♙</span> مشتریان</a>
   <a class="admin-side-link {{ request()->routeIs('admin.reports') ? 'active' : '' }}" href="{{ route('admin.reports') }}"><span>▥</span> گزارش فروش</a>
   <a class="admin-side-link {{ request()->routeIs('admin.coupons*') ? 'active' : '' }}" href="{{ route('admin.coupons') }}"><span>％</span> کدهای تخفیف</a>
   <a class="admin-side-link {{ request()->routeIs('admin.reviews*') ? 'active' : '' }}" href="{{ route('admin.reviews') }}"><span>☆</span> نظرات محصولات</a>
   <a class="admin-side-link {{ request()->routeIs('admin.messages*') ? 'active' : '' }}" href="{{ route('admin.messages') }}"><span>✉</span> پیام‌ها</a>
   <a class="admin-side-link {{ request()->routeIs('admin.settings*') ? 'active' : '' }}" href="{{ route('admin.settings') }}"><span>⚙</span> تنظیمات</a>
   <div class="admin-sidebar-bottom"><a href="{{ route('home') }}" target="_blank" rel="noopener">مشاهده فروشگاه ↗</a><form method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit">خروج امن از حساب</button></form></div>
  </aside>
  <div class="admin-main-content">@yield('content')</div>
 </div>
@else
 @yield('content')
@endif
</main>
@if(!request()->is('admin*'))
 <footer class="taha-footer">
  <div class="taha-footer-main">
   <div class="taha-footer-brand"><a href="{{ route('home') }}">TAHA <span>COSMETIC</span></a><p>{{ $storeSettings->tagline ?: 'زیبایی، فراتر از انتظار' }}</p></div>
   <div><h3>راهنمای خرید</h3><a href="{{ route('shop') }}">فروشگاه</a><a href="{{ route('about') }}">درباره ما</a><a href="{{ route('faq') }}">پرسش‌های متداول</a><a href="{{ route('terms') }}">قوانین خرید</a><a href="{{ route('privacy') }}">حریم خصوصی</a></div>
   <div><h3>همراه شما</h3><a href="{{ route('contact.index') }}">تماس با ما</a><a href="{{ route('orders.track') }}">پیگیری سفارش</a>@if($storeSettings->support_mobile)<a href="tel:{{ $storeSettings->support_mobile }}">{{ $storeSettings->support_mobile }}</a>@endif @if($storeSettings->support_email)<a href="mailto:{{ $storeSettings->support_email }}">{{ $storeSettings->support_email }}</a>@endif @if($storeSettings->address)<p>{{ $storeSettings->address }}</p>@endif</div>
  </div><div class="taha-footer-bottom"><span>© {{ date('Y') }} {{ $storeSettings->store_name }} — تمامی حقوق محفوظ است.</span><span>TAHA COSMETIC · BEAUTY & CARE</span></div>
 </footer>
@else
 <footer id="footer" class="site-footer"><div><a class="brand footer-brand" href="{{ route('home') }}"><span class="brand-mark">T</span><span>{{ $storeSettings->store_name }}<small>THE BEAUTY EDIT</small></span></a><p>انتخاب‌هایی برای مراقبت بهتر، هر روز.</p></div><div><strong>راهنمای خرید</strong><a href="{{ route('shop') }}">فروشگاه</a><a href="{{ route('about') }}">درباره ما</a><a href="{{ route('faq') }}">پرسش‌های متداول</a><a href="{{ route('terms') }}">قوانین خرید</a></div><div><strong>همراه شما</strong><a href="{{ route('contact.index') }}">تماس با ما</a></div><small class="copyright">© {{ date('Y') }} {{ $storeSettings->store_name }} — تمامی حقوق محفوظ است.</small></footer>
@endif
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/gsap.min.js" defer></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" type="module" src="{{ asset('assets/js/store.js') }}"></script>
@if(!request()->is('admin*'))
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('assets/js/theme-switcher.js') }}" defer></script>
@endif
</body></html>