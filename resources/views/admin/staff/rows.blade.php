<div class="admin-row"><strong>کاربر</strong><strong>نقش عملیاتی</strong><strong>اتصال بله</strong><strong>وضعیت</strong><strong>ذخیره</strong></div>
@forelse($users as $user)
 <form class="admin-row" method="POST" action="{{ route('admin.staff.update',$user) }}">
  @csrf @method('PUT')
  <span>{{ $user->name }}<small>{{ $user->mobile }} · {{ $user->email ?: 'بدون ایمیل' }}</small></span>
  @if($user->is_super_admin)
   <strong>سوپرادمین · محافظت‌شده</strong>
   <span>{{ $user->bale_user_id ? 'متصل' : 'هنوز متصل نشده' }}</span>
   <span>فعال</span>
   <span>—</span>
  @else
   <div>
    <select name="role_id">
     <option value="">بدون دسترسی پنل</option>
     @foreach($roles as $role)
     <option value="{{ $role->id }}" @selected($user->roles->contains('id',$role->id))>{{ $role->label }}</option>
     @endforeach
    </select>
    @if($user->roles->isNotEmpty())<a class="text-link" style="display:inline-block;margin-top:7px" href="{{ route('admin.staff.permissions',$user) }}">تنظیم دسترسی‌ها</a>@endif
   </div>
   <span>{{ $user->bale_user_id ? 'متصل' : 'در انتظار اتصال از ربات' }}</span>
   <label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($user->is_active)> فعال</label>
   <button class="button button-dark" type="submit">ذخیره</button>
  @endif
 </form>
@empty
 <div class="admin-row"><span>کاربری با این مشخصات پیدا نشد.</span></div>
@endforelse
