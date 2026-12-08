<div class="admin-row"><strong>کاربر</strong><strong>نقش عملیاتی</strong><strong>شناسه عددی بله</strong><strong>وضعیت</strong><strong>ذخیره</strong></div>
@forelse($users as $user)
 <form class="admin-row" method="POST" action="{{ route('admin.staff.update',$user) }}">
  @csrf @method('PUT')
  <span>{{ $user->name }}<small>{{ $user->mobile }} · {{ $user->email ?: 'بدون ایمیل' }}</small></span>
  @if($user->is_super_admin)
   <strong>سوپرادمین · محافظت‌شده</strong>
   <input name="bale_user_id" value="{{ $user->bale_user_id }}" maxlength="32" inputmode="numeric" pattern="[0-9]{1,32}" placeholder="شناسه عددی بله">
   <span>فعال</span>
   <button class="button button-dark" type="submit">ذخیره شناسه</button>
  @else
   <select name="role_id">
    <option value="">بدون دسترسی پنل</option>
    @foreach($roles as $role)
    <option value="{{ $role->id }}" @selected($user->roles->contains('id',$role->id))>{{ $role->label }}</option>
    @endforeach
   </select>
   <input name="bale_user_id" value="{{ $user->bale_user_id }}" maxlength="32" inputmode="numeric" pattern="[0-9]{1,32}" placeholder="شناسه عددی بله">
   <label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($user->is_active)> فعال</label>
   <button class="button button-dark" type="submit">ذخیره</button>
  @endif
 </form>
@empty
 <div class="admin-row"><span>کاربری با این مشخصات پیدا نشد.</span></div>
@endforelse
