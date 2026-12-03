<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta http-equiv="refresh" content="3;url={{ $paymentUrl }}">
    <title>انتقال به درگاه پرداخت | طاها کازمتیک</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(circle at 50% 20%,#fff 0,#f8f5ef 48%,#eee7da 100%);font-family:Tahoma,Arial,sans-serif;color:#29251f}
        .card{width:min(100%,440px);padding:42px 28px 34px;text-align:center;background:rgba(255,255,255,.94);border:1px solid #e8dfcf;border-radius:28px;box-shadow:0 24px 70px rgba(68,52,28,.12)}
        .brand{font-size:13px;letter-spacing:2px;color:#a17b39;font-weight:700}
        h1{font-size:22px;margin:18px 0 10px}
        p{font-size:14px;line-height:2;color:#777064;margin:0}
        .loader{width:76px;height:76px;margin:28px auto 20px;border-radius:50%;border:5px solid #eee7da;border-top-color:#c39a51;border-left-color:#c39a51;animation:spin .9s linear infinite}
        @keyframes spin{to{transform:rotate(360deg)}}
        .countdown{display:flex;justify-content:center;gap:12px;margin:24px 0}
        .countdown span{width:42px;height:42px;display:grid;place-items:center;border-radius:13px;background:#f4efe5;color:#9a7334;font-size:20px;font-weight:700;opacity:.25;animation:count 3s linear infinite}
        .countdown span:nth-child(2){animation-delay:1s}
        .countdown span:nth-child(3){animation-delay:2s}
        @keyframes count{0%,30%{opacity:1;transform:scale(1.08);background:#eadfc9}34%,100%{opacity:.25;transform:scale(1);background:#f4efe5}}
        .hint{font-size:12px;color:#918a7d;margin-top:18px}
        .manual{display:inline-block;margin-top:18px;padding:12px 22px;border-radius:12px;background:#29251f;color:#fff;text-decoration:none;font-size:13px}
        .order{margin-top:12px;font-size:12px;color:#9a9387}
    </style>
</head>
<body>
    <main class="card">
        <div class="brand">TAHA COSMETIC</div>
        <div class="loader" role="status" aria-label="در حال انتقال"></div>
        <h1>در حال اتصال به درگاه پرداخت</h1>
        <p>لطفاً چند لحظه صبر کنید.<br>در حال انتقال امن شما به درگاه زرین‌پال هستیم.</p>
        <div class="countdown" aria-label="سه ثانیه تا انتقال">
            <span>۳</span><span>۲</span><span>۱</span>
        </div>
        <div class="hint">اگر انتقال خودکار انجام نشد، از دکمه زیر استفاده کنید.</div>
        <a class="manual" href="{{ $paymentUrl }}">ورود به درگاه پرداخت</a>
        @if(!empty($orderNumber))
            <div class="order">شماره سفارش: <bdi>{{ $orderNumber }}</bdi></div>
        @endif
    </main>
</body>
</html>
