<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminAccountingController extends Controller
{
    /**
     * ۱. دریافت جامع آمار، لیست فروش‌ها و هزینه‌ها
     * GET /api/admin/accounting/data
     */
    public function index(): JsonResponse
    {
        $sales = Sale::latest('sold_at')->latest('id')->get();
        $expenses = Expense::latest('spent_at')->latest('id')->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'sales'    => $sales,
                'expenses' => $expenses,
            ]
        ], 200);
    }

    /**
     * ۲. ثبت فاکتور فروش جدید
     * POST /api/admin/accounting/sales
     */
    public function storeSale(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number'    => 'nullable|string|max:50|unique:sales,order_number',
            'customer_name'   => 'required|string|max:150',
            'customer_phone'  => 'nullable|string|max:20',
            'business_id'     => 'nullable|exists:businesses,id',
            'item_type'       => 'required|in:card,stand,combo,subscription',
            'item_title'      => 'required|string|max:150',
            'quantity'        => 'required|integer|min:1',
            'unit_price'      => 'required|numeric|min:0',
            'unit_cost'       => 'required|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'payment_method'  => 'nullable|in:card_to_card,gateway,cash,pos',
            'sold_at'         => 'required|date',
        ]);

        if (empty($validated['order_number'])) {
            $validated['order_number'] = 'ORD-' . date('ymd') . '-' . strtoupper(Str::random(4));
        }

        $validated['discount_amount'] = $validated['discount_amount'] ?? 0;
        $validated['payment_method'] = $validated['payment_method'] ?? 'card_to_card';

        $sale = Sale::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'فروش با موفقیت ثبت گردید.',
            'data'    => $sale->fresh()
        ], 201);
    }

    /**
     * ۳. ثبت هزینه جدید
     * POST /api/admin/accounting/expenses
     */
    public function storeExpense(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'       => 'required|string|max:200',
            'category'    => 'required|in:raw_materials,print_service,shipping,server_it,marketing,salary,other',
            'amount'      => 'required|numeric|min:1',
            'description' => 'nullable|string|max:1000',
            'spent_at'    => 'required|date',
        ]);

        $expense = Expense::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'هزینه با موفقیت در دفاتر ثبت شد.',
            'data'    => $expense
        ], 201);
    }

    /**
     * ۴. حذف فاکتور فروش
     * DELETE /api/admin/accounting/sales/{id}
     */
    public function destroySale($id): JsonResponse
    {
        $sale = Sale::find($id);

        if (!$sale) {
            return response()->json([
                'success' => false,
                'message' => 'فاکتور فروش یافت نشد.'
            ], 404);
        }

        $sale->delete();

        return response()->json([
            'success' => true,
            'message' => 'فاکتور فروش با موفقیت حذف گردید.'
        ], 200);
    }

    /**
     * ۵. حذف سند هزینه
     * DELETE /api/admin/accounting/expenses/{id}
     */
    public function destroyExpense($id): JsonResponse
    {
        $expense = Expense::find($id);

        if (!$expense) {
            return response()->json([
                'success' => false,
                'message' => 'سند هزینه یافت نشد.'
            ], 404);
        }

        $expense->delete();

        return response()->json([
            'success' => true,
            'message' => 'سند هزینه با موفقیت حذف گردید.'
        ], 200);
    }
}