<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AdminOtpMail;
use App\Models\Admin;
use App\Models\AdminOtp;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AdminAuthController extends Controller
{
    /**
     * POST /api/admin/login/send-otp
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:150',
        ]);

        $email = strtolower(trim($validated['email']));
        $admin = Admin::whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        if (!$admin) {
            return response()->json([
                'success' => false,
                'message' => 'این ایمیل در لیست مدیران سیستم ثبت نشده است.',
            ], 403);
        }

        // غیرفعال کردن کدهای قبلی مصرف‌نشده این ایمیل
        AdminOtp::where('email', $admin->email)
            ->where('is_used', false)
            ->update(['is_used' => true]);

        $code = (string) random_int(100000, 999999);

        AdminOtp::create([
            'email'      => $admin->email,
            'code'       => $code,
            'expires_at' => Carbon::now()->addMinutes(3),
            'is_used'    => false,
        ]);

        try {
            Mail::to($admin->email)->send(new AdminOtpMail($code, $admin->name));
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'خطا در ارسال ایمیل کد تایید. تنظیمات SMTP سرور را بررسی کنید.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'کد تایید ۶ رقمی به ایمیل شما ارسال شد.',
        ]);
    }

    /**
     * POST /api/admin/login/verify-otp
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email|max:150',
            'code'  => 'required|digits:6',
        ]);

        $email = strtolower(trim($validated['email']));
        $admin = Admin::whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        if (!$admin) {
            return response()->json([
                'success' => false,
                'message' => 'دسترسی غیرمجاز.',
            ], 403);
        }

        $token = DB::transaction(function () use ($admin, $validated) {
            $otp = AdminOtp::where('email', $admin->email)
                ->where('code', $validated['code'])
                ->where('is_used', false)
                ->where('expires_at', '>', Carbon::now())
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if (!$otp) {
                return null;
            }

            $otp->update(['is_used' => true]);

            return $admin->createToken('vizotag_admin_token', ['admin'], Carbon::now()->addDays(7))->plainTextToken;
        });

        if (!$token) {
            return response()->json([
                'success' => false,
                'message' => 'کد تایید نامعتبر یا منقضی شده است.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'token'   => $token,
            'user'    => [
                'id'    => $admin->id,
                'name'  => $admin->name,
                'email' => $admin->email,
            ],
        ]);
    }
}