<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\OtpCode;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /**
     * ۱. بررسی شماره موبایل و تصمیم‌گیری برای ارسال OTP
     * POST /api/auth/check-phone
     */
    /**
     * ۱. بررسی شماره موبایل و تصمیم‌گیری برای ارسال OTP
     * POST /api/auth/check-phone
     */
    public function checkPhone(Request $request): JsonResponse
    {
        $request->validate([
            'phone'  => 'required|string|regex:/^09[0-9]{9}$/',
            'action' => 'nullable|string',
        ], [
            'phone.required' => 'شماره موبایل الزامی است.',
            'phone.regex'    => 'فرمت شماره موبایل نامعتبر است.',
        ]);

        $phone = $request->input('phone');
        $isOtpRequested = $request->input('action') === 'send_otp';

        $user = User::where('phone', $phone)->first();
        $userExists = (bool) $user;

        // ۱. اگر کاربر قبلاً ثبت‌نام کرده و دکمه "ورود با پیامک" را نزده، فرم رمز عبور را باز کن
        if ($userExists && !$isOtpRequested) {
            return response()->json([
                'success' => true,
                'exists'  => true,
                'message' => 'کاربر در سیستم موجود است. لطفاً رمز عبور را وارد کنید.',
            ], 200);
        }

        // ۲. بررسی ارسال مجدد فقط در صورتی که رکورد OTP در کمتر از ۶۰ ثانیه گذشته ساخته/آپدیت شده باشد
        $recentOtp = OtpCode::where('phone', $phone)
            ->where('updated_at', '>=', Carbon::now()->subSeconds(60))
            ->first();

        if ($recentOtp) {
            $secondsPassed = Carbon::parse($recentOtp->updated_at)->diffInSeconds(Carbon::now());
            $secondsRemaining =round(max(1, 60 - $secondsPassed));

            return response()->json([
                'success'           => false,
                'message'           => "کد تایید اخیراً ارسال شده است. لطفاً {$secondsRemaining} ثانیه دیگر مجدداً تلاش کنید.",
                'seconds_remaining' => $secondsRemaining,
            ], 429);
        }

        // ۳. تولید کد تصادفی ۵ رقمی
        $otp = (string) random_int(10000, 99999);

        // بروزرسانی یا ثبت کد جدید با انقضای ۲ دقیقه‌ای
        OtpCode::updateOrCreate(
            ['phone' => $phone],
            [
                'code'       => $otp,
                'expires_at' => Carbon::now()->addMinutes(2),
                'updated_at' => Carbon::now(),
            ]
        );

        // ۴. ارسال پیامک اعتبارسنجی
        $this->sendSmsOtp($phone, $otp);

        return response()->json([
            'success' => true,
            'exists'  => $userExists,
            'message' => 'کد تایید ۵ رقمی پیامک شد.',
        ], 200);
    }

    /**
     * ۲. ورود کاربران با رمز عبور
     * POST /api/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'phone'             => 'required|string|regex:/^09[0-9]{9}$/',
            'password'          => 'required|string',
        ], [
            'phone.required'    => 'شماره موبایل الزامی است.',
            'phone.regex'       => 'شماره موبایل نامعتبر است.',
            'password.required' => 'رمز عبور الزامی است.',
        ]);

        $user = User::where('phone', $request->input('phone'))->first();

        if (!$user || !Hash::check($request->input('password'), $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'شماره موبایل یا رمز عبور اشتباه است.',
            ], 401);
        }

        // تنظیم توکن معتبر ۳۰ روزه برای جلوگیری از Expire شدن زودهنگام
        $token = $user->createToken('auth-token', ['*'], Carbon::now()->addDays(30))->plainTextToken;
        $business = $user->business;

        return response()->json([
            'success'     => true,
            'token'       => $token,
            'is_verified' => (bool) $user->is_verified,
            'user'        => [
                'id'          => $user->id,
                'phone'       => $user->phone,
                'name'        => $user->name,
                'is_verified' => (bool) $user->is_verified,
            ],
            'business'    => $business ? [
                'id'          => $business->id,
                'name'        => $business->name,
                'slug'        => $business->slug,
                'logo'        => $this->formatLogoUrl($business->logo),
                'is_verified' => (bool) $user->is_verified,
            ] : null,
        ], 200);
    }

    /**
     * ۳. اعتبارسنجی کد ۵ رقمی و لاگین / ثبت‌نام
     * POST /api/auth/verify-otp
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|regex:/^09[0-9]{9}$/',
            'code'  => 'required|string|digits:5',
        ], [
            'phone.required' => 'شماره موبایل الزامی است.',
            'phone.regex'    => 'فرمت شماره موبایل نامعتبر است.',
            'code.required'  => 'کد تایید الزامی است.',
            'code.digits'    => 'کد تایید باید ۵ رقم باشد.',
        ]);

        $phone = $request->input('phone');
        $code = $request->input('code');

        $otpRecord = OtpCode::where('phone', $phone)
            ->where('code', $code)
            ->where('expires_at', '>', Carbon::now())
            ->first();

        if (!$otpRecord) {
            return response()->json([
                'success' => false,
                'message' => 'کد وارد شده نامعتبر است یا منقضی شده است.',
            ], 422);
        }

        // حذف کد مصرف‌شده
        $otpRecord->delete();

        // دریافت یا ایجاد کاربر
        $user = User::firstOrCreate(
            ['phone' => $phone],
            [
                'name'        => 'کاربر جدید',
                'password'    => Hash::make(Str::random(16)),
                'is_verified' => false,
                'role'        => 'user',
            ]
        );

        $token = $user->createToken('auth-token', ['*'], Carbon::now()->addDays(30))->plainTextToken;
        $business = $user->business;

        return response()->json([
            'success'  => true,
            'token'    => $token,
            'user'     => [
                'id'          => $user->id,
                'phone'       => $user->phone,
                'name'        => $user->name,
                'is_verified' => (bool) $user->is_verified,
            ],
            'business' => $business ? [
                'id'          => $business->id,
                'name'        => $business->name,
                'slug'        => $business->slug,
                'logo'        => $this->formatLogoUrl($business->logo),
                'is_verified' => (bool) $user->is_verified,
            ] : null,
        ], 200);
    }

    /**
     * ۴. تکمیل احراز هویت
     * POST /api/auth/complete-kyc
     */
    public function completeKyc(Request $request): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'full_name'     => 'required|string|max:190',
            'national_code' => 'required|string|digits:10',
            'business_name' => 'required|string|max:190',
            'password'      => 'required|string|min:6',
            'city'          => 'nullable|string|max:100',
            'birth_date'    => 'nullable|string|max:20',
            'slug'          => 'nullable|string|max:190',
        ], [
            'national_code.digits' => 'کد ملی باید دقیقاً ۱۰ رقم باشد.',
            'password.min'         => 'رمز عبور باید حداقل ۶ کاراکتر باشد.',
        ]);

        $user->update([
            'name'          => $request->input('full_name'),
            'national_code' => $request->input('national_code'),
            'city'          => $request->input('city'),
            'birth_date'    => $request->input('birth_date'),
            'password'      => Hash::make($request->input('password')),
            'is_verified'   => true,
        ]);

        $rawSlug = $request->filled('slug')
            ? $request->input('slug')
            : $request->input('business_name');

        $baseSlug = preg_replace('/\s+/u', '-', trim($rawSlug));
        $baseSlug = preg_replace('/[^\p{L}\p{N}\-_]+/u', '', $baseSlug);

        if (empty($baseSlug)) {
            $baseSlug = 'business-' . $user->id;
        }

        $uniqueSlug = $baseSlug;
        $counter = 1;

        while (Business::where('slug', $uniqueSlug)->where('user_id', '!=', $user->id)->exists()) {
            $uniqueSlug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $business = Business::updateOrCreate(
            ['user_id' => $user->id],
            [
                'name'         => $request->input('business_name'),
                'display_name' => $request->input('business_name'),
                'slug'         => $uniqueSlug,
                'is_public'    => true,
                'theme'        => 'classic_dark',
            ]
        );

        return response()->json([
            'success'  => true,
            'message'  => 'اطلاعات هویتی تایید و صفحه کسب‌وکار فعال شد.',
            'business' => [
                'id'          => $business->id,
                'name'        => $business->name,
                'slug'        => $business->slug,
                'is_verified' => true,
            ],
        ], 200);
    }

    /**
     * ۵. خروج
     * POST /api/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'خروج با موفقیت انجام شد.',
        ], 200);
    }

    /**
     * فرمت‌‌دهی آدرس تصویر لوگو
     */
    protected function formatLogoUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return url('storage/' . ltrim($path, '/'));
    }

    /**
     * ارسال پیامک OTP از طریق SMS.ir
     */
    protected function sendSmsOtp(string $phone, string $code): void
    {
        try {
            $apiKey = env('SMSIR_API_KEY' , 'vropfehLrfTy9lAgZ0oU5JewfhMVnVsHB5oeWgNw6Xqsl8Oi');
            $templateId = (int) env('SMSIR_TEMPLATE_ID' , '576237');

            if (!$apiKey || $templateId <= 0) {
                Log::warning('SMS.ir configuration (API key or Template ID) is missing or invalid.');
                return;
            }

            $response = Http::withHeaders([
                'x-api-key'    => $apiKey,
                'ACCEPT'       => 'application/json',
                'Content-Type' => 'application/json',
            ])->timeout(6)->post('https://api.sms.ir/v1/send/verify', [
                'mobile'     => $phone,
                'templateId' => $templateId,
                'parameters' => [
                    [
                        'name'  => 'CODE',
                        'value' => $code,
                    ]
                ],
            ]);

            if (!$response->successful()) {
                Log::error('SMS.ir delivery error: ' . $response->status() . ' - ' . $response->body());
            }
        } catch (\Throwable $e) {
            Log::error('SMS sending failed: ' . $e->getMessage());
        }
    }
}