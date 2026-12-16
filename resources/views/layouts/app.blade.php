<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
 <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
 <title>{{ $seoTitle ?? $storeSettings->store_name }}</title>
 <meta name="description" content="{{ $seoDescription ?? 'فروشگاه تخصصی محصولات زیبایی و مراقبت پوست و مو.' }}">
 <meta name="robots" content="{{ $noIndex ? 'noindex,nofollow' : 'index,follow' }}"><link rel="canonical" href="{{ $canonicalUrl }}">
 <meta name="theme-color" content="#29251f"><meta name="csrf-token" content="{{ csrf_token() }}"><meta property="og:type" content="{{ isset($product) ? 'product' : 'website' }}"><meta property="og:url" content="{{ $canonicalUrl }}"><meta property="og:title" content="{{ $seoTitle ?? $storeSettings->store_name }}"><meta property="og:description" content="{{ $seoDescription ?? 'فروشگاه تخصصی محصولات زیبایی.' }}">
 @if($socialImage)<meta property="og:image" content="{{ $socialImage }}">@endif
 <meta name="twitter:card" content="{{ $socialImage ? 'summary_large_image' : 'summary' }}"><meta name="twitter:title" content="{{ $seoTitle ?? $storeSettings->store_name }}"><meta name="twitter:description" content="{{ $seoDescription ?? 'فروشگاه تخصصی محصولات زیبایی.' }}">
 <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
 <link rel="stylesheet" href="{{ asset('assets/css/store.css') }}">@stack('head')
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
   <a class="taha-account" href="{{ auth()->check() ? (auth()->user()->isStaffAccount() ? route('admin.login') : route('account.index')) : route('customer.register') }}"><span class="account-desktop-label">{{ auth()->check() ? (auth()->user()->isStaffAccount() ? 'پنل کارکنان' : 'حساب من') : 'ثبت‌نام / ورود' }}</span><span class="account-mobile-label">{{ auth()->check() ? (auth()->user()->isStaffAccount() ? 'پنل' : 'پروفایل') : 'ثبت‌نام' }}</span></a>
   <a class="taha-cart" href="{{ route('cart.index') }}">سبد خرید <span>{{ array_sum(session('cart',[])) }}</span></a>
  </div>
 </header>
@else
 <div class="announcement">{{ $storeSettings->tagline ?: 'زیبایی، از جزئیات آغاز می‌شود' }} <span>✦</span> پنل مدیریت فروشگاه</div>
 <header class="site-header">
  <a class="brand" href="{{ route('home') }}">@if($storeSettings->logo_path)<img class="brand-logo" src="{{ asset('storage/'.$storeSettings->logo_path) }}" alt="{{ $storeSettings->store_name }}">@else<span class="brand-mark">T</span>@endif<span>{{ $storeSettings->store_name }}<small>ADMINISTRATION</small></span></a>
  <nav class="main-nav"><a href="{{ route('home') }}">مشاهده سایت</a><a href="{{ route('admin.dashboard') }}">ورود به پنل کارکنان</a></nav>
  <div class="header-actions"><a href="{{ route('admin.profile') }}">پروفایل و امنیت حساب</a><a href="{{ route('admin.dashboard') }}">پنل کارکنان</a></div>
 </header>
