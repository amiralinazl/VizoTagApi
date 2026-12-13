<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminCouponController extends Controller
{
    /**
     * ۱. دریافت لیست کدهای تخفیف
     * GET /api/admin/coupons
     */
    public function index(): JsonResponse
    {
        $coupons = Coupon::latest()->get()->map(function ($coupon) {
            $expiresAt = null;
            if ($coupon->expires_at) {
                $expiresAt = $coupon->expires_at instanceof Carbon
                    ? $coupon->expires_at->format('Y-m-d')
                    : Carbon::parse($coupon->expires_at)->format('Y-m-d');
            }

            return [
                'id'               => $coupon->id,
                'code'             => $coupon->code,
                'discount_percent' => $coupon->discount_percent ?? $coupon->percent,
                'plan_id'          => $coupon->plan_id, // پشتیبانی از پلن اختصاصی یا null (همه پلن‌ها)
                'max_uses'         => $coupon->max_uses,
                'used_count'       => (int) ($coupon->used_count ?? 0),
                'expires_at'       => $expiresAt,
                'is_active'        => (bool) $coupon->is_active,
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $coupons,
        ], 200);
    }

    /**
     * ۲. ایجاد کد تخفیف جدید
     * POST /api/admin/coupons
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'code'             => 'required|string|unique:coupons,code|max:50',
            'discount_percent' => 'required|integer|min:1|max:100',
            'plan_id'          => 'nullable|string|in:normal,professional,special,vip',
            'max_uses'         => 'nullable|integer|min:1',
            'expires_at'       => 'nullable|date',
        ], [
            'code.required'        => 'وارد کردن کد تخفیف الزامی است.',
            'code.unique'          => 'این کد تخفیف قبلاً ثبت شده است.',
            'discount_percent.max' => 'درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.',
            'discount_percent.min' => 'درصد تخفیف باید حداقل ۱ درصد باشد.',
            'plan_id.in'           => 'پلن انتخاب شده نامعتبر است.',
        ]);

        $percent = $request->input('discount_percent');

        $coupon = Coupon::create([
            'code'             => strtoupper(trim($request->input('code'))),
            'discount_percent' => $percent,
            'plan_id'          => $request->filled('plan_id') ? $request->input('plan_id') : null,
            'max_uses'         => $request->input('max_uses'),
            'expires_at'       => $request->input('expires_at'),
            'is_active'        => true,
            'used_count'       => 0,
        ]);

        $expiresAt = null;
        if ($coupon->expires_at) {
            $expiresAt = $coupon->expires_at instanceof Carbon
                ? $coupon->expires_at->format('Y-m-d')
                : Carbon::parse($coupon->expires_at)->format('Y-m-d');
        }

        return response()->json([
            'success' => true,
            'message' => 'کد تخفیف با موفقیت ایجاد شد.',
            'data'    => [
                'id'               => $coupon->id,
                'code'             => $coupon->code,
                'discount_percent' => $coupon->discount_percent,
                'plan_id'          => $coupon->plan_id,
                'max_uses'         => $coupon->max_uses,
                'used_count'       => 0,
                'expires_at'       => $expiresAt,
                'is_active'        => (bool) $coupon->is_active,
            ]
        ], 201);
    }

    /**
     * ۳. تغییر وضعیت فعال/غیرفعال‌سازی کد تخفیف
     * PUT /api/admin/coupons/{id}/status
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        $coupon = Coupon::find($id);

        if (!$coupon) {
            return response()->json([
                'success' => false,
                'message' => 'کد تخفیف یافت نشد.',
            ], 404);
        }

        $request->validate([
            'is_active' => 'required|boolean',
        ]);

        $coupon->update([
            'is_active' => $request->input('is_active'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'وضعیت کد تخفیف با موفقیت تغییر کرد.',
        ], 200);
    }

    /**
     * ۴. حذف کد تخفیف
     * DELETE /api/admin/coupons/{id}
     */
    public function destroy($id): JsonResponse
    {
        $coupon = Coupon::find($id);

        if (!$coupon) {
            return response()->json([
                'success' => false,
                'message' => 'کد تخفیف یافت نشد.',
            ], 404);
        }

        $coupon->delete();

        return response()->json([
            'success' => true,
            'message' => 'کد تخفیف با موفقیت حذف شد.',
        ], 200);
    }
}