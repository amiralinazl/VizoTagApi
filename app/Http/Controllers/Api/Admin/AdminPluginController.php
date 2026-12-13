<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessStoreOrder;
use App\Models\Plugin;
use App\Models\SmsGlobalSetting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPluginController extends Controller
{
    /**
     * GET /api/admin/plugins
     */
    public function index(): JsonResponse
    {
        $plugins = Plugin::orderBy('id')->get();

        return response()->json([
            'success' => true,
            'data'    => $plugins,
        ]);
    }

    /**
     * POST /api/admin/plugins
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key'          => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', Rule::unique('plugins', 'key')],
            'title'        => 'required|string|max:150',
            'subtitle'     => 'nullable|string|max:255',
            'description'  => 'nullable|string',
            'price'        => 'required|integer|min:0',
            'billing_type' => 'nullable|string|max:100',
            'icon'         => 'nullable|string|max:60',
            'badge'        => 'nullable|string|max:50',
            'is_active'    => 'nullable|boolean',
            'features'     => 'nullable|array',
            'features.*'   => 'string|max:255',
        ]);

        $plugin = Plugin::create([
            'key'          => $validated['key'],
            'title'        => $validated['title'],
            'subtitle'     => $validated['subtitle'] ?? null,
            'description'  => $validated['description'] ?? null,
            'price'        => $validated['price'],
            'billing_type' => $validated['billing_type'] ?? 'دائمی / یک‌بار پرداخت',
            'icon'         => $validated['icon'] ?? 'bi-puzzle-fill',
            'badge'        => $validated['badge'] ?? null,
            'is_active'    => $validated['is_active'] ?? true,
            'features'     => $validated['features'] ?? [],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'افزونه جدید با موفقیت ایجاد شد.',
            'data'    => $plugin,
        ], 201);
    }

    /**
     * POST /api/admin/plugins/{key}
     */
    public function update(Request $request, string $key): JsonResponse
    {
        $plugin = Plugin::where('key', $key)->first();

        if (!$plugin) {
            return response()->json([
                'success' => false,
                'message' => 'افزونه مورد نظر یافت نشد.',
            ], 404);
        }

        $validated = $request->validate([
            'title'        => 'required|string|max:150',
            'subtitle'     => 'nullable|string|max:255',
            'description'  => 'nullable|string',
            'price'        => 'required|integer|min:0',
            'billing_type' => 'nullable|string|max:100',
            'icon'         => 'nullable|string|max:60',
            'badge'        => 'nullable|string|max:50',
            'is_active'    => 'nullable|boolean',
            'features'     => 'nullable|array',
            'features.*'   => 'string|max:255',
        ]);

        $plugin->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'مشخصات افزونه با موفقیت به‌روزرسانی شد.',
            'data'    => $plugin,
        ]);
    }

    /**
     * GET /api/admin/sms-plugin/settings
     * دریافت تعرفه‌های کسر از کیف پول به ازای هر پیامک در پنل ادمین
     */
    public function getSmsSettings(): JsonResponse
    {
        $settings = SmsGlobalSetting::current();

        return response()->json([
            'success' => true,
            'data'    => [
                'owner_new_order_price'          => (int) $settings->owner_new_order_price,
                'customer_new_order_price'       => (int) $settings->customer_new_order_price,
                'customer_order_status_price'    => (int) $settings->customer_order_status_price,
                'promotional_sms_price'          => (int) $settings->promotional_sms_price,
                'min_topup_amount'               => (int) $settings->min_topup_amount,
                'owner_new_order_template_id'    => $settings->owner_new_order_template_id,
                'customer_new_order_template_id' => $settings->customer_new_order_template_id,
                'customer_status_template_id'    => $settings->customer_status_template_id,
                'line_number'                    => $settings->line_number,
            ],
        ]);
    }

    /**
     * POST /api/admin/sms-plugin/settings
     * ویرایش تعرفه هر پیامک و تنظیمات قالب/خط پیامکی توسط ادمین کل
     */
    public function updateSmsSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner_new_order_price'          => 'required|integer|min:0|max:1000000',
            'customer_new_order_price'       => 'required|integer|min:0|max:1000000',
            'customer_order_status_price'    => 'required|integer|min:0|max:1000000',
            'promotional_sms_price'          => 'nullable|integer|min:0|max:1000000',
            'min_topup_amount'               => 'required|integer|min:1000|max:100000000',
            'owner_new_order_template_id'    => 'nullable|integer|min:1',
            'customer_new_order_template_id' => 'nullable|integer|min:1',
            'customer_status_template_id'    => 'nullable|integer|min:1',
            'line_number'                    => 'nullable|string|max:30',
        ]);

        $settings = SmsGlobalSetting::current();
        $settings->update([
            'owner_new_order_price'          => $validated['owner_new_order_price'],
            'customer_new_order_price'       => $validated['customer_new_order_price'],
            'customer_order_status_price'    => $validated['customer_order_status_price'],
            'promotional_sms_price'          => $validated['promotional_sms_price'] ?? $settings->promotional_sms_price,
            'min_topup_amount'               => $validated['min_topup_amount'],
            'owner_new_order_template_id'    => $validated['owner_new_order_template_id'] ?? null,
            'customer_new_order_template_id' => $validated['customer_new_order_template_id'] ?? null,
            'customer_status_template_id'    => $validated['customer_status_template_id'] ?? null,
            'line_number'                    => $validated['line_number'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تعرفه‌ها و تنظیمات افزونه پیامک با موفقیت ذخیره شد.',
            'data'    => $settings,
        ]);
    }

    /**
     * GET /api/admin/vizotag-gateway/settlements
     */
    public function settlements(): JsonResponse
    {
        $orders = BusinessStoreOrder::with(['business.storeOrderSetting'])
            ->where('payment_method', 'vizotag_gateway')
            ->where('payment_status', 'paid')
            ->orderBy('is_settled')
            ->orderByDesc('paid_at')
            ->get();

        $data = $orders->map(function (BusinessStoreOrder $order) {
            $fee = (int) $order->vizotag_fee;
            $total = (int) $order->total_amount;

            return [
                'id'               => $order->id,
                'order_code'       => $order->order_code,
                'business_slug'    => $order->business?->slug,
                'business_name'    => $order->business?->name,
                'settlement_sheba' => $order->business?->storeOrderSetting?->settlement_sheba,
                'total_amount'     => $total,
                'vizotag_fee'      => $fee,
                'net_amount'       => max(0, $total - $fee),
                'is_settled'       => (bool) $order->is_settled,
                'paid_at'          => $order->paid_at ? $order->paid_at->timezone('Asia/Tehran')->format('Y/m/d H:i') : null,
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    /**
     * POST /api/admin/vizotag-gateway/settlements/{orderId}/settle
     */
    public function settle(int $orderId): JsonResponse
    {
        $order = BusinessStoreOrder::where('id', $orderId)
            ->where('payment_method', 'vizotag_gateway')
            ->where('payment_status', 'paid')
            ->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'تراکنش پرداخت‌شده معتبر یافت نشد.',
            ], 404);
        }

        if ($order->is_settled) {
            return response()->json([
                'success' => false,
                'message' => 'این سفارش قبلاً تسویه شده است.',
            ], 422);
        }

        $order->update([
            'is_settled' => true,
            'settled_at' => Carbon::now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'تسویه سفارش با موفقیت ثبت شد.',
        ]);
    }
}