@endif
@if(session('success'))<div class="global-notice">{{ session('success') }}</div>@endif
<main>
@if(request()->is('admin*') && auth()->check() && (auth()->user()->is_admin || auth()->user()->is_super_admin || auth()->user()->roles()->exists()))
 <div class="admin-layout">
  <aside class="admin-sidebar" aria-label="منوی مدیریت">
   <div class="admin-sidebar-brand"><span class="admin-sidebar-mark">T</span><div><b>TAHA COSMETIC</b><small>CONTROL PANEL</small></div></div>
   <div class="admin-sidebar-label">مدیریت فروشگاه</div>
   @php
    $availableBusinessUnits = auth()->user()->is_super_admin
     ? \App\Models\BusinessUnit::where('is_active', true)->orderBy('name')->get()
     : auth()->user()->businessUnits()->where('business_units.is_active', true)->orderBy('business_units.name')->get();
   @endphp
   @if($availableBusinessUnits->isNotEmpty())
    <div class="admin-sidebar-label">واحد فعال</div>
    @foreach($availableBusinessUnits as $businessUnit)
     <form method="POST" action="{{ route('admin.business-units.select', $businessUnit) }}">
      @csrf
      <button type="submit" class="admin-side-link" style="width:100%;border:0;text-align:right;cursor:pointer;{{ (int) session('active_business_unit_id') === $businessUnit->id ? 'background:var(--surface-2,rgba(255,255,255,.12));font-weight:700' : '' }}">
       <span>▦</span> {{ $businessUnit->name }} @if((int) session('active_business_unit_id') === $businessUnit->id) ✓ @endif
      </button>
     </form>
    @endforeach
   @endif
   @if(auth()->user()->hasPermission('reports.view'))<a class="admin-side-link {{ request()->routeIs('admin.overview') ? 'active' : '' }}" href="{{ route('admin.overview') }}"><span>▦</span> نمای کلی</a>@else<a class="admin-side-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span>▦</span> صفحه اصلی پنل</a>@endif
   @if(auth()->user()->hasPermission('orders.view'))<a class="admin-side-link {{ request()->routeIs('admin.orders*') ? 'active' : '' }}" href="{{ route('admin.orders') }}"><span>▤</span> سفارش‌ها <i>{{ \App\Models\Order::where('status','processing')->where('payment_status','paid')->count() }}</i></a>@endif
   @if(auth()->user()->hasPermission('catalog.view'))<a class="admin-side-link {{ request()->routeIs('admin.products*') ? 'active' : '' }}" href="{{ route('admin.products') }}"><span>◇</span> محصولات</a>@endif
   @if(auth()->user()->hasPermission('categories.view'))<a class="admin-side-link {{ request()->routeIs('admin.categories*') ? 'active' : '' }}" href="{{ route('admin.categories') }}"><span>▧</span> دسته‌بندی‌ها</a>@endif
   @if(auth()->user()->hasPermission('orders.view'))<a class="admin-side-link {{ request()->routeIs('admin.customers*') ? 'active' : '' }}" href="{{ route('admin.customers') }}"><span>♙</span> مشتریان</a>@endif
   @if(auth()->user()->hasPermission('reports.view'))<a class="admin-side-link {{ request()->routeIs('admin.reports') ? 'active' : '' }}" href="{{ route('admin.reports') }}"><span>▥</span> گزارش فروش</a>@endif
   @if(auth()->user()->hasPermission('inventory.view'))<a class="admin-side-link {{ request()->routeIs('admin.reports.inventory') ? 'active' : '' }}" href="{{ route('admin.reports.inventory') }}"><span>▤</span> گزارش تغییرات موجودی</a>@endif
   @if(auth()->user()->hasPermission('inventory.view'))<a class="admin-side-link {{ request()->routeIs('admin.unit-inventory*') ? 'active' : '' }}" href="{{ route('admin.unit-inventory') }}"><span>▥</span> موجودی واحد فعال</a>@endif
   @if(auth()->user()->hasPermission('inventory.view'))<a class="admin-side-link {{ request()->routeIs('admin.transfers.*') ? 'active' : '' }}" href="{{ route('admin.transfers.index') }}"><span>⇄</span> انتقال بین واحدها</a>@endif
   @if(auth()->user()->hasPermission('settings.manage'))<a class="admin-side-link {{ request()->routeIs('admin.coupons*') ? 'active' : '' }}" href="{{ route('admin.coupons') }}"><span>％</span> کدهای تخفیف</a>@endif
   @if(auth()->user()->hasPermission('reviews.manage'))<a class="admin-side-link {{ request()->routeIs('admin.reviews*') ? 'active' : '' }}" href="{{ route('admin.reviews') }}"><span>☆</span> نظرات محصولات</a>@endif
   @if(auth()->user()->hasPermission('support.manage'))<a class="admin-side-link {{ request()->routeIs('admin.bale.support*') ? 'active' : '' }}" href="{{ route('admin.bale.support') }}"><span>💬</span> صندوق پشتیبانی</a>@endif
   @if(auth()->user()->hasPermission('reports.view'))<a class="admin-side-link {{ request()->routeIs('admin.messages*') ? 'active' : '' }}" href="{{ route('admin.messages') }}"><span>✉</span> پیام‌ها</a>@endif
   @if(auth()->user()->hasPermission('settings.manage'))<a class="admin-side-link {{ request()->routeIs('admin.settings*') ? 'active' : '' }}" href="{{ route('admin.settings') }}"><span>⚙</span> تنظیمات</a>@endif
   @if(auth()->user()->hasPermission('sales.create'))<a class="admin-side-link {{ request()->routeIs('admin.pos*') ? 'active' : '' }}" href="{{ route('admin.pos') }}"><span>▣</span> فروش حضوری</a>@endif
   @if(auth()->user()->hasPermission('users.manage'))<a class="admin-side-link {{ request()->routeIs('admin.staff*') ? 'active' : '' }}" href="{{ route('admin.staff') }}"><span>♙</span> کاربران و دسترسی‌ها</a>@endif
   @if(auth()->user()->hasPermission('users.manage'))<a class="admin-side-link {{ request()->routeIs('admin.business-units*') ? 'active' : '' }}" href="{{ route('admin.business-units.index') }}"><span>▦</span> واحدهای تجاری</a>@endif
   <div class="admin-sidebar-bottom"><a href="{{ route('admin.profile') }}">پروفایل و تغییر رمز</a><a href="{{ route('home') }}" target="_blank" rel="noopener">مشاهده فروشگاه ↗</a><form method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit">خروج امن از حساب</button></form></div>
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
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(()=>{const root=document.documentElement;const themes={champagne:{bg:'#29251f',surface:'#383027',surface2:'#453a30',text:'#f7f2e9',muted:'#c5b7a4',accent:'#b99a70',accent2:'#e8d7bd',line:'#ffffff22',glow:'#b99a7030'},burgundy:{bg:'#171216',surface:'#301a25',surface2:'#452532',text:'#f3e7e8',muted:'#c9aeb7',accent:'#a94b65',accent2:'#e8d7d2',line:'#ffffff22',glow:'#8e344a45'},botanical:{bg:'#20271f',surface:'#303a30',surface2:'#414b3d',text:'#f2efe6',muted:'#c4c8b8',accent:'#89977a',accent2:'#d9d6c5',line:'#ffffff22',glow:'#89977a40'},pearl:{bg:'#171620',surface:'#302e3c',surface2:'#403d4c',text:'#f1eff8',muted:'#c5c2d2',accent:'#b9b2d1',accent2:'#e9e6f2',line:'#ffffff25',glow:'#b9b2d140'},'soft-neutral':{bg:'#E8DFD3',surface:'#F0E9E1',surface2:'#DCD0C2',text:'#40372F',muted:'#75685D',accent:'#A77F55',accent2:'#76583E',line:'#40372F30',glow:'#A77F5528'},'blush-lilac':{bg:'#E5D9E0',surface:'#EEE5EB',surface2:'#D8C8D2',text:'#40353F',muted:'#756775',accent:'#AD8298',accent2:'#805E75',line:'#40353F30',glow:'#AD829830'},'pomegranate':{bg:'#F4EDE5',surface:'#FFFAF5',surface2:'#E9DED2',text:'#40332D',muted:'#796B61',accent:'#7B263D',accent2:'#C9A45C',line:'#40332D2A',glow:'#7B263D24'}};const buttons=[...document.querySelectorAll('.taha-palettes button')];function setTheme(name){const theme=themes[name];if(!theme)return;root.dataset.theme=name;Object.entries(theme).forEach(([key,value])=>{root.style.setProperty('--taha-'+key,value,'important');document.body.style.setProperty('--taha-'+key,value,'important')});const themeColor=document.querySelector('meta[name="theme-color"]');if(themeColor)themeColor.setAttribute('content',theme.bg);buttons.forEach(button=>{const active=button.dataset.theme===name;button.classList.toggle('active',active);button.setAttribute('aria-pressed',String(active));});try{localStorage.setItem('taha-theme',name)}catch(e){}}let saved='champagne';try{saved=localStorage.getItem('taha-theme')||'champagne'}catch(e){}if(!Object.prototype.hasOwnProperty.call(themes,saved))saved='champagne';setTheme(saved);const palette=document.querySelector('.taha-palettes');if(palette){palette.addEventListener('click',event=>{const button=event.target.closest('button[data-theme]');if(!button||!palette.contains(button))return;event.preventDefault();setTheme(button.dataset.theme)});palette.querySelectorAll('button[data-theme]').forEach(button=>{button.setAttribute('aria-pressed',String(button.dataset.theme===root.dataset.theme));});}const shippingMethod=document.querySelector('#shipping-method');if(shippingMethod){shippingMethod.addEventListener('change',()=>{const url=new URL(window.location.href);url.searchParams.set('shipping_method',shippingMethod.value==='pickup'?'pickup':'post');window.location.assign(url.toString())})}document.querySelectorAll('.taha-marquee-track').forEach(track=>{if(track.scrollWidth<track.parentElement.clientWidth*2)track.setAttribute('aria-hidden','true')});if(window.gsap&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches){const heroCopy=document.querySelector('.taha-hero-copy');const scene=document.querySelector('.taha-hero-art');if(heroCopy&&heroCopy.children.length)window.gsap.from([...heroCopy.children],{y:24,opacity:0,duration:.8,stagger:.1,ease:'power2.out'});if(scene)window.gsap.from(scene,{opacity:0,scale:.94,duration:1.1,ease:'power2.out',delay:.15})}})();
</script>
@endif

