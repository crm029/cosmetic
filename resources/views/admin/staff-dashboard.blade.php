@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top">
  <div>
   <span class="eyebrow">STAFF WORKSPACE</span>
   <h1>داشبورد کارکنان</h1>
   <p>سلام {{ auth()->user()->name }}؛ از اینجا به بخش‌هایی که اجازه دسترسی داری برو.</p>
  </div>
 </div>
 <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
  @if(auth()->user()->hasPermission('sales.create'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.pos') }}"><strong>فروش حضوری</strong><p>ثبت فروش و صدور فاکتور مشتری</p></a>
  @endif
  @if(auth()->user()->hasPermission('orders.view'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.orders') }}"><strong>سفارش‌ها</strong><p>مشاهده و پیگیری سفارش‌های فروشگاه</p></a>
  @endif
  @if(auth()->user()->hasPermission('catalog.view'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.products') }}"><strong>محصولات</strong><p>مشاهده فهرست محصولات</p></a>
  @endif
  @if(auth()->user()->hasPermission('categories.view'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.categories') }}"><strong>دسته‌بندی‌ها</strong><p>مشاهده دسته‌بندی‌ها</p></a>
  @endif
  @if(auth()->user()->hasPermission('inventory.view'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.reports.inventory') }}"><strong>گزارش موجودی</strong><p>مشاهده گردش و تغییرات موجودی</p></a>
  @endif
  @if(auth()->user()->hasPermission('reports.view'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.reports') }}"><strong>گزارش فروش</strong><p>گزارش‌ها و عملکرد فروشگاه</p></a>
  @endif
  @if(auth()->user()->hasPermission('reviews.manage'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.reviews') }}"><strong>نظرات محصولات</strong><p>بررسی و مدیریت نظرات مشتریان</p></a>
  @endif
  @if(auth()->user()->hasPermission('support.manage'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.bale.support') }}"><strong>صندوق پشتیبانی</strong><p>پاسخ‌گویی به پیام‌های پشتیبانی</p></a>
  @endif
  @if(auth()->user()->hasPermission('settings.manage'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.settings') }}"><strong>تنظیمات</strong><p>تنظیمات فروشگاه و امکانات مدیریتی</p></a>
  @endif
  @if(auth()->user()->hasPermission('users.manage'))
   <a class="admin-panel" style="display:block;padding:22px;text-decoration:none" href="{{ route('admin.staff') }}"><strong>کاربران و دسترسی‌ها</strong><p>مدیریت نقش‌ها و مجوزهای کارکنان</p></a>
  @endif
 </div>
 @unless(
  auth()->user()->hasPermission('sales.create') ||
  auth()->user()->hasPermission('orders.view') ||
  auth()->user()->hasPermission('catalog.view') ||
  auth()->user()->hasPermission('categories.view') ||
  auth()->user()->hasPermission('inventory.view') ||
  auth()->user()->hasPermission('reports.view') ||
  auth()->user()->hasPermission('reviews.manage') ||
  auth()->user()->hasPermission('support.manage') ||
  auth()->user()->hasPermission('settings.manage') ||
  auth()->user()->hasPermission('users.manage')
 )
  <div class="admin-panel" style="padding:22px;margin-top:16px">
   <strong>هنوز دسترسی‌ای برای این حساب تعریف نشده است.</strong>
   <p>از مدیر فروشگاه بخواه دسترسی‌های لازم را در بخش کاربران و دسترسی‌ها برایت فعال کند.</p>
  </div>
 @endunless
</section>
@endsection
