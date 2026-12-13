<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // ۱. تنظیم طول پیش‌فرض رشته‌ها برای جلوگیری از خطای ایندکس در MySQL هاست اشتراکی
        Schema::defaultStringLength(191);

        // ۲. اجبار به تولید لینک‌های HTTPS در محیط عملیاتی (برای عکس‌ها و استوریج)
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // ۳. نرخ پیش‌فرض عمومی API لاراول (پشتیبان)
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(100)->by($request->user()?->id ?: $request->ip());
        });

        // ۴. محدودیت روت‌های عمومی (مشاهده کارت ویزیت و تگ NFC) -> ۱۲۰ درخواست در دقیقه
        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip())->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'تعداد درخواست‌های شما بیش از حد مجاز است. لطفاً کمی صبر کنید.'
                ], 429);
            });
        });

        // ۵. محدودیت داشبورد کاربران و ادمین -> ۱۸۰ درخواست در دقیقه بر اساس ID کاربر
        RateLimiter::for('dashboard-api', function (Request $request) {
            return Limit::perMinute(180)->by($request->user()?->id ?: $request->ip())->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'تعداد درخواست‌های ارسالی بیش از حد مجاز است. لطفاً چند ثانیه صبر کنید.'
                ], 429);
            });
        });

        // ۶. محدودیت بخش احراز هویت و OTP کاربران -> ۲۰ تلاش در دقیقه
        RateLimiter::for('auth-api', function (Request $request) {$key = $request->input('phone') ?:$request->ip();
            return Limit::perMinute(20)->by($key)->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'تعداد تلاش‌های ورود بیش از حد مجاز است. لطفاً ۱ دقیقه دیگر تلاش کنید.'
                ], 429);
            });
        });

        // ۷. محدودیت اختصاصی ورود به پنل مدیریت (ضد Brute Force) -> ۱۰ تلاش در دقیقه
        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip())->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'تعداد تلاش‌های ناموفق ورود به مدیریت بیش از حد مجاز است. لطفاً ۱ دقیقه صبر کنید.'
                ], 429);
            });
        });
    }
}