@if(!request()->is('admin*'))
<div class="taha-cart-modal" id="taha-cart-modal" hidden>
    <div class="taha-cart-modal-backdrop" data-cart-close>
        <section class="taha-cart-modal-panel" role="dialog" aria-modal="true" aria-labelledby="taha-cart-modal-title" aria-describedby="taha-cart-modal-description">
            <button class="taha-cart-modal-close" type="button" data-cart-close aria-label="بستن پنجره">×</button>
            <span class="taha-cart-modal-kicker">TAHA COSMETIC · YOUR SELECTION</span>
            <h2 id="taha-cart-modal-title">انتخاب تعداد محصول</h2>
            <p id="taha-cart-modal-description" class="taha-cart-modal-product"></p>
            <div class="taha-cart-modal-field" id="taha-cart-variant-field" hidden>
                <label for="taha-cart-variant">انتخاب نوع یا حجم محصول</label>
                <select id="taha-cart-variant">
                    <option value="">ابتدا تنوع محصول را انتخاب کن</option>
                </select>
            </div>
            <div class="taha-cart-modal-field">
                <label for="taha-cart-quantity">تعداد موردنظر</label>
                <div class="taha-cart-quantity-control">
                    <button type="button" data-cart-quantity="-1" aria-label="کاهش تعداد">−</button>
                    <input id="taha-cart-quantity" type="number" min="1" max="20" value="1" inputmode="numeric">
                    <button type="button" data-cart-quantity="1" aria-label="افزایش تعداد">+</button>
                </div>
                <small id="taha-cart-stock-note"></small>
            </div>
            <p class="taha-cart-modal-feedback" id="taha-cart-modal-feedback" role="status" aria-live="polite" hidden></p>
            <div class="taha-cart-modal-actions">
                <button class="taha-cart-modal-confirm" type="button" id="taha-cart-confirm">تأیید و افزودن به سبد</button>
                <button class="taha-cart-modal-cancel" type="button" data-cart-close>انصراف</button>
            </div>
        </section>
    </div>
</div>
@endif
</body></html>