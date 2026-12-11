@extends('layouts.app')
@section('content')
<section class="admin-wrap">
 <div class="admin-top"><div><span class="eyebrow">SHARED SUPPORT</span><h1>صندوق مشترک پشتیبانی</h1><p>تمام درخواست‌های ثبت‌شده از سایت و بله در یک صندوق نمایش داده می‌شوند؛ اعلان‌ها فقط برای مدیر فروشگاه ارسال می‌شوند.</p></div><a class="text-link" href="{{ route('admin.settings') }}">بازگشت به تنظیمات ←</a></div>
 @if(session('success'))<p class="notice-success">{{ session('success') }}</p>@endif
 @if($errors->any())<div class="notice-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 <div class="admin-panel">
  <div class="admin-table">
   @forelse($tickets as $ticket)
    <article style="padding:18px;border-bottom:1px solid #eee">
     <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><strong>#{{ $ticket->id }} · {{ $ticket->customer_name ?: 'مشتری' }}</strong><span>{{ $ticket->source === 'bale' ? 'ثبت از بله' : 'ثبت از سایت' }} · {{ $ticket->mobile ?: 'بدون شماره' }} · {{ $ticket->status }}</span></div>
     <p><strong>موضوع:</strong> {{ $ticket->subject ?: 'بدون موضوع' }}</p><p style="white-space:pre-wrap;line-height:1.9">{{ $ticket->message }}</p>
     @if($ticket->reply)<p><strong>پاسخ قبلی:</strong> {{ $ticket->reply }}</p>@endif
     @if($ticket->status !== 'answered')
      <form method="POST" action="{{ route('admin.bale.support.reply',$ticket->id) }}">
       @csrf
       <textarea name="reply" rows="3" required maxlength="3000" placeholder="متن پاسخ برای ارسال در بله..."></textarea>
       <button class="button button-dark" type="submit">ارسال پاسخ</button>
      </form>
     @endif
    </article>
   @empty
    <p style="padding:20px">هنوز پیامی در صندوق پشتیبانی ثبت نشده است.</p>
   @endforelse
  </div>
  <div class="pagination-wrap">{{ $tickets->links() }}</div>
 </div>
</section>
@endsection
