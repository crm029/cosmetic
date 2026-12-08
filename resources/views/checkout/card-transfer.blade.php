@extends('layouts.app')

@section('title', 'تأیید اطلاعات و پرداخت | طاها کازمتیک')
@section('meta_description', 'مرور اطلاعات سفارش، انتخاب کارت مقصد و بارگذاری رسید پرداخت در طاها کازمتیک.')

@push('head')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
.card-transfer-page{max-width:1220px;margin:42px auto 80px;padding:0 22px;color:var(--taha-text,#f7f2e9)}
.card-transfer-heading{text-align:center;margin:0 auto 30px}
.card-transfer-heading .eyebrow{letter-spacing:.15em;font-size:10px;color:var(--taha-accent,#b99a70)}
.card-transfer-heading h1{font-size:clamp(27px,4vw,40px);margin:12px 0}
.card-transfer-heading h1 em{font-style:normal;color:var(--taha-accent2,#e8d7bd)}
.card-transfer-heading p{font-size:12px;color:var(--taha-muted,#c5b7a4);margin:0}
.card-transfer-steps{display:flex;justify-content:center;align-items:center;gap:12px;margin:23px auto 0;font-size:11px;color:var(--taha-muted,#c5b7a4)}
.card-transfer-steps span{display:flex;align-items:center;gap:7px}
.card-transfer-steps i{width:26px;height:26px;display:grid;place-items:center;border:1px solid currentColor;border-radius:50%;font-style:normal}
.card-transfer-steps .is-done,.card-transfer-steps .is-current{color:var(--taha-accent2,#e8d7bd)}
.card-transfer-steps b{width:35px;height:1px;background:var(--taha-line,#ffffff22)}
.ct-panel{background:var(--taha-surface,#30271f);border:1px solid var(--taha-line,#ffffff22);border-radius:20px;padding:22px;box-shadow:0 14px 36px #00000018;min-width:0}
.ct-panel-heading{display:flex;align-items:flex-start;gap:12px;margin-bottom:18px}
.ct-panel-number{width:32px;height:32px;flex:0 0 32px;display:grid;place-items:center;border-radius:10px;background:var(--taha-glow,#b99a7030);color:var(--taha-accent2,#e8d7bd);font-size:12px;font-weight:800}
.ct-panel-heading h2{margin:2px 0 5px;font-size:16px}
.ct-panel-heading p{margin:0;color:var(--taha-muted,#c5b7a4);font-size:10px;line-height:1.9}
.ct-review-panel{margin-bottom:18px}
.ct-review-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.ct-review-item{padding:13px 15px;border:1px solid var(--taha-line,#ffffff22);background:var(--taha-surface2,#3b3026);border-radius:13px;min-width:0}
.ct-review-item>span{display:block;font-size:10px;color:var(--taha-muted,#c5b7a4);margin-bottom:8px}
.ct-review-item strong{display:block;font-size:12px;line-height:1.9;overflow-wrap:anywhere}
.ct-review-item small{display:block;margin-top:4px;font-size:10px;color:var(--taha-muted,#c5b7a4);line-height:1.8}
.ct-payment-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;align-items:stretch}
.ct-bank-list{display:flex;flex-direction:column;gap:12px}
.ct-bank-option{border:1px solid var(--taha-line,#ffffff22);border-radius:14px;padding:14px;background:var(--taha-surface2,#3b3026);transition:.2s}
.ct-bank-option:has(input:checked){border-color:var(--taha-accent,#b99a70);background:#b99a7014;box-shadow:0 0 0 1px var(--taha-accent,#b99a70) inset}
.ct-bank-choice{display:flex;align-items:center;gap:9px;cursor:pointer}
.ct-bank-choice input{position:absolute;opacity:0;width:1px;height:1px}
.ct-bank-check{width:19px;height:19px;flex:0 0 19px;border:1px solid var(--taha-muted,#c5b7a4);border-radius:5px;display:grid;place-items:center;color:transparent;font-size:12px;transition:.2s}
.ct-bank-choice input:checked+.ct-bank-check{background:var(--taha-accent,#b99a70);border-color:var(--taha-accent,#b99a70);color:var(--taha-bg,#211b16)}
.ct-bank-choice strong{font-size:11px}
.ct-bank-number{direction:ltr;text-align:center;font-size:16px;font-weight:800;letter-spacing:.5px;color:var(--taha-accent2,#e8d7bd);margin:15px 0 12px}
.ct-bank-holder{font-size:10px;color:var(--taha-muted,#c5b7a4);line-height:1.8}
.ct-bank-iban{direction:ltr;text-align:center;font-size:10px;color:var(--taha-muted,#c5b7a4);padding-top:10px;margin-top:10px;border-top:1px solid var(--taha-line,#ffffff22)}
.ct-bank-copy{width:100%;margin-top:12px;padding:8px;border-radius:8px;border:1px solid var(--taha-line,#ffffff22);color:var(--taha-accent2,#e8d7bd);background:transparent;font:inherit;font-size:10px;cursor:pointer}
.ct-bank-copy:hover{background:var(--taha-glow,#b99a7030)}
.ct-guide-list{display:flex;flex-direction:column;gap:16px}
.ct-guide-item{display:flex;align-items:flex-start;gap:10px}
.ct-guide-icon{width:26px;height:26px;flex:0 0 26px;display:grid;place-items:center;background:var(--taha-glow,#b99a7030);color:var(--taha-accent2,#e8d7bd);border-radius:8px;font-size:11px}
.ct-guide-item p{margin:0;font-size:11px;line-height:2;color:var(--taha-muted,#c5b7a4)}
.ct-guide-item strong{color:var(--taha-text,#f7f2e9);font-weight:600}
.ct-guide-note{margin-top:20px;padding:12px;border-radius:11px;background:#d6a04412;border:1px solid #d6a04440;color:#e7c68e;font-size:10px;line-height:2}
.ct-upload-box{width:100%;height:210px;border:1.5px dashed var(--taha-accent,#b99a70);border-radius:15px;background:#17130f2b;position:relative;overflow:hidden;display:flex;align-items:center;justify-content:center;transition:.2s}
.ct-upload-box:hover{background:var(--taha-glow,#b99a7030);border-color:var(--taha-accent2,#e8d7bd)}
.ct-upload-placeholder{width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:15px;cursor:pointer}
.ct-upload-placeholder input{display:none}
.ct-upload-icon{width:45px;height:45px;display:grid;place-items:center;border-radius:13px;background:var(--taha-glow,#b99a7030);color:var(--taha-accent2,#e8d7bd);font-size:23px;margin-bottom:12px}
.ct-upload-placeholder strong{font-size:12px;color:var(--taha-accent2,#e8d7bd);margin-bottom:8px}
.ct-upload-placeholder small{font-size:10px;color:var(--taha-muted,#c5b7a4);line-height:2}
.ct-upload-preview{display:none;width:100%;height:100%;position:relative;align-items:center;justify-content:center;background:#17130f}
.ct-upload-preview img{display:block;width:100%;height:100%;object-fit:contain;padding:5px}
.ct-upload-preview-info{position:absolute;bottom:0;right:0;left:0;padding:9px 12px;background:#17130fdd;color:var(--taha-text,#f7f2e9);font-size:10px;text-align:center;overflow-wrap:anywhere}
.ct-upload-remove{position:absolute;z-index:3;top:9px;left:9px;width:29px;height:29px;border:0;border-radius:9px;background:#8d3c35;color:white;cursor:pointer;font-size:15px}
.ct-upload-change{position:absolute;z-index:2;top:9px;right:9px;padding:7px 10px;border-radius:8px;background:#17130fdd;color:var(--taha-accent2,#e8d7bd);font-size:10px;cursor:pointer}
.ct-upload-change input{display:none}
.ct-upload-help{margin-top:12px;color:var(--taha-muted,#c5b7a4);font-size:10px;line-height:1.9;text-align:center}
.ct-errors{margin-bottom:18px;padding:13px 16px;border:1px solid #d66a5e66;background:#8d3c351c;border-radius:13px;color:#f0b5aa;font-size:12px;line-height:1.9}
.ct-errors p{margin:0 0 5px}.ct-errors p:last-child{margin-bottom:0}
.ct-final-payment{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-top:18px;padding:20px 23px;border:1px solid var(--taha-line,#ffffff22);border-radius:19px;background:linear-gradient(120deg,#3b3026,#2d241d);box-shadow:0 14px 36px #00000020}
.ct-amount-label{color:var(--taha-muted,#c5b7a4);font-size:11px;margin-bottom:8px}
.ct-amount-value{color:var(--taha-accent2,#e8d7bd);font-size:25px;font-weight:800}
.ct-amount-value small{font-size:11px;font-weight:normal}
.ct-final-action{min-width:230px;text-align:center}
.ct-submit-button{width:100%;padding:14px 20px;border:0;border-radius:12px;background:linear-gradient(135deg,var(--taha-accent2,#e8d7bd),var(--taha-accent,#b99a70));color:var(--taha-bg,#211b16);font:inherit;font-size:12px;font-weight:800;cursor:pointer;box-shadow:0 9px 20px var(--taha-glow,#b99a7030);transition:.2s}
.ct-submit-button:disabled{opacity:.4;cursor:not-allowed;box-shadow:none}
.ct-action-help{color:var(--taha-muted,#c5b7a4);font-size:9px;margin-top:9px;line-height:1.8}
.ct-back-link{display:block;text-align:center;margin-top:12px;color:var(--taha-muted,#c5b7a4);text-decoration:none;font-size:10px}
.ct-back-link:hover{color:var(--taha-accent2,#e8d7bd)}
@media(max-width:900px){.ct-payment-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ct-upload-panel{grid-column:1/-1}}
@media(max-width:650px){.card-transfer-page{margin:25px auto 55px;padding:0 13px}.ct-panel{padding:17px}.ct-review-grid,.ct-payment-grid{grid-template-columns:1fr}.ct-upload-panel{grid-column:auto}.ct-upload-box{height:210px}.ct-final-payment{padding:17px;align-items:stretch}.ct-amount-value{font-size:23px}.ct-final-action{width:100%;min-width:0}.card-transfer-steps{gap:7px;font-size:9px}.card-transfer-steps b{width:17px}}
</style>
@endpush

@section('content')
<main class="card-transfer-page">
    <header class="card-transfer-heading">
        <span class="eyebrow">TAHA COSMETIC · ORDER CONFIRMATION</span>
        <h1>تأیید اطلاعات و <em>پرداخت نهایی</em></h1>
        <p>اطلاعات سفارش را بررسی کنید و پرداخت خود را تکمیل نمایید.</p>
        <div class="card-transfer-steps" aria-label="مراحل خرید">
            <span class="is-done"><i>✓</i> سبد خرید</span>
            <b></b>
            <span class="is-done"><i>✓</i> نهایی‌کردن سفارش</span>
            <b></b>
            <span class="is-current"><i>۳</i> تأیید و پرداخت</span>
        </div>
    </header>

    @if($errors->any())
        <div class="ct-errors" role="alert">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <section class="ct-panel ct-review-panel">
        <div class="ct-panel-heading">
            <span class="ct-panel-number">01</span>
            <div>
                <h2>مرور اطلاعات سفارش</h2>
                <p>لطفاً اطلاعات ثبت‌شده را پیش از پرداخت بررسی کنید.</p>
            </div>
        </div>

        <div class="ct-review-grid">
            <div class="ct-review-item">
                <span>اطلاعات خریدار</span>
                <strong>{{ $checkout['customer_name'] }}</strong>
                <small dir="ltr">{{ $checkout['mobile'] }}</small>
                @if(!empty($checkout['email']))
                    <small>{{ $checkout['email'] }}</small>
                @endif
            </div>

            <div class="ct-review-item">
                <span>اطلاعات گیرنده</span>
                <strong>{{ $checkout['recipient_name'] ?? $checkout['customer_name'] }}</strong>
                <small dir="ltr">{{ $checkout['recipient_mobile'] ?? $checkout['mobile'] }}</small>
            </div>

            <div class="ct-review-item">
                <span>روش دریافت سفارش</span>
                <strong>{{ $deliveryOption->name }}</strong>
                @if($deliveryOption->description)
                    <small>{{ $deliveryOption->description }}</small>
                @endif
                @if($deliveryOption->type === 'shipping')
                    <small>{{ $checkout['shipping_address'] ?? '' }}</small>
                    @if(!empty($checkout['postal_code']))
                        <small>کد پستی: {{ $checkout['postal_code'] }}</small>
                    @endif
                @endif
            </div>
        </div>
    </section>

    <form method="POST" action="{{ route('checkout.card-transfer.store', [], false) }}" enctype="multipart/form-data" id="card-transfer-form">
        @csrf

        <div class="ct-payment-grid">
            <section class="ct-panel">
                <div class="ct-panel-heading">
                    <span class="ct-panel-number">02</span>
                    <div>
                        <h2>انتخاب کارت مقصد</h2>
                        <p>مشخص کنید مبلغ سفارش را به کدام کارت واریز می‌کنید.</p>
                    </div>
                </div>

                <div class="ct-bank-list">
                    @foreach($cards as $card)
                        <div class="ct-bank-option">
                            <label class="ct-bank-choice">
                                <input
                                    type="radio"
                                    name="destination_card"
                                    value="{{ $card['key'] }}"
                                    @checked(old('destination_card', array_key_first($cards)) === $card['key'])
                                    required
                                >
                                <span class="ct-bank-check">✓</span>
                                <strong>{{ $card['label'] }}</strong>
                            </label>

                            <div class="ct-bank-number" dir="ltr">{{ $card['number'] }}</div>
                            <div class="ct-bank-holder">به نام: {{ $card['holder'] }}</div>

                            @if($card['iban'])
                                <div class="ct-bank-iban">{{ $card['iban'] }}</div>
                            @endif

                            <button class="ct-bank-copy" type="button" onclick="copyCard(@js($card['digits']))">
                                کپی شماره کارت
                            </button>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="ct-panel">
                <div class="ct-panel-heading">
                    <span class="ct-panel-number">03</span>
                    <div>
                        <h2>راهنمای پرداخت</h2>
                        <p>مراحل کوتاه پرداخت کارت‌به‌کارت.</p>
                    </div>
                </div>

                <div class="ct-guide-list">
                    <div class="ct-guide-item">
                        <span class="ct-guide-icon">۱</span>
                        <p><strong>انتخاب کارت مقصد</strong><br>یکی از کارت‌های بالا را انتخاب کنید.</p>
                    </div>
                    <div class="ct-guide-item">
                        <span class="ct-guide-icon">۲</span>
                        <p><strong>واریز مبلغ سفارش</strong><br>مبلغ دقیق قابل پرداخت را واریز کنید.</p>
                    </div>
                    <div class="ct-guide-item">
                        <span class="ct-guide-icon">۳</span>
                        <p><strong>ارسال رسید</strong><br>تصویر رسید را بارگذاری و سفارش را ثبت کنید.</p>
                    </div>
                </div>

                <div class="ct-guide-note">
                    رسید باید مربوط به همین سفارش و مبلغ نهایی باشد.
                    سفارش فقط پس از بارگذاری موفق رسید ثبت می‌شود.
                </div>
            </section>

            <section class="ct-panel ct-upload-panel">
                <div class="ct-panel-heading">
                    <span class="ct-panel-number">04</span>
                    <div>
                        <h2>بارگذاری رسید پرداخت</h2>
                        <p>تصویر رسید بانکی خود را انتخاب کنید.</p>
                    </div>
                </div>

                <div class="ct-upload-box" id="upload-frame">
                    <label class="ct-upload-placeholder" id="upload-placeholder" for="receipt-file">
                        <span class="ct-upload-icon">↑</span>
                        <strong>انتخاب تصویر رسید</strong>
                        <small>برای انتخاب فایل کلیک کنید<br>JPG، PNG یا WEBP<br>حداکثر حجم ۵ مگابایت</small>
                        <input
                            type="file"
                            id="receipt-file"
                            name="receipt"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            required
                        >
                    </label>

                    <div class="ct-upload-preview" id="upload-preview">
                        <img id="receipt-image" src="" alt="پیش‌نمایش رسید پرداخت">
                        <div class="ct-upload-preview-info" id="receipt-file-name"></div>
                        <label class="ct-upload-change" for="receipt-file">تغییر تصویر</label>
                    </div>

                    <button class="ct-upload-remove" type="button" id="remove-upload" aria-label="حذف رسید" hidden>×</button>
                </div>

                <p class="ct-upload-help">
                    تصویر رسید باید واضح و خوانا باشد.
                    امکان حذف و انتخاب تصویر جدید وجود دارد.
                </p>
            </section>
        </div>

        <section class="ct-final-payment">
            <div class="ct-amount-box">
                <div class="ct-amount-label">مبلغ نهایی قابل پرداخت</div>
                <div class="ct-amount-value">{{ number_format($total) }} <small>تومان</small></div>
            </div>

            <div class="ct-final-action">
                <button type="submit" class="ct-submit-button" id="submit-button" disabled>
                    تأیید اطلاعات و ثبت سفارش
                </button>
                <div class="ct-action-help" id="action-help">
                    برای ثبت سفارش، کارت مقصد را انتخاب و رسید را بارگذاری کنید.
                </div>
                <a href="{{ route('checkout.index') }}" class="ct-back-link">بازگشت و ویرایش اطلاعات سفارش</a>
            </div>
        </section>
    </form>
</main>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
(() => {
    const form = document.getElementById('card-transfer-form');
    const fileInput = document.getElementById('receipt-file');
    const placeholder = document.getElementById('upload-placeholder');
    const preview = document.getElementById('upload-preview');
    const previewImage = document.getElementById('receipt-image');
    const previewName = document.getElementById('receipt-file-name');
    const removeButton = document.getElementById('remove-upload');
    const submitButton = document.getElementById('submit-button');
    const actionHelp = document.getElementById('action-help');

    if (!form || !fileInput) return;

    let selectedFile = null;
    let previewUrl = null;

    function updateButton() {
        const selectedCard = form.querySelector('input[name="destination_card"]:checked');
        const ready = Boolean(selectedCard && selectedFile);

        submitButton.disabled = !ready;
        actionHelp.textContent = ready
            ? 'اطلاعات پرداخت آماده ثبت است.'
            : 'برای ثبت سفارش، کارت مقصد را انتخاب و رسید را بارگذاری کنید.';
    }

    function clearFile() {
        selectedFile = null;

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        fileInput.value = '';
        previewImage.src = '';
        previewName.textContent = '';
        preview.style.display = 'none';
        placeholder.style.display = 'flex';
        removeButton.hidden = true;
        updateButton();
    }

    fileInput.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file) return;

        const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

        if (!allowedTypes.includes(file.type)) {
            alert('فرمت فایل انتخاب‌شده مجاز نیست. JPG، PNG یا WEBP انتخاب کنید.');
            clearFile();
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            alert('حجم تصویر نباید بیشتر از ۵ مگابایت باشد.');
            clearFile();
            return;
        }

        selectedFile = file;

        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = URL.createObjectURL(file);

        previewImage.src = previewUrl;
        previewName.textContent = file.name;
        placeholder.style.display = 'none';
        preview.style.display = 'flex';
        removeButton.hidden = false;
        updateButton();
    });

    removeButton.addEventListener('click', clearFile);

    form.querySelectorAll('input[name="destination_card"]').forEach(input => {
        input.addEventListener('change', updateButton);
    });

    form.addEventListener('submit', event => {
        if (!selectedFile || !form.querySelector('input[name="destination_card"]:checked')) {
            event.preventDefault();
            updateButton();
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = 'در حال ثبت سفارش...';
    });

    window.copyCard = function (number) {
        if (!navigator.clipboard) {
            alert('امکان کپی خودکار در این مرورگر وجود ندارد.');
            return;
        }

        navigator.clipboard.writeText(number)
            .then(() => alert('شماره کارت کپی شد.'))
            .catch(() => alert('کپی شماره کارت انجام نشد.'));
    };

    updateButton();
})();
</script>
@endsection
