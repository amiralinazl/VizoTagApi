<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\BusinessResource;
use App\Models\Business;
use Illuminate\Http\JsonResponse;

class BusinessController extends Controller
{
    public function show(string $slug): JsonResponse
    {
        $business = Business::with(['products', 'services'])
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار مورد نظر یافت نشد.',
            ], 404, [], JSON_UNESCAPED_UNICODE);
        }

        // تبدیل ریسورس به آرایه و ارسال با فلگ یونیکد
        return response()->json([
            'success' => true,
            'data'    => (new BusinessResource($business))->resolve(),
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
