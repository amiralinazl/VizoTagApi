<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\DiscountCode;
use App\Models\KycPayment;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class KycController extends Controller
{
    /**
     * دریافت تعرفه پایه احراز هویت از دیتابیس (با مقدار جایگزین پیش‌فرض)
     */
    private function getKycBaseAmount(): int
    {
        return (int) Setting::where('key', 'kyc_activation_fee')->value('value')
            ?: (int) config('vizotag.kyc_activation_fee', 1500000);
    }

    /**
     * ۰) دریافت تعرفه فعلی احراز هویت (عمومی برای همگام‌سازی خودکار فرانت‌اند)
     * GET /api/auth/kyc/settings
     */
    public function settings(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => [
                'base_amount' => $this->getKycBaseAmount(),
            ],
        ]);
    }

    /**
     * ۱) استعلام وضعیت و بازیابی آخرین مرحله انجام‌شده + تعرفه به‌روز
     * GET /api/auth/kyc/status
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $business = $user->business;

        return response()->json([
            'success' => true,
            'data'    => [
                'is_verified'   => (bool) $user->is_verified,
                'current_step'  => (int) ($user->kyc_step ?? 1),
                'base_amount'   => $this->getKycBaseAmount(),
                'business_name' => $business?->name,
                'slug'          => $business?->slug,
                'city'          => $user->city ?? $business?->city,
                'full_name'     => $user->full_name ?? $user->name,
                'national_code' => $user->national_code,
                'birth_date'    => $user->birth_date,
            ],
        ]);
    }

    /**
     * ۲) ثبت مرحله ۱: اطلاعات کسب‌وکار و رمز عبور
     * POST /api/auth/kyc/step-1
     */
    public function submitStep1(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->is_verified) {
            return response()->json([
                'success' => false,
                'message' => 'حساب شما قبلاً تایید و فعال‌سازی شده است.',
            ], 422);
        }

        $business = $user->business;

        $validated = $request->validate([
            'business_name' => 'required|string|max:150',
            'slug'          => [
                'required',
                'string',
                'regex:/^[a-z0-9][a-z0-9-]{2,29}$/',
                Rule::unique('businesses', 'slug')->ignore($business?->id),
            ],
            'city'          => 'required|string|max:100',
            'password'      => 'required|string|min:6',
        ]);

        DB::transaction(function () use ($user, $business, $validated) {
            if ($business) {
                $business->update([
                    'name' => $validated['business_name'],
                    'slug' => $validated['slug'],
                    'city' => $validated['city'],
                ]);
            } else {
                Business::create([
                    'user_id' => $user->id,
                    'name'    => $validated['business_name'],
                    'slug'    => $validated['slug'],
                    'city'    => $validated['city'],
                ]);
            }

            $user->update([
                'city'     => $validated['city'],
                'password' => Hash::make($validated['password']),
                'kyc_step' => max((int) $user->kyc_step, 2),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات کسب‌وکار با موفقیت ثبت شد.',
            'data'    => [
                'current_step' => (int) $user->fresh()->kyc_step,
            ],
        ]);
    }

    /**
     * ۳) ثبت مرحله ۲: اطلاعات هویتی و استعلام شاهکار
     * POST /api/auth/kyc/step-2
     */
    public function submitStep2(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->is_verified) {
            return response()->json([
                'success' => false,
                'message' => 'هویت شما قبلاً تایید شده است.',
            ], 422);
        }

        if ((int) $user->kyc_step < 2) {
            return response()->json([
                'success' => false,
                'message' => 'ابتدا باید مرحله اول (اطلاعات کسب‌وکار) را تکمیل کنید.',
            ], 422);
        }

        $validated = $request->validate([
            'full_name'     => 'required|string|max:150',
            'national_code' => [
                'required',
                'digits:10',
                function ($attribute, $value, $fail) {
                    if (!$this->isValidIranianNationalCode($value)) {
                        $fail('کد ملی واردشده معتبر نیست.');
                    }
                },
            ],
            'birth_date'    => 'required|string|max:15',
        ]);

        try {
            $shahkarResponse = Http::timeout(15)->withHeaders([
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . config('vizotag.shahkar.token'),
            ])->post(config('vizotag.shahkar.url'), [
                'nationalCode' => $validated['national_code'],
                'mobile'       => $user->phone,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'خطا در برقراری ارتباط با سامانه استعلام هویت (شاهکار). لطفاً مجدداً تلاش کنید.',
            ], 502);
        }

        $shahkarData = $shahkarResponse->json();

        if (!$shahkarResponse->successful() || !isset($shahkarData['success']) || $shahkarData['success'] !== true) {
            return response()->json([
                'success' => false,
                'message' => $shahkarData['message'] ?? 'خطا در ارتباط با سامانه استعلام هویت (شاهکار). لطفاً مجدداً تلاش کنید.',
            ], 422);
        }

        if (($shahkarData['data'] ?? false) !== true) {
            return response()->json([
                'success' => false,
                'message' => 'کد ملی واردشده با مالک شماره موبایل ثبت‌نام‌شده مطابقت ندارد.',
            ], 422);
        }

        $user->update([
            'full_name'     => $validated['full_name'],
            'name'          => $validated['full_name'],
            'national_code' => $validated['national_code'],
            'birth_date'    => $validated['birth_date'],
            'kyc_step'      => max((int) $user->kyc_step, 3),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'هویت شما و مطابقت کد ملی با شماره موبایل تایید شد.',
            'data'    => [
                'current_step' => (int) $user->kyc_step,
            ],
        ]);
    }

    /**
     * ۴) بررسی اعتبار کد تخفیف در مرحله ۳
     * POST /api/auth/kyc/check-discount
     */
    public function checkDiscount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code'        => 'required|string|max:50',
            'base_amount' => 'nullable|integer|min:0',
        ]);

        // مبلغ پایه همیشه به صورت امن از دیتابیس خوانده می‌شود
        $serverBaseAmount = $this->getKycBaseAmount();
        $normalizedCode   = strtoupper(trim($validated['code']));

        $discount = DiscountCode::whereRaw('UPPER(code) = ?', [$normalizedCode])->first();

        if (!$discount) {
            return response()->json([
                'success' => false,
                'message' => 'کد تخفیف واردشده معتبر نیست.',
            ], 422);
        }

        $calculated = $discount->calculateForBaseAmount($serverBaseAmount);

        if (!$calculated) {
            return response()->json([
                'success' => false,
                'message' => 'این کد تخفیف منقضی شده، غیرفعال است یا سقف استفاده آن تکمیل شده است.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'data'    => $calculated,
        ]);
    }

    /**
     * ۵) ثبت مرحله ۳: تایید قوانین، محاسبه امن کد تخفیف و اتصال به درگاه پرداخت
     * POST /api/auth/kyc/step-3/pay
     */
    public function initiatePayment(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->is_verified) {
            return response()->json([
                'success' => false,
                'message' => 'حساب شما قبلاً فعال‌سازی شده است.',
            ], 422);
        }

        if ((int) $user->kyc_step < 3) {
            return response()->json([
                'success' => false,
                'message' => 'ابتدا باید مراحل قبلی احراز هویت را تکمیل کنید.',
            ], 422);
        }

        $validated = $request->validate([
            'accepted_rules' => 'required|accepted',
            'discount_code'  => 'nullable|string|max:50',
        ]);

        $user->update([
            'accepted_rules_at' => Carbon::now(),
        ]);

        // مبلغ پایه به‌روزشده از دیتابیس خوانده می‌شود
        $amountInToman  = $this->getKycBaseAmount();
        $discountCodeId = null;

        if (!empty($validated['discount_code'])) {
            $normalizedCode = strtoupper(trim($validated['discount_code']));
            $discount = DiscountCode::whereRaw('UPPER(code) = ?', [$normalizedCode])->first();

            if (!$discount) {
                return response()->json([
                    'success' => false,
                    'message' => 'کد تخفیف واردشده معتبر نیست.',
                ], 422);
            }

            $calculated = $discount->calculateForBaseAmount($amountInToman);

            if (!$calculated) {
                return response()->json([
                    'success' => false,
                    'message' => 'کد تخفیف واردشده غیرفعال، منقضی یا تکمیل ظرفیت شده است.',
                ], 422);
            }

            $amountInToman  = (int) $calculated['final_amount'];
            $discountCodeId = $discount->id;
        }

        // در صورت تخفیف ۱۰۰٪ و مبلغ نهایی ۰ تومان، فعال‌سازی مستقیم بدون درگاه
        if ($amountInToman <= 0) {
            DB::transaction(function () use ($user, $discountCodeId) {
                KycPayment::create([
                    'user_id'          => $user->id,
                    'discount_code_id' => $discountCodeId,
                    'amount'           => 0,
                    'reference_id'     => 'FREE-' . time(),
                    'status'           => 'paid',
                    'paid_at'          => Carbon::now(),
                ]);

                if ($discountCodeId) {
                    DiscountCode::where('id', $discountCodeId)
                        ->lockForUpdate()
                        ->increment('used_count');
                }

                $user->update([
                    'is_verified' => true,
                    'kyc_step'    => 4,
                ]);

                if ($user->business && Schema::hasColumn('businesses', 'is_verified')) {
                    $user->business->update(['is_verified' => true]);
                }
            });

            return response()->json([
                'success'     => true,
                'payment_url' => 'https://vizotag.ir/dashboard/verification?payment=success',
            ]);
        }

        $amountInRials = $amountInToman * 10;

        $payment = KycPayment::create([
            'user_id'          => $user->id,
            'discount_code_id' => $discountCodeId,
            'amount'           => $amountInToman,
            'status'           => 'pending',
        ]);

        $merchantId = config('services.zarinpal.merchant_id');
//        $isSandbox  = config('services.zarinpal.sandbox', false);
        $isSandbox = false;

        $requestUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/request.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/request.json';

        $startPayBase = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/StartPay/'
            : 'https://payment.zarinpal.com/pg/StartPay/';

        try {
            $response = Http::timeout(15)->post($requestUrl, [
                'merchant_id'  => $merchantId,
                'amount'       => $amountInRials,
                'currency'     => 'IRR',
                'description'  => "فعال‌سازی دائمی حساب کسب‌وکار ویزوتگ - کاربر #{$user->id}",
                'callback_url' => route('kyc.payment.callback'),
                'metadata'     => [
                    'mobile' => $user->phone,
                ],
            ]);

            $result = $response->json();

            if (isset($result['data']['code']) && $result['data']['code'] == 100) {
                $authority = $result['data']['authority'];
                $payment->update(['authority' => $authority]);

                return response()->json([
                    'success'     => true,
                    'payment_url' => $startPayBase . $authority,
                ]);
            }

            $payment->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'خطا در اتصال به درگاه پرداخت بانکی.',
            ], 502);
        } catch (\Throwable $e) {
            $payment->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'ارتباط با درگاه پرداخت برقرار نشد. لطفاً مجدداً تلاش کنید.',
            ], 502);
        }
    }

    /**
     * ۶) کال‌بک بازگشت از درگاه پرداخت و افزایش شمارنده کد تخفیف
     * GET /api/auth/kyc/payment/callback
     */
    public function paymentCallback(Request $request): RedirectResponse
    {
        $authority = $request->query('Authority');
        $status    = $request->query('Status');

        if (empty($authority)) {
            return redirect('https://vizotag.ir/dashboard/verification?payment=failed');
        }

        $payment = KycPayment::where('authority', $authority)->first();

        if (!$payment) {
            return redirect('https://vizotag.ir/dashboard/verification?payment=failed');
        }

        if ($payment->status === 'paid') {
            return redirect('https://vizotag.ir/dashboard/verification?payment=success');
        }

        if ($status !== 'OK') {
            $payment->update(['status' => 'failed']);
            return redirect('https://vizotag.ir/dashboard/verification?payment=failed');
        }

        $merchantId    = config('services.zarinpal.merchant_id');
        $isSandbox     = config('services.zarinpal.sandbox', false);
        $amountInRials = (int) ($payment->amount * 10);

        $verifyUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/verify.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/verify.json';

        try {
            $response = Http::timeout(15)->post($verifyUrl, [
                'merchant_id' => $merchantId,
                'amount'      => $amountInRials,
                'authority'   => $authority,
            ]);

            $result = $response->json();

            if (isset($result['data']['code']) && in_array($result['data']['code'], [100, 101])) {
                $refId = (string) $result['data']['ref_id'];

                DB::transaction(function () use ($payment, $refId) {
                    $lockedPayment = KycPayment::where('id', $payment->id)->lockForUpdate()->first();

                    if ($lockedPayment->status === 'paid') {
                        return;
                    }

                    $lockedPayment->update([
                        'status'       => 'paid',
                        'reference_id' => $refId,
                        'paid_at'      => Carbon::now(),
                    ]);

                    if ($lockedPayment->discount_code_id) {
                        DiscountCode::where('id', $lockedPayment->discount_code_id)
                            ->lockForUpdate()
                            ->increment('used_count');
                    }

                    $user = $lockedPayment->user;
                    $user->update([
                        'is_verified' => true,
                        'kyc_step'    => 4,
                    ]);

                    if ($user->business && Schema::hasColumn('businesses', 'is_verified')) {
                        $user->business->update(['is_verified' => true]);
                    }
                });

                return redirect('https://vizotag.ir/dashboard/verification?payment=success');
            }
        } catch (\Throwable $e) {
            // خطا در ارتباط با سرویس وریفای زرین‌پال
        }

        $payment->update(['status' => 'failed']);
        return redirect('https://vizotag.ir/dashboard/verification?payment=failed');
    }

    /**
     * اعتبارسنجی الگوریتم کد ملی ایران
     */
    private function isValidIranianNationalCode(string $code): bool
    {
        if (!preg_match('/^\d{10}$/', $code) || preg_match('/^(\d)\1{9}$/', $code)) {
            return false;
        }

        $check = (int) $code[9];
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += ((int) $code[$i]) * (10 - $i);
        }

        $remainder = $sum % 11;
        return ($remainder < 2 && $check === $remainder) || ($remainder >= 2 && $check === (11 - $remainder));
    }
}