<?php
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Artisan::command('store:about',function(){ $this->comment('Cosmetic Store - Laravel storefront'); })->purpose('Display store project information');
Artisan::command('store:make-admin',function(){
 $name=trim((string)$this->ask('نام مدیر'));$mobile=trim((string)$this->ask('شماره موبایل مدیر'));
 if($name===''||!preg_match('/^09[0-9]{9}$/',$mobile)){ $this->error('نام و شماره موبایل معتبر وارد کنید.');return 1; }
 if(User::where('mobile',$mobile)->exists()){ $this->error('این شماره قبلاً ثبت شده است.');return 1; }
 $password=$this->secret('رمز عبور (حداقل 12 کاراکتر)');
 if(strlen((string)$password)<12){$this->error('رمز عبور باید حداقل 12 کاراکتر باشد.');return 1;}
 $isFirstAdmin = !User::where('is_super_admin', true)->exists();
 $user=User::create(['name'=>$name,'mobile'=>$mobile,'password'=>$password,'is_admin'=>$isFirstAdmin,'is_super_admin'=>$isFirstAdmin]);
 if(!$isFirstAdmin&&\Illuminate\Support\Facades\Schema::hasTable('roles')){
  $adminRoleId=\App\Models\Role::where('name','admin')->value('id');
  if($adminRoleId)$user->roles()->sync([$adminRoleId]);
 }
 $this->info($isFirstAdmin?'حساب سوپرادمین با موفقیت ساخته شد.':'حساب مدیر با نقش عملیاتی ساخته شد.');return 0;
})->purpose('Create the first store administrator securely from the command line');

Schedule::call(fn () => app(\App\Services\StockReservationService::class)->releaseExpired())
 ->everyMinute()
 ->name('release-expired-stock-reservations')
 ->withoutOverlapping();

Schedule::call(fn () => App\Models\PhoneVerification::where('expires_at', '<', now()->subDay())->delete())
 ->daily()
 ->name('prune-expired-phone-verifications')
 ->withoutOverlapping();


// Deliver customer SMS notifications deferred during 22:00-08:00 Tehran time.
Schedule::command('notifications:send-queued')->everyMinute()->withoutOverlapping();
