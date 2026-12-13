<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PhysicalTag;
use App\Models\TagScan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagResolverController extends Controller
{
    /**
     * استعلام عمومی کارت و ثبت خودکار اسکن فیزیکی
     * GET /api/tags/resolve/{tag_code}
     */
    public function resolve(Request $request, string $tag_code): JsonResponse
    {
        // ابتدا جستجو در جدول تگ‌های فیزیکی
        $tag = PhysicalTag::with('business')->where('tag_code', $tag_code)->first();

        $business = null;
        if ($tag && $tag->status === 'active' && $tag->business) {
            $business = $tag->business;
        } else {
            // پشتیبانی از ثبت‌های مستقیم قبلی در جدول businesses
            $business = Business::where('tag_code', $tag_code)->first();
        }

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کارت یا تگ هوشمند در سامانه یافت نشد یا هنوز فعال نشده است.',
            ], 404);
        }

        // --- ثبت اسکن فیزیکی با کنترل ضد اسپم ---
        $ip = $request->ip();
        $today = Carbon::today()->toDateString();

        // اگر همین آی‌پی در ۳ دقیقه اخیر همین کارت را لمس کرده، شمرده نشود (اسپم نشدن رفرش)
        $recentlyScanned = TagScan::where('business_id', $business->id)
            ->where('tag_code', $tag_code)
            ->where('ip_address', $ip)
            ->where('created_at', '>=', Carbon::now()->subMinutes(3))
            ->exists();

        if (!$recentlyScanned) {
            TagScan::create([
                'business_id'  => $business->id,
                'tag_code'     => $tag_code,
                'ip_address'   => $ip,
                'scanned_date' => $today,
            ]);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'tag_code'      => $tag_code,
                'business_id'   => $business->id,
                'slug'          => $business->slug,
                'business_name' => $business->name ?? $business->display_name,
            ],
        ], 200);
    }
}