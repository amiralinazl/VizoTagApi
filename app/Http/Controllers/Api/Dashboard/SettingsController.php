<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    /**
     * دریافت کل اطلاعات تنظیمات کاربر و بیزینس
     * GET /api/dashboard/settings
     */
    public function getSettings(Request $request): JsonResponse
    {
        $user = $request->user();
        $business = $user->business;

        $lastChange = $user->last_password_change_at
            ? $user->last_password_change_at->format('Y/m/d')
            : 'ثبت نشده';

        $theme  = $business?->theme ?? 'blue';
        $layout = $business?->layout ?? 'vcard';

        return response()->json([
            'success' => true,
            'data'    => [
                'account' => [
                    'fullName'     => $user->name,
                    'username'     => $user->username ?? '',
                    'phone'        => $user->phone,
                    'nationalCode' => $user->national_code ?? '',
                ],
                'theme'    => $theme,
                'layout'   => $layout,
                'business' => $business ? [
                    'id'        => $business->id,
                    'name'      => $business->name,
                    'slug'      => $business->slug,
                    'tag_code'  => $business->tag_code,
                    'theme'     => $theme,
                    'layout'    => $layout,
                    'is_public' => (bool) $business->is_public,
                ] : null,
                'security' => [
                    'lastPasswordChange' => $lastChange,
                ],
                'public_page' => $business ? [
                    'slug'     => $business->slug,
                    'tag_code' => $business->tag_code,
                    'isPublic' => (bool) $business->is_public,
                    'url'      => 'https://vizotag.ir/' . $business->slug,
                    'tag_url'  => 'https://vizotag.ir/link/' . $business->tag_code,
                ] : null,
            ],
        ], 200);
    }

    /**
     * ویرایش مشخصات حساب کاربری (تغییر موبایل فقط از مسیر OTP مجاز است)
     * PUT /api/dashboard/settings/account
     */
    public function updateAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'fullName' => ['required', 'string', 'min:3', 'max:191'],
            'username' => [
                'nullable',
                'string',
                'min:3',
                'max:50',
                'regex:/^[a-zA-Z0-9_\-]+$/',
                Rule::unique('users', 'username')->ignore($user->id),
            ],
        ], [
            'username.regex' => 'نام کاربری تنها می‌تواند شامل حروف انگلیسی، اعداد، خط تیره و زیرخط باشد.',
        ]);

        $updateData = [
            'name' => $validated['fullName'],
        ];

        if (array_key_exists('username', $validated) && $validated['username'] !== null) {
            $updateData['username'] = strtolower($validated['username']);
        }

        $user->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'مشخصات حساب کاربری با موفقیت به‌روزرسانی شد.',
        ], 200);
    }

    /**
     * تغییر تم رنگی صفحه عمومی
     * POST /api/dashboard/settings/theme
     */
    public function updateTheme(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', 'in:blue,emerald,slate,crimson,crystalPurple,luxuryGold'],
        ]);

        $user = $request->user();
        $business = $user->business;

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکار یافت نشد.'], 404);
        }

        if (!$user->is_verified) {
            return response()->json([
                'success' => false,
                'message' => 'برای تغییر تم رنگی ابتدا حساب خود را فعال‌سازی کنید.',
            ], 403);
        }

        $business->update(['theme' => $validated['theme']]);

        return response()->json([
            'success' => true,
            'message' => 'تم رنگی با موفقیت تغییر کرد.',
            'data'    => [
                'theme' => $business->theme,
            ],
        ], 200);
    }

    /**
     * تغییر سبک قالب صفحه عمومی (vcard | store | menu)
     * POST /api/dashboard/settings/layout
     */
    public function updateLayout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'layout' => ['required', 'string', 'in:vcard,store,menu'],
        ]);

        $business = $request->user()->business;
        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار یافت نشد.',
            ], 404);
        }

        $business->update([
            'layout' => $validated['layout'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'سبک قالب صفحه عمومی با موفقیت ذخیره شد.',
            'data'    => [
                'layout' => $business->layout,
            ],
        ], 200);
    }

    /**
     * تغییر وضعیت انتشار و اسلاگ صفحه عمومی
     * PATCH /api/dashboard/settings/public-page
     */
    public function updatePublicPage(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکار یافت نشد.'], 404);
        }

        $validated = $request->validate([
            'slug' => [
                'sometimes',
                'string',
                'min:3',
                'max:50',
                'regex:/^[a-zA-Z0-9_\-]+$/',
                Rule::unique('businesses', 'slug')->ignore($business->id),
            ],
            'isPublic' => ['sometimes', 'boolean'],
        ]);

        $data = [];
        if (array_key_exists('slug', $validated))     $data['slug'] = strtolower($validated['slug']);
        if (array_key_exists('isPublic', $validated)) $data['is_public'] = (bool) $validated['isPublic'];

        $business->update($data);

        return response()->json([
            'success' => true,
            'message' => 'تنظیمات صفحه عمومی با موفقیت به‌روزرسانی شد.',
            'data'    => [
                'slug'     => $business->slug,
                'isPublic' => (bool) $business->is_public,
            ],
        ], 200);
    }

    /**
     * تغییر رمز عبور امن با هشینگ استاندارد و ابطال توکن‌های قدیمی
     * POST /api/dashboard/settings/change-password
     */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword'     => ['required', 'string', Password::min(6)],
        ]);

        $user = $request->user();

        if (!Hash::check($request->currentPassword, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'رمز عبور فعلی نادرست است.',
                'errors'  => [
                    'currentPassword' => ['رمز عبور فعلی مطابقت ندارد.'],
                ],
            ], 422);
        }

        $user->update([
            'password'                => Hash::make($request->newPassword),
            'last_password_change_at' => now(),
        ]);

        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'رمز عبور با موفقیت به‌روزرسانی شد.',
        ], 200);
    }

    /**
     * ارسال تیکت پشتیبانی
     */
    public function storeTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject'    => ['required', 'string', 'max:191'],
            'department' => ['required', 'string', 'in:technical,sales,hardware'],
            'message'    => ['required', 'string', 'max:3000'],
        ]);

        $ticket = $request->user()->tickets()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'تیکت پشتیبانی با موفقیت ارسال شد.',
            'data'    => $ticket,
        ], 201);
    }

    /**
     * حذف دائم حساب کاربری همراه با پاک‌سازی فایل‌های آپلودشده
     * DELETE /api/dashboard/settings/account
     */
    public function deleteAccount(Request $request): JsonResponse
    {
        $request->validate([
            'confirm' => ['required', 'in:حذف حساب'],
        ], [
            'confirm.in' => 'برای تأیید، عبارت "حذف حساب" را به درستی وارد کنید.',
        ]);

        $user = $request->user();
        $business = $user->business;

        // پاک‌سازی فایل‌های آپلودی از هاست قبل از حذف رکوردها
        if ($business) {
            $filesToDelete = array_filter([
                $business->logo,
                $business->cover,
            ]);

            foreach ($business->products as $product) {
                if ($product->image) $filesToDelete[] = $product->image;
            }
            foreach ($business->services as $service) {
                if ($service->image) $filesToDelete[] = $service->image;
            }

            foreach ($filesToDelete as $file) {
                if (Storage::disk('public')->exists($file)) {
                    Storage::disk('public')->delete($file);
                }
            }
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'حساب کاربری شما و تمام اطلاعات مربوطه برای همیشه حذف شد.',
        ], 200);
    }

    /**
     * ۱. ارسال کد تایید واقعی به شماره جدید
     * POST /api/dashboard/settings/request-phone-otp
     */
    public function requestPhoneOtp(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => ['required', 'regex:/^09[0-9]{9}$/'],
        ], [
            'phone.required' => 'شماره موبایل الزامی است.',
            'phone.regex'    => 'فرمت شماره موبایل نامعتبر است (مثال: 09123456789).',
        ]);

        $newPhone = $request->input('phone');
        $currentUser = $request->user();

        if ($currentUser->phone === $newPhone) {
            return response()->json([
                'success' => false,
                'message' => 'این شماره، همان شماره فعال فعلی حساب شماست.',
            ], 422);
        }

        // جلوگیری از ارسال رگبار پیامک (Cooldown ۶۰ ثانیه‌ای)
        $cooldownKey = "change_phone_cooldown_{$currentUser->id}";
        if (Cache::has($cooldownKey)) {
            return response()->json([
                'success' => false,
                'message' => 'کد تایید اخیراً ارسال شده است. لطفاً ۶۰ ثانیه صبر کنید.',
            ], 429);
        }

        $exists = User::where('phone', $newPhone)
            ->where('id', '!=', $currentUser->id)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'این شماره موبایل قبلاً توسط کاربر دیگری ثبت شده است.',
            ], 422);
        }

        $otp = (string) random_int(10000, 99999);

        $cacheKey = "change_phone_otp_{$currentUser->id}_{$newPhone}";
        $attemptsKey = "change_phone_attempts_{$currentUser->id}_{$newPhone}";

        Cache::put($cacheKey, $otp, now()->addMinutes(3));
        Cache::forget($attemptsKey);
        Cache::put($cooldownKey, true, now()->addSeconds(60));

        // ارسال پیامک واقعی با SMS.ir
        try {
            $apiKey     = config('services.smsir.api_key');
            $templateId = (int) config('services.smsir.template_id');

            if ($apiKey && $templateId > 0) {
                $response = Http::withHeaders([
                    'x-api-key'    => $apiKey,
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                ])->timeout(5)->post('https://api.sms.ir/v1/send/verify', [
                    'mobile'     => $newPhone,
                    'templateId' => $templateId,
                    'parameters' => [
                        [
                            'name'  => 'CODE',
                            'value' => $otp,
                        ],
                    ],
                ]);

                if (!$response->successful()) {
                    Log::error('Change Phone SMS Error: ' . $response->body());
                }
            } else {
                Log::warning('SMS.ir config missing in config/services.php');
            }
        } catch (\Throwable $e) {
            Log::error('Change Phone SMS Exception: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'کد تایید ۵ رقمی به شماره جدید ارسال شد.',
        ], 200);
    }

    /**
     * ۲. تایید کد و ذخیره نهایی شماره موبایل (با محدودیت حداکثر ۵ تلاش)
     * POST /api/dashboard/settings/verify-phone-otp
     */
    public function verifyPhoneOtp(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => ['required', 'regex:/^09[0-9]{9}$/'],
            'code'  => 'required|string|size:5',
        ], [
            'phone.required' => 'شماره موبایل الزامی است.',
            'phone.regex'    => 'فرمت شماره موبایل معتبر نیست.',
            'code.required'  => 'کد تایید الزامی است.',
            'code.size'      => 'کد تایید باید ۵ رقم باشد.',
        ]);

        $phone = $request->input('phone');
        $code  = trim($request->input('code'));
        $user  = $request->user();

        $cacheKey    = "change_phone_otp_{$user->id}_{$phone}";
        $attemptsKey = "change_phone_attempts_{$user->id}_{$phone}";

        $cachedOtp = Cache::get($cacheKey);
        $attempts  = (int) Cache::get($attemptsKey, 0);

        if (!$cachedOtp) {
            return response()->json([
                'success' => false,
                'message' => 'کد تایید منقضی شده است. لطفاً مجدداً درخواست کد دهید.',
            ], 422);
        }

        if ($attempts >= 5) {
            Cache::forget($cacheKey);
            Cache::forget($attemptsKey);

            return response()->json([
                'success' => false,
                'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز بود. لطفاً کد جدید درخواست کنید.',
            ], 429);
        }

        if ($cachedOtp !== $code) {
            Cache::put($attemptsKey, $attempts + 1, now()->addMinutes(3));

            return response()->json([
                'success' => false,
                'message' => 'کد تایید وارد شده اشتباه است.',
            ], 422);
        }

        Cache::forget($cacheKey);
        Cache::forget($attemptsKey);

        $user->update(['phone' => $phone]);

        if ($user->business) {
            $user->business->update(['phone' => $phone]);
        }

        return response()->json([
            'success' => true,
            'message' => 'شماره موبایل شما با موفقیت تغییر یافت.',
            'data'    => [
                'phone' => $phone,
            ],
        ], 200);
    }
}