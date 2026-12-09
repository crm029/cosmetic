<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>اتصال حساب بله</title>
    <style>
        body{font-family:Tahoma,Arial,sans-serif;background:#f7f3ed;color:#44372d;margin:0;min-height:100vh;display:grid;place-items:center;padding:20px}
        .panel{width:min(100%,460px);background:#fff;border:1px solid #eadfce;border-radius:20px;padding:28px;box-shadow:0 18px 55px #44372d18;text-align:center}
        h1{font-size:22px;margin-top:0}p{line-height:2;color:#716456}.actions{display:grid;gap:12px;margin-top:22px}
        a,button{display:block;padding:13px 18px;border:0;border-radius:12px;background:#8d6b45;color:white;text-decoration:none;font:inherit;cursor:pointer}
        .secondary{background:#eee6dc;color:#514234}button{width:100%}
    </style>
</head>
<body>
<div class="panel">
    <h1>اتصال حساب بله به فروشگاه</h1>
    @if($needsLogin)
        <p>برای اتصال، ابتدا با همان حسابی که در فروشگاه دارید وارد شوید؛ سپس همین لینک را دوباره باز کنید.</p>
        <div class="actions">
            <a href="{{ route('customer.login') }}">ورود مشتری با شماره موبایل</a>
            <a class="secondary" href="{{ route('admin.login') }}">ورود مدیر یا کارکنان</a>
        </div>
    @else
        <p>با تأیید این درخواست، شناسه بله به حساب فعلی شما متصل می‌شود. این اتصال فقط برای همین حساب انجام می‌شود.</p>
        <form method="POST" action="{{ route('bale.connect.complete', $token) }}">
            @csrf
            <button type="submit">تأیید و اتصال حساب</button>
        </form>
    @endif
</div>
</body>
</html>
