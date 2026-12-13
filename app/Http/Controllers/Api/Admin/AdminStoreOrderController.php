<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminStoreOrderController extends Controller
{
    /**
     * ویرایش وضعیت سفارش و ثبت کد رهگیری پستی
     * PUT /api/admin/store/orders/{order_number}
     */
    public function update(Request $request, string $order_number): JsonResponse
    {
        $validated = $request->validate([
            'status'               => 'required|in:pending_payment,paid,failed,shipped,delivered,canceled',
            'postal_tracking_code' => 'nullable|string|max:50',
        ]);

        $order = StoreOrder::where('order_number', $order_number)->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'سفارش مورد نظر یافت نشد.',
            ], 404);
        }

        $order->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'وضعیت سفارش و کد مرسوله پستی با موفقیت ثبت شد.',
        ]);
    }
}