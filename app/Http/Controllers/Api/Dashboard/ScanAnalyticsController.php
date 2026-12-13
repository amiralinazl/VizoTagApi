<?php
// reload-cache-v2

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\PhysicalTag;
use App\Models\TagScan;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScanAnalyticsController extends Controller
{
    public function getBusinessScans(Request $request): \Illuminate\Http\JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکار یافت نشد.'], 404);
        }

        $todayStart = \Carbon\Carbon::today();
        $weekStart  = \Carbon\Carbon::now()->subDays(7);
        $monthStart = \Carbon\Carbon::now()->subDays(30);
        $yearStart  = \Carbon\Carbon::now()->subDays(365);

        $baseQuery = \App\Models\TagScan::where('business_id', $business->id);

        // شمارش تجمیعی به ازای هر tag_code در یک کوئری واحد
        $scansByTag = \App\Models\TagScan::where('business_id', $business->id)
            ->selectRaw('tag_code, COUNT(*) as total_scans, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as today_scans', [$todayStart])
            ->groupBy('tag_code')
            ->get()
            ->keyBy('tag_code');

        $tags = \App\Models\PhysicalTag::where('business_id', $business->id)->get();

        $byTags = $tags->map(function ($tag) use ($scansByTag) {
            $stat = $scansByTag->get($tag->tag_code);
            return [
                'tag_code'    => $tag->tag_code,
                'title'       => $tag->title ?: 'تگ هوشمند',
                'today_scans' => (int) ($stat->today_scans ?? 0),
                'total_scans' => (int) ($stat->total_scans ?? 0),
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'data'    => [
                'today'   => (clone $baseQuery)->where('created_at', '>=', $todayStart)->count(),
                'week'    => (clone $baseQuery)->where('created_at', '>=', $weekStart)->count(),
                'month'   => (clone $baseQuery)->where('created_at', '>=', $monthStart)->count(),
                'year'    => (clone $baseQuery)->where('created_at', '>=', $yearStart)->count(),
                'total'   => (clone $baseQuery)->count(),
                'by_tags' => $byTags,
            ],
        ], 200);
    }

    public function getAdminTotalScans(): JsonResponse
    {
        $now = Carbon::now();
        $today    = $now->toDateString();
        $weekAgo  = $now->copy()->subDays(7)->toDateString();
        $monthAgo = $now->copy()->subDays(30)->toDateString();
        $yearAgo  = $now->copy()->subDays(365)->toDateString();

        return response()->json([
            'success' => true,
            'data'    => [
                'today' => TagScan::where('scanned_date', $today)->count(),
                'week'  => TagScan::where('scanned_date', '>=', $weekAgo)->count(),
                'month' => TagScan::where('scanned_date', '>=', $monthAgo)->count(),
                'year'  => TagScan::where('scanned_date', '>=', $yearAgo)->count(),
                'total' => TagScan::count(),
            ]
        ], 200);
    }
}