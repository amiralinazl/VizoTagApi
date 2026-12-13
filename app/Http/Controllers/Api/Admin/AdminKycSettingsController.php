<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DiscountCode;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminKycSettingsController extends Controller
{
    /**
     * ۵.۱. دریافت تنظیمات تعرفه و لیست کدهای تخفیف
     * GET /api/admin/kyc-settings
     */
    public function index(): JsonResponse
    {
        $baseAmount = Setting::getInt(
            'kyc_activation_fee',
            (int) config('vizotag.kyc_activation_fee', 1500000)
        );

        $discounts = DiscountCode::orderByDesc('id')->get()->map(function (DiscountCode $item) {
            return [
                'id'         => $item->id,
                'code'       => $item->code,
                'percent'    => (int) ($item->percent ?? 0),
                'max_uses'   => $item->max_uses,
                'used_count' => (int) $item->used_count,
                'expires_at' => $item->expires_at ? $this->toJalaliDate($item->expires_at) : null,
                'is_active'  => (bool) $item->is_active,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'base_amount'    => $baseAmount,
                'discount_codes' => $discounts,
            ],
        ]);
    }

    /**
     * ۵.۲. بروزرسانی قیمت پایه احراز هویت
     * POST /api/admin/kyc-settings/price
     */
    public function updatePrice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'base_amount' => 'required|integer|min:1000',
        ]);

        Setting::setVal('kyc_activation_fee', (int) $validated['base_amount']);

        return response()->json([
            'success' => true,
            'message' => 'تعرفه پایه با موفقیت ذخیره شد.',
        ]);
    }

    /**
     * ۵.۳. ایجاد کد تخفیف درصدی جدید
     * POST /api/admin/kyc-discounts
     */
    public function storeDiscount(Request $request): JsonResponse
    {
        $normalizedCode = strtoupper(trim((string) $request->input('code')));
        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'code'       => [
                'required',
                'string',
                'max:50',
                Rule::unique('discount_codes', 'code'),
            ],
            'percent'    => 'required|integer|min:1|max:100',
            'max_uses'   => 'nullable|integer|min:1',
            'expires_at' => 'nullable|string|max:20',
        ]);

        $expiresAtCarbon = null;
        if (!empty($validated['expires_at'])) {
            $expiresAtCarbon = $this->parseJalaliOrGregorianEndOfDay($validated['expires_at']);
            if (!$expiresAtCarbon) {
                return response()->json([
                    'success' => false,
                    'message' => 'فرمت تاریخ انقضا معتبر نیست (نمونه صحیح: 1405/12/29).',
                ], 422);
            }
        }

        $discount = DiscountCode::create([
            'code'       => $validated['code'],
            'title'      => "تخفیف {$validated['percent']} درصدی فعال‌سازی",
            'percent'    => (int) $validated['percent'],
            'max_uses'   => $validated['max_uses'] ?? null,
            'used_count' => 0,
            'expires_at' => $expiresAtCarbon,
            'is_active'  => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'کد تخفیف جدید با موفقیت ایجاد شد.',
            'data'    => [
                'id'         => $discount->id,
                'code'       => $discount->code,
                'percent'    => (int) $discount->percent,
                'max_uses'   => $discount->max_uses,
                'used_count' => 0,
                'expires_at' => $discount->expires_at ? $this->toJalaliDate($discount->expires_at) : null,
                'is_active'  => (bool) $discount->is_active,
            ],
        ], 201);
    }

    /**
     * ۵.۴. تغییر وضعیت فعال/غیرفعال کد تخفیف
     * POST /api/admin/kyc-discounts/{id}/toggle
     */
    public function toggleDiscount(int $id): JsonResponse
    {
        $discount = DiscountCode::find($id);

        if (!$discount) {
            return response()->json([
                'success' => false,
                'message' => 'کد تخفیف موردنظر یافت نشد.',
            ], 404);
        }

        $discount->update([
            'is_active' => !$discount->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => $discount->is_active ? 'کد تخفیف فعال شد.' : 'کد تخفیف غیرفعال شد.',
            'data'    => [
                'id'        => $discount->id,
                'is_active' => (bool) $discount->is_active,
            ],
        ]);
    }

    /**
     * ۵.۴. حذف کد تخفیف
     * DELETE /api/admin/kyc-discounts/{id}
     */
    public function destroyDiscount(int $id): JsonResponse
    {
        $discount = DiscountCode::find($id);

        if (!$discount) {
            return response()->json([
                'success' => false,
                'message' => 'کد تخفیف موردنظر یافت نشد.',
            ], 404);
        }

        $discount->delete();

        return response()->json([
            'success' => true,
            'message' => 'کد تخفیف با موفقیت حذف شد.',
        ]);
    }

    /**
     * تبدیل تاریخ شمسی (1405/12/29) یا میلادی به پایان همان روز در تایم‌زون تهران
     */
    private function parseJalaliOrGregorianEndOfDay(string $dateStr): ?Carbon
    {
        $persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $englishDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $clean = str_replace($persianDigits, $englishDigits, trim($dateStr));
        $clean = str_replace('-', '/', $clean);

        if (!preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $clean, $m)) {
            return null;
        }

        $year  = (int) $m[1];
        $month = (int) $m[2];
        $day   = (int) $m[3];

        if ($year >= 1300 && $year <= 1500) {
            [$gy, $gm, $gd] = $this->jalaliToGregorian($year, $month, $day);
            return Carbon::create($gy, $gm, $gd, 23, 59, 59, 'Asia/Tehran');
        }

        return Carbon::create($year, $month, $day, 23, 59, 59, 'Asia/Tehran');
    }

    private function toJalaliDate(Carbon $date): string
    {
        $local = $date->copy()->timezone('Asia/Tehran');
        [$jy, $jm, $jd] = $this->gregorianToJalali($local->year, $local->month, $local->day);
        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    }

    private function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        $jy += 1595;
        $days = -355668 + (365 * $jy) + (((int) ($jy / 33)) * 8) + ((int) ((($jy % 33) + 3) / 4)) + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
        $gy = 400 * ((int) ($days / 146097));
        $days %= 146097;
        if ($days > 36524) {
            $gy += 100 * ((int) (--$days / 36524));
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }
        $gy += 4 * ((int) ($days / 1461));
        $days %= 1461;
        if ($days > 365) {
            $gy += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        $gd = $days + 1;
        $sal_a = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        for ($gm = 0; $gm < 13 && $gd > $sal_a[$gm]; $gm++) {
            $gd -= $sal_a[$gm];
        }
        return [$gy, $gm, $gd];
    }

    private function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365 * $gy) + ((int) (($gy2 + 3) / 4)) - ((int) (($gy2 + 99) / 100)) + ((int) (($gy2 + 399) / 400)) + $gd + $g_d_m[$gm - 1];
        $jy = -1595 + (33 * ((int) ($days / 12053)));
        $days %= 12053;
        $jy += 4 * ((int) ($days / 1461));
        $days %= 1461;
        if ($days > 365) {
            $jy += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + (int) ($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + (int) (($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }
        return [$jy, $jm, $jd];
    }
}