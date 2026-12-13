<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IsAdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'احراز هویت انجام نشده است.',
            ], 401);
        }

        // ۱. پشتیبانی از توکن‌های جدید پنل ادمین (جدول admins با ورود OTP ایمیلی)
        if ($user instanceof Admin) {
            if (!$user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'حساب مدیریت شما غیرفعال شده است.',
                ], 403);
            }

            return $next($request);
        }

        // ۲. پشتیبانی از ادمین‌های قدیمی جدول users (در صورت وجود)
        if (($user->role ?? null) === 'admin') {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'شما دسترسی مدیریت کل (Admin) ندارید.',
        ], 403);
    }
}