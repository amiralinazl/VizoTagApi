<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Auth\AuthenticationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // اطمینان از خواندن صحیح IP پشت پروکسی/کلودفلر
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // مدیریت اختصاصی پاسخ خطاها برای تمامی درخواست‌های API
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'احراز هویت انجام نشده است یا توکن منقضی شده است.',
                ], 401);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'آدرس یا منبع درخواستی در سامانه یافت نشد.',
                ], 404);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'متد ارسالی برای این مسیر مجاز نیست.',
                ], 405);
            }
        });

        // جلوگیری از نمایش خطاهای خام دیتابیس در حالت Production
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (($request->is('api/*') || $request->expectsJson()) && !config('app.debug')) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطایی در پردازش درخواست سمت سرور رخ داد. لطفاً دقایقی دیگر تلاش کنید.',
                ], 500);
            }
        });
    })
    ->booted(function () {
        // ۱. محدودیت روت‌های ورود و ثبت‌نام (ضد اسپم و بروت‌فورس)
        RateLimiter::for('auth-limiter', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip())->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز است. لطفاً یک دقیقه دیگر تلاش کنید.'
                ], 429);
            });
        });

        // ۲. محدودیت روت‌های عمومی API
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    })
    ->create();