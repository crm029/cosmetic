@extends('layouts.app')

@push('head')
<style>
.customer-workspace{max-width:1320px;margin:42px auto 90px;padding:0 24px;display:grid;grid-template-columns:255px minmax(0,1fr);gap:26px;direction:rtl}
.customer-sidebar{background:var(--taha-surface,var(--surface,#fff8f6));color:var(--taha-text,var(--ink,#59434a));border:1px solid var(--taha-line,#eadde0);border-radius:20px;padding:24px 16px;height:max-content;position:sticky;top:24px;box-shadow:0 18px 45px color-mix(in srgb,var(--taha-accent,var(--clay)) 12%,transparent)}
.customer-sidebar-brand{padding:4px 10px 24px;border-bottom:1px solid var(--taha-line,#eadde0);margin-bottom:18px}
.customer-sidebar-brand b{display:block;font:600 16px Georgia,serif;letter-spacing:2px;color:var(--taha-accent,var(--clay))}
.customer-sidebar-brand small{display:block;font-size:9px;letter-spacing:2px;color:var(--taha-muted,#9b858b);margin-top:6px}
.customer-sidebar-label{font-size:10px;color:var(--taha-muted,#9b858b);margin:18px 10px 8px}
.customer-side-link{display:flex;align-items:center;gap:12px;padding:12px 13px;border-radius:11px;color:var(--taha-text,var(--ink,#59434a));font-size:12px;transition:.2s}
.customer-side-link:hover,.customer-side-link.active{background:var(--taha-glow,#f5e8ec);color:var(--taha-accent,var(--clay))}
.customer-side-link span{width:20px;text-align:center;font-size:16px}
.customer-sidebar-bottom{border-top:1px solid var(--taha-line,#eadde0);margin-top:22px;padding-top:16px;display:grid;gap:12px}
.customer-sidebar-bottom a,.customer-sidebar-bottom button{font:12px Vazirmatn;color:var(--taha-text,var(--ink,#59434a));background:none;border:0;text-align:right;cursor:pointer;padding:7px 10px}
.customer-sidebar-bottom a:hover,.customer-sidebar-bottom button:hover{color:var(--taha-accent,var(--clay))}
.customer-main{min-width:0}
.customer-welcome{padding:32px 34px;border-radius:20px;background:linear-gradient(125deg,color-mix(in srgb,var(--clay) 15%,white),color-mix(in srgb,var(--clay) 5%,white) 58%,color-mix(in srgb,var(--clay) 20%,white));border:1px solid color-mix(in srgb,var(--ink) 18%,white);position:relative;overflow:hidden}
.customer-welcome:after{content:"T";position:absolute;left:34px;top:-42px;font:190px Georgia,serif;color:color-mix(in srgb,var(--clay) 8%,transparent)}
.customer-kicker{font-size:10px;letter-spacing:2px;color:var(--clay)}
.customer-welcome h1{font-size:clamp(24px,3vw,34px);font-weight:400;margin:12px 0 6px;color:var(--ink)}
.customer-welcome p{font-size:12px;color:color-mix(in srgb,var(--ink) 65%,white);margin:0;line-height:2}
.customer-stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin:18px 0 28px}
.customer-stat{padding:20px;border:1px solid color-mix(in srgb,var(--ink) 12%,white);border-radius:16px;background:color-mix(in srgb,var(--ink) 2%,white);box-shadow:0 8px 25px color-mix(in srgb,var(--ink) 4%,transparent);display:grid;gap:8px}
.customer-stat span{font-size:11px;color:color-mix(in srgb,var(--ink) 55%,white)}
.customer-stat strong{font:30px Georgia,serif;color:var(--clay)}
.customer-panel{background:color-mix(in srgb,var(--ink) 2%,white);border:1px solid color-mix(in srgb,var(--ink) 12%,white);border-radius:18px;padding:25px;margin:18px 0;box-shadow:0 8px 25px color-mix(in srgb,var(--ink) 3%,transparent);scroll-margin-top:24px}
.customer-panel-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px}
.customer-panel h2{font-size:17px;font-weight:500;color:var(--ink);margin:0}
.customer-panel-head p{font-size:11px;color:color-mix(in srgb,var(--ink) 50%,white);margin:4px 0 0}
.customer-profile-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.customer-field{display:grid;gap:7px;font-size:11px;color:color-mix(in srgb,var(--ink) 55%,white)}
.customer-field input,.customer-field textarea{width:100%;padding:12px 13px;border:1px solid color-mix(in srgb,var(--ink) 15%,white);border-radius:10px;background:#fff;color:var(--ink);font:12px Vazirmatn;outline-color:var(--clay)}
.customer-field textarea{min-height:88px;resize:vertical}
.customer-field.full{grid-column:1/-1}
.customer-primary-button{border:0;border-radius:10px;padding:12px 22px;background:var(--ink);color:#fff;font:12px Vazirmatn;cursor:pointer}
.customer-primary-button:hover{background:color-mix(in srgb,var(--ink) 75%,var(--clay))}
.customer-secondary-button{border:1px solid color-mix(in srgb,var(--ink) 18%,white);border-radius:9px;padding:8px 13px;background:transparent;color:var(--ink);font:11px Vazirmatn;cursor:pointer}
.customer-address-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:14px}
.customer-address-card{border:1px solid color-mix(in srgb,var(--ink) 12%,white);border-radius:14px;padding:17px;background:#fff}
.customer-address-card.default{border-color:var(--clay);background:color-mix(in srgb,var(--clay) 5%,white)}
.customer-address-card h3{font-size:13px;font-weight:500;margin:0 0 10px;color:var(--ink)}
.customer-address-card p{font-size:11px;color:color-mix(in srgb,var(--ink) 60%,white);line-height:2;margin:4px 0}
.customer-address-actions{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}
.customer-order{display:grid;grid-template-columns:1.2fr 1fr 1fr auto;align-items:center;gap:12px;padding:15px 4px;border-bottom:1px solid color-mix(in srgb,var(--ink) 10%,white);font-size:11px}
.customer-order:last-child{border-bottom:0}
.customer-order strong{font-weight:600;color:var(--ink)}
.customer-order span{color:color-mix(in srgb,var(--ink) 60%,white)}
.customer-order a{color:var(--clay)}
.customer-empty{padding:20px;border:1px dashed color-mix(in srgb,var(--ink) 18%,white);border-radius:12px;color:color-mix(in srgb,var(--ink) 50%,white);font-size:12px;text-align:center;line-height:2}
.customer-referral-box{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:18px;border-radius:13px;background:color-mix(in srgb,var(--clay) 10%,white);border:1px dashed color-mix(in srgb,var(--clay) 35%,white)}
.customer-referral-box strong{font:20px Georgia,serif;letter-spacing:1.5px;color:var(--ink)}
.customer-referral-box small{display:block;color:color-mix(in srgb,var(--ink) 55%,white);font-size:10px;margin-top:6px}
.customer-note{font-size:11px;color:color-mix(in srgb,var(--ink) 50%,white);line-height:2;margin-top:14px}
.customer-logout-mobile{display:none}
@media(max-width:850px){.customer-workspace{grid-template-columns:1fr;margin-top:22px;padding:0 14px}.customer-sidebar{position:static;padding:14px;border-radius:15px}.customer-sidebar-brand{padding:4px 8px 14px;margin-bottom:10px}.customer-sidebar-label,.customer-sidebar-bottom{display:none}.customer-sidebar nav{display:flex;gap:6px;overflow-x:auto;padding-bottom:3px}.customer-side-link{white-space:nowrap;padding:9px 11px;font-size:11px}.customer-side-link span{display:none}.customer-welcome{padding:25px 22px}.customer-panel{padding:19px}}
@media(max-width:560px){.customer-profile-grid{grid-template-columns:1fr}.customer-field.full{grid-column:auto}.customer-order{grid-template-columns:1fr 1fr;gap:7px}.customer-order a{grid-column:1/-1}.customer-referral-box{align-items:flex-start;flex-direction:column}.customer-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
@endpush

@section('content')
@php
    $shareUrl = route('customer.register', ['ref' => $user->referral_code]);
    $statusLabels = [
        'pending' => 'در انتظار پرداخت',
        'processing' => 'در حال آماده‌سازی',
        'shipped' => 'ارسال‌شده',
        'delivered' => 'تحویل‌شده',
        'cancelled' => 'لغوشده',
        'paid_stock_issue' => 'نیازمند بررسی',
        'refund_required' => 'در انتظار بازپرداخت',
    ];
@endphp

<div class="customer-workspace">
    <aside class="customer-sidebar">
        <div class="customer-sidebar-brand"><b>TAHA COSMETIC</b><small>MY ACCOUNT</small></div>
        <div class="customer-sidebar-label">حساب کاربری من</div>
        <nav>
            <a class="customer-side-link {{ $section === 'overview' ? 'active' : '' }}" href="{{ route('account.index') }}"><span>⌂</span>داشبورد</a>
            <a class="customer-side-link {{ $section === 'profile' ? 'active' : '' }}" href="{{ route('account.profile') }}"><span>♙</span>پروفایل من</a>
            <a class="customer-side-link {{ $section === 'addresses' ? 'active' : '' }}" href="{{ route('account.addresses') }}"><span>⌖</span>آدرس‌ها</a>
            <a class="customer-side-link {{ $section === 'orders' ? 'active' : '' }}" href="{{ route('account.orders') }}"><span>▤</span>سفارش‌های من</a>
            <a class="customer-side-link {{ $section === 'referral' ? 'active' : '' }}" href="{{ route('account.referral') }}"><span>♧</span>کد معرف</a>
            <a class="customer-side-link {{ $section === 'loyalty' ? 'active' : '' }}" href="{{ route('account.loyalty') }}"><span>✦</span>امتیازهای من</a>
        </nav>
        <div class="customer-sidebar-bottom">
            <a href="{{ route('shop') }}">بازگشت به فروشگاه ↗</a>
            <form method="POST" action="{{ route('account.logout') }}">@csrf<button type="submit">خروج از حساب</button></form>
        </div>
    </aside>

    <div class="customer-main">
        @if($section === 'overview')
        <section class="customer-welcome" id="overview">
            <span class="customer-kicker">TAHA COSMETIC · CUSTOMER SPACE</span>
            <h1>سلام {{ $user->name }} عزیز 🌷</h1>
            <p>به حساب کاربری خودت خوش اومدی. از اینجا می‌تونی اطلاعات، آدرس‌ها و سفارش‌هات رو مدیریت کنی.</p>
            @if(!$user->bale_user_id && filled($loyaltySettings->bale_bot_url))
                <div style="margin-top:18px;padding:16px;border:1px solid color-mix(in srgb,var(--clay) 35%,white);border-radius:14px;background:color-mix(in srgb,var(--clay) 9%,white)">
                    <strong style="color:var(--ink)">🎁 عضویت در ربات بله و دریافت پیشنهادهای ویژه</strong>
                    <p style="margin:6px 0 12px">برای دریافت تخفیف‌ها، پیشنهادهای اختصاصی و اطلاع از محصولات جدید، به ربات بله بپیوند.</p>
                    <a class="customer-primary-button" href="{{ $loyaltySettings->bale_bot_url }}" target="_blank" rel="noopener noreferrer">عضویت در ربات بله</a>
                    <small style="display:block;margin-top:9px;color:var(--ink)">پس از ارسال /start و اتصال حساب سایت، امتیاز عضویت به‌صورت خودکار ثبت می‌شود.</small>
                </div>
            @elseif($user->bale_user_id)
                <p style="margin-top:12px;color:var(--clay)">✓ حساب بله شما متصل است.</p>
            @endif
        </section>

        <div class="customer-stat-grid">
            <div class="customer-stat"><span>مجموع سفارش‌ها</span><strong>{{ number_format($orders->total()) }}</strong></div>
            <div class="customer-stat"><span>آدرس‌های ذخیره‌شده</span><strong>{{ number_format($addresses->count()) }}</strong></div>
            <div class="customer-stat"><span>افراد معرفی‌شده</span><strong>{{ number_format($referralCount) }}</strong></div>
            @if($user->loyalty_points > 0)
                <div class="customer-stat"><span>امتیاز وفاداری</span><strong>{{ number_format($user->loyalty_points) }}</strong></div>
            @endif
        </div>

        @endif
        @if($section === 'profile')
        <section class="customer-panel" id="profile">
            <div class="customer-panel-head"><div><h2>پروفایل من</h2><p>مشخصات ثبت‌شده در حساب کاربری</p></div></div>
            <form method="POST" action="{{ route('account.profile.update') }}" class="customer-profile-grid">
                @csrf @method('PUT')
                <label class="customer-field">نام و نام خانوادگی<input name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></label>
                <label class="customer-field">شماره موبایل<input value="{{ $user->mobile }}" readonly></label>
                <label class="customer-field full">ایمیل (اختیاری)<input type="email" name="email" value="{{ old('email', $user->email) }}" placeholder="example@email.com"></label>
                <label class="customer-field full"><span><input type="checkbox" name="sms_marketing_opt_in" value="1" {{ old('sms_marketing_opt_in', $user->sms_marketing_opt_in) ? 'checked' : '' }}> مایلم پیامک‌های تبلیغاتی و پیشنهادهای فروشگاه را دریافت کنم.</span></label>
                <div class="customer-field full"><button class="customer-primary-button" type="submit">ذخیره تغییرات پروفایل</button></div>
            </form>
            <div style="margin-top:28px;padding-top:22px;border-top:1px solid color-mix(in srgb,var(--ink) 12%,white)">
                <h2 style="font-size:16px;margin-bottom:14px">تغییر رمز عبور</h2>
                <form method="POST" action="{{ route('account.password.update') }}" class="customer-profile-grid">
                    @csrf @method('PUT')
                    <label class="customer-field">رمز عبور فعلی<input type="password" name="current_password" required autocomplete="current-password"></label>
                    <label class="customer-field">رمز عبور جدید (حداقل ۸ کاراکتر)<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
                    <label class="customer-field">تکرار رمز عبور جدید<input type="password" name="password_confirmation" minlength="8" required autocomplete="new-password"></label>
                    <div class="customer-field full"><button class="customer-primary-button" type="submit">تغییر رمز عبور</button></div>
                </form>
            </div>
        </section>

        @endif
        @if($section === 'addresses')
        <section class="customer-panel" id="addresses">
            <div class="customer-panel-head"><div><h2>آدرس‌های من</h2><p>آدرس‌های ارسال سفارش را ذخیره و مدیریت کن.</p></div></div>
            @if($addresses->isNotEmpty())
                <div class="customer-address-grid">
                    @foreach($addresses as $address)
                        <article class="customer-address-card {{ $address->is_default ? 'default' : '' }}">
                            <h3>{{ $address->title }} @if($address->is_default)<span> · پیش‌فرض</span>@endif</h3>
                            <p>{{ $address->recipient_name }} · {{ $address->mobile }}</p>
                            <p>{{ $address->province }}، {{ $address->city }}، {{ $address->address }}</p>
                            @if($address->postal_code)<p>کد پستی: {{ $address->postal_code }}</p>@endif
                            <details>
                                <summary class="customer-secondary-button">ویرایش آدرس</summary>
                                <form method="POST" action="{{ route('account.addresses.update', $address->id) }}" class="customer-profile-grid" style="margin-top:14px">
                                    @csrf @method('PUT')
                                    <label class="customer-field">عنوان<input name="title" value="{{ $address->title }}" required></label>
                                    <label class="customer-field">نام گیرنده<input name="recipient_name" value="{{ $address->recipient_name }}" required></label>
                                    <label class="customer-field">موبایل گیرنده<input name="mobile" value="{{ $address->mobile }}" required></label>
                                    <label class="customer-field">استان<input name="province" value="{{ $address->province }}" required></label>
                                    <label class="customer-field">شهر<input name="city" value="{{ $address->city }}" required></label>
                                    <label class="customer-field">کد پستی<input name="postal_code" value="{{ $address->postal_code }}"></label>
                                    <label class="customer-field full">نشانی کامل<textarea name="address" required>{{ $address->address }}</textarea></label>
                                    <label class="customer-field full"><span><input type="checkbox" name="is_default" value="1" {{ $address->is_default ? 'checked' : '' }}> آدرس پیش‌فرض باشد</span></label>
                                    <div class="customer-field full"><button class="customer-primary-button">ذخیره آدرس</button></div>
                                </form>
                            </details>
                            <div class="customer-address-actions">
                                <form method="POST" action="{{ route('account.addresses.delete', $address->id) }}" onsubmit="return confirm('این آدرس حذف شود؟')">@csrf @method('DELETE')<button class="customer-secondary-button" type="submit">حذف آدرس</button></form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="customer-empty">هنوز آدرسی ذخیره نکردی. اولین آدرست رو از فرم زیر اضافه کن.</div>
            @endif
            <details style="margin-top:18px" {{ $addresses->isEmpty() ? 'open' : '' }}>
                <summary class="customer-primary-button" style="display:inline-block">＋ افزودن آدرس جدید</summary>
                <form method="POST" action="{{ route('account.addresses.store') }}" class="customer-profile-grid" style="margin-top:18px">
                    @csrf
                    <label class="customer-field">عنوان آدرس<input name="title" value="{{ old('title', 'آدرس منزل') }}" required></label>
                    <label class="customer-field">نام گیرنده<input name="recipient_name" value="{{ old('recipient_name', $user->name) }}" required></label>
                    <label class="customer-field">موبایل گیرنده<input name="mobile" value="{{ old('mobile', $user->mobile) }}" required></label>
                    <label class="customer-field">استان<input name="province" value="{{ old('province') }}" required></label>
                    <label class="customer-field">شهر<input name="city" value="{{ old('city') }}" required></label>
                    <label class="customer-field">کد پستی<input name="postal_code" value="{{ old('postal_code') }}"></label>
                    <label class="customer-field full">نشانی کامل<textarea name="address" required>{{ old('address') }}</textarea></label>
                    <label class="customer-field full"><span><input type="checkbox" name="is_default" value="1"> این آدرس، آدرس پیش‌فرض من باشد</span></label>
                    <div class="customer-field full"><button class="customer-primary-button">ذخیره آدرس</button></div>
                </form>
            </details>
        </section>

        @endif
        @if($section === 'orders')
        <section class="customer-panel" id="orders">
            <div class="customer-panel-head"><div><h2>سفارش‌های من</h2><p>آخرین خریدها و وضعیت سفارش‌ها</p></div><a class="customer-secondary-button" href="{{ route('orders.track') }}">پیگیری سفارش</a></div>
            @forelse($orders as $order)
                <div class="customer-order">
                    <strong>{{ $order->order_number }}</strong>
                    <span>{{ number_format($order->total) }} تومان</span>
                    <span>{{ $statusLabels[$order->status] ?? $order->status }}</span>
                    <a href="{{ route('orders.track') }}">مشاهده و پیگیری</a>
                </div>
            @empty
                <div class="customer-empty">هنوز سفارشی برای این حساب ثبت نشده است. <a href="{{ route('shop') }}">مشاهده فروشگاه</a></div>
            @endforelse
            <div class="pagination-wrap">{{ $orders->links() }}</div>
        </section>

        @endif
        @if($section === 'referral')
        <section class="customer-panel" id="referral">
            <div class="customer-panel-head"><div><h2>کد معرف من</h2><p>کد اختصاصی خودت رو با دوستانت به اشتراک بذار.</p></div></div>
            <div class="customer-referral-box">
                <div><strong>{{ $user->referral_code }}</strong><small>لینک ثبت‌نام اختصاصی: {{ $shareUrl }}</small></div>
                <button class="customer-secondary-button" type="button" data-copy="{{ $shareUrl }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>this.textContent='کپی شد ✓')">کپی لینک معرفی</button>
            </div>
            <p class="customer-note">تعداد ثبت‌نام‌هایی که با کد شما انجام شده: {{ number_format($referralCount) }} نفر. در حال حاضر برای معرفی، پاداش یا تخفیف خودکاری تعریف نشده است.</p>
        </section>

        @endif
        @if($section === 'loyalty')
        <section class="customer-panel" id="loyalty">
            <div class="customer-panel-head"><div><h2>امتیاز وفاداری شما</h2><p>هر {{ number_format($loyaltySettings->purchase_amount_per_point) }} تومان خرید خالص = ۱ امتیاز</p></div></div>
            <div class="customer-stat"><span>موجودی امتیاز شما</span><strong>{{ number_format($user->loyalty_points) }}</strong></div>
            @forelse($transactions as $transaction)
                <div class="customer-order"><strong>{{ $transaction->description }}</strong><span>{{ $transaction->points > 0 ? '+' : '' }}{{ number_format($transaction->points) }} امتیاز</span><span>{{ $transaction->created_at->format('Y/m/d') }}</span></div>
            @empty
                <p class="customer-note">با تکمیل خریدهای واجد شرایط، امتیازهای وفاداری در این بخش نمایش داده می‌شوند.</p>
            @endforelse
        </section>
        @endif
    </div>
</div>
@endsection
