<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\PhysicalTag;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagBindingController extends Controller
{
    /**
     * فعال‌سازی و انتساب تگ به بیزینس به همراه عنوان اختیاری
     * POST /api/dashboard/tags/bind
     */
    public function bind(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'ابتدا باید مشخصات کسب‌وکار خود را تکمیل کنید.',
            ], 404);
        }

        $request->validate([
            'tag_code'        => 'required|string',
            'activation_code' => 'nullable|string',
            'title'           => 'nullable|string|max:100', // مثلاً: استند کانتر
        ]);

        $tag = PhysicalTag::where('tag_code', $request->input('tag_code'))->first();

        if (!$tag) {
            return response()->json([
                'success' => false,
                'message' => 'این شناسه کارت در سامانه معتبر نیست.',
            ], 404);
        }

        if ($tag->status === 'active' && $tag->business_id !== null) {
            return response()->json([
                'success' => false,
                'message' => 'این کارت قبلاً برای کسب‌وکار دیگری فعال شده است.',
            ], 422);
        }

        if ($tag->activation_code && $request->filled('activation_code')) {
            if (strtoupper($tag->activation_code) !== strtoupper($request->input('activation_code'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'کد فعال‌سازی کارت اشتباه است.',
                ], 422);
            }
        }

        // نام پیش‌فرض در صورت خالی بودن
        $defaultTitle = $request->input('title') ?: 'کارت هوشمند ' . ($business->physicalTags()->count() + 1);

        $tag->update([
            'business_id'  => $business->id,
            'title'        => $defaultTitle,
            'status'       => 'active',
            'activated_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'کارت فیزیکی با موفقیت فعال و نام‌گذاری شد.',
            'data'    => [
                'tag_code' => $tag->tag_code,
                'title'    => $tag->title,
                'link'     => 'https://vizotag.ir/link/' . $tag->tag_code,
            ]
        ], 200);
    }

    /**
     * ویرایش نام کارت توسط کاربر
     * PUT /api/dashboard/tags/{tag_code}
     */
    public function updateTitle(Request $request, string $tag_code): JsonResponse
    {
        $business = $request->user()->business;

        $request->validate([
            'title' => 'required|string|max:100',
        ]);

        $tag = PhysicalTag::where('business_id', $business->id)
            ->where('tag_code', $tag_code)
            ->first();

        if (!$tag) {
            return response()->json([
                'success' => false,
                'message' => 'کارت مورد نظر یافت نشد.',
            ], 404);
        }

        $tag->update([
            'title' => $request->input('title'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'عنوان کارت با موفقیت به‌روزرسانی شد.',
            'data'    => [
                'tag_code' => $tag->tag_code,
                'title'    => $tag->title,
            ]
        ], 200);
    }

    /**
     * لیست کارت‌های فیزیکی فعال این بیزینس
     * GET /api/dashboard/tags
     */
    public function myTags(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        $tags = PhysicalTag::where('business_id', $business->id)
            ->latest('activated_at')
            ->get(['id', 'title', 'tag_code', 'status', 'activated_at']);

        return response()->json([
            'success' => true,
            'data'    => $tags,
        ], 200);
    }

    /**
     * قطع اتصال و حذف تگ از پنل کسب‌وکار
     * DELETE /api/dashboard/tags/{tag_code}
     * POST   /api/dashboard/tags/{tag_code}/delete
     */
    public function destroy(Request $request, string $tag_code): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'پروفایل کسب‌وکاری برای این حساب کاربری یافت نشد.',
            ], 404);
        }

        // ۱. پیدا کردن تگ متعلق به همین کسب‌وکار (جلوگیری از دسترسی غیرمجاز به تگ دیگران)
        $tag = PhysicalTag::where('tag_code', $tag_code)
            ->where('business_id', $business->id)
            ->first();

        if (!$tag) {
            return response()->json([
                'success' => false,
                'message' => 'این کارت در لیست تجهیزات متصل به پنل شما یافت نشد یا قبلاً حذف شده است.',
            ], 404);
        }

        // ۲. قطع وابستگی و برگرداندن کارت به حالت خام (قابل اتصال مجدد)
        $tag->update([
            'business_id'  => null,
            'title'        => null,
            'status'       => 'unassigned', // یا 'pending' بسته به پیش‌فرض ستون status در دیتابیس شما
            'activated_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'کارت با موفقیت از پنل شما حذف و اتصال آن قطع گردید.',
        ], 200);
    }
}