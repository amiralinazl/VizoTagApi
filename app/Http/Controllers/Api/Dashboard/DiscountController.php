<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscountController extends Controller
{
    /**
     * بررسی و اعتبارسنجی کد تخفیف
     * POST /api/dashboard/discount/validate
     */
    public function validateCoupon(Request $request): JsonResponse
    {
        $request->validate([
            'code'    => 'required|string|max:50',
            'plan_id' => 'required|string|max:50',
        ], [
            'code.required'    => 'وارد کردن کد تخفیف الزامی است.',
            'plan_id.required' => 'شناسه پلن الزامی است.',
        ]);

        $code = trim($request->input('code'));
        $requestedPlanId = trim($request->input('plan_id'));

        // ۱. جستجوی بدون حساسیت به حروف کوچک و بزرگ (Case-Insensitive) با trim
        $coupon = Coupon::whereRaw('LOWER(TRIM(code)) = ?', [strtolower($code)])
            ->where(function ($q) {
                // اطمینان از فعال بودن (1 یا true)
                $q->where('is_active', true)->orWhere('is_active', 1);
            })
            ->where(function ($q) {
                // بررسی تاریخ انقضا (در صورت null بودن یا آینده بودن معتبر است)
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', \Carbon\Carbon::now());
            })
            ->first();

        if (!$coupon) {
            return response()->json([
                'success' => false,
                'message' => 'کد تخفیف وارد شده معتبر نیست یا منقضی شده است.',
            ], 422);
        }

        // ۲. بررسی سقف تعداد استفاده
        if (isset($coupon->max_uses) && $coupon->max_uses > 0 && ($coupon->used_count ?? 0) >= $coupon->max_uses) {
            return response()->json([
                'success' => false,
                'message' => 'ظرفیت استفاده از این کد تخفیف تکمیل شده است.',
            ], 422);
        }

        // ۳. بررسی شرط پلن (تطابق پلن یا عمومی بودن)
        if (!is_null($coupon->plan_id) && $coupon->plan_id !== '' && $coupon->plan_id !== $requestedPlanId) {
            return response()->json([
                'success' => false,
                'message' => 'این کد تخفیف برای پلن انتخابی شما معتبر نیست.',
            ], 422);
        }

        // استخراج مقدار درصد یا مبلغ ثابت
        $percent = $coupon->discount_percent ?? ($coupon->percent ?? null);
        $amount = $coupon->amount ?? null;

        return response()->json([
            'success' => true,
            'message' => 'کد تخفیف با موفقیت اعمال شد.',
            'data'    => [
                'code'         => $coupon->code,
                'percent'      => $percent ? (int) $percent : null,
                'amount'       => $amount ? (int) $amount : null,
                'max_discount' => $coupon->max_discount ? (int) $coupon->max_discount : null,
            ],
        ], 200);
    }
}