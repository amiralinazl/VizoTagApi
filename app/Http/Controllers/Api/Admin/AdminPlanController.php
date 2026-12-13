<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminPlanController extends Controller
{
    /**
     * ۱. دریافت لیست تمام پلن‌ها برای پنل ادمین
     * GET /api/admin/plans
     */
    public function index(): JsonResponse
    {
        try {
            $plans = Plan::orderBy('id', 'desc')->get()->map(function ($plan) {
                // اطمینان از فرمت آرایه‌ای فیلد features
                $features = $plan->features;
                if (is_string($features)) {
                    $decoded = json_decode($features, true);
                    $features = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
                } elseif (!is_array($features)) {
                    $features = [];
                }

                return [
                    'id'               => (int) $plan->id,
                    'slug'             => (string) ($plan->slug ?? ''),
                    'name'             => (string) ($plan->name ?? ''),
                    'description'      => $plan->description ?? '',
                    'base_price'       => (int) ($plan->base_price ?? 0),
                    'duration_days'    => (int) ($plan->duration_days ?? 30),
                    'discount_percent' => (int) ($plan->discount_percent ?? 0),
                    'popular'          => (bool) ($plan->popular ?? false),
                    'max_products'     => (int) ($plan->max_products ?? 10),
                    'max_services'     => (int) ($plan->max_services ?? 5),
                    'max_customers'    => (int) ($plan->max_customers ?? 50),
                    'theme_access'     => (string) ($plan->theme_access ?? 'basic'),
                    'features'         => $features,
                    'is_active'        => (bool) ($plan->is_active ?? true),
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $plans,
            ], 200);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin Plans Index Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطای سرور: ' . $e->getMessage(),
            ], 500);
        }
    }
    /**
     * ایجاد پلن جدید توسط ادمین
     * POST /admin/plans
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'slug'             => 'required|string|max:50|unique:plans,slug',
            'name'             => 'required|string|max:100',
            'description'      => 'nullable|string',
            'base_price'       => 'required|numeric|min:0',
            'duration_days'    => 'required|integer|min:1',
            'discount_percent' => 'nullable|integer|min:0|max:100',
            'popular'          => 'nullable|boolean',
            'max_products'     => 'required|integer|min:0',
            'max_services'     => 'required|integer|min:0',
            'max_customers'    => 'required|integer|min:0',
            'theme_access'     => 'required|string|in:basic,all',
            'features'         => 'nullable|array',
            'is_active'        => 'nullable|boolean',
        ]);

        $plan = Plan::create([
            'slug'             => strtolower(trim($request->input('slug'))),
            'name'             => $request->input('name'),
            'description'      => $request->input('description'),
            'base_price'       => (int) $request->input('base_price'),
            'duration_days'    => (int) $request->input('duration_days', 30),
            'discount_percent' => (int) $request->input('discount_percent', 0),
            'popular'          => (bool) $request->input('popular', false),
            'max_products'     => (int) $request->input('max_products', 10),
            'max_services'     => (int) $request->input('max_services', 5),
            'max_customers'    => (int) $request->input('max_customers', 50),
            'theme_access'     => $request->input('theme_access', 'basic'),
            'features'         => $request->input('features', []),
            'is_active'        => $request->has('is_active') ? (bool) $request->input('is_active') : true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'پلن با موفقیت ایجاد شد.',
            'data'    => $plan,
        ], 201);
    }

    /**
     * ویرایش پلن
     * PUT /admin/plans/{id}
     */
    public function update(Request $request, $id): JsonResponse
    {
        $plan = Plan::find($id);

        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'پلن مورد نظر یافت نشد.',
            ], 404);
        }

        $request->validate([
            'slug'             => "required|string|max:50|unique:plans,slug,{$plan->id}",
            'name'             => 'required|string|max:100',
            'description'      => 'nullable|string',
            'base_price'       => 'required|numeric|min:0',
            'duration_days'    => 'required|integer|min:1',
            'discount_percent' => 'nullable|integer|min:0|max:100',
            'popular'          => 'nullable|boolean',
            'max_products'     => 'required|integer|min:0',
            'max_services'     => 'required|integer|min:0',
            'max_customers'    => 'required|integer|min:0',
            'theme_access'     => 'required|string|in:basic,all',
            'features'         => 'nullable|array',
            'is_active'        => 'nullable|boolean',
        ]);

        $plan->update([
            'slug'             => strtolower(trim($request->input('slug'))),
            'name'             => $request->input('name'),
            'description'      => $request->input('description'),
            'base_price'       => (int) $request->input('base_price'),
            'duration_days'    => (int) $request->input('duration_days'),
            'discount_percent' => (int) $request->input('discount_percent', 0),
            'popular'          => (bool) $request->input('popular', false),
            'max_products'     => (int) $request->input('max_products'),
            'max_services'     => (int) $request->input('max_services'),
            'max_customers'    => (int) $request->input('max_customers'),
            'theme_access'     => $request->input('theme_access'),
            'features'         => $request->input('features', []),
            'is_active'        => $request->has('is_active') ? (bool) $request->input('is_active') : $plan->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'پلن با موفقیت به‌روزرسانی شد.',
            'data'    => $plan,
        ], 200);
    }

    /**
     * حذف پلن
     * DELETE /admin/plans/{id}
     */
    public function destroy($id): JsonResponse
    {
        $plan = Plan::find($id);

        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'پلن مورد نظر یافت نشد.',
            ], 404);
        }

        $plan->delete();

        return response()->json([
            'success' => true,
            'message' => 'پلن با موفقیت حذف گردید.',
        ], 200);
    }
}