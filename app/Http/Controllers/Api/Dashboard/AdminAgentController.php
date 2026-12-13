<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AgentSale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAgentController extends Controller
{
    /**
     * ۱. دریافت لیست تمام نمایندگان فروش به همراه محاسبات مالی
     * GET /api/admin/agents
     */
    public function index(): JsonResponse
    {
        $agents = User::where('is_agent', true)
            ->withSum('agentSales as total_sales', 'total_amount')
            ->withSum('agentSales as total_profit', 'agent_profit')
            ->latest()
            ->get()
            ->map(function ($agent) {
                return [
                    'id'              => $agent->id,
                    'name'            => $agent->name ?? 'نماینده ' . $agent->id,
                    'commission_rate' => (int) $agent->commission_rate,
                    'total_sales'     => (int) ($agent->total_sales ?? 0),
                    'total_profit'    => (int) ($agent->total_profit ?? 0),
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $agents,
        ], 200);
    }

    /**
     * ۲. دریافت تاریخچه فروش و مشتریان یک نماینده
     * GET /api/admin/agents/{id}/sales
     */
    public function sales($id): JsonResponse
    {
        $agent = User::where('is_agent', true)->find($id);

        if (!$agent) {
            return response()->json([
                'success' => false,
                'message' => 'نماینده مورد نظر یافت نشد.'
            ], 404);
        }

        $sales = AgentSale::with('business')
            ->where('agent_id', $id)
            ->latest()
            ->get()
            ->map(function ($sale) {
                $date = function_exists('verta')
                    ? verta($sale->created_at)->format('Y/m/d')
                    : $sale->created_at->format('Y/m/d');

                $businessName = $sale->business
                    ? ($sale->business->name ?? $sale->business->display_name)
                    : ($sale->manual_business_name ?? 'کسب‌وکار نامشخص');

                return [
                    'id'            => $sale->id,
                    'business_name' => $businessName,
                    'plan_name'     => $sale->item_name,
                    'tag_codes'     => $sale->tag_codes,
                    'date'          => $date,
                    'total_amount'  => (int) $sale->total_amount,
                    'agent_profit'  => (int) $sale->agent_profit,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $sales,
        ], 200);
    }

    /**
     * ۳. ثبت مشتری برای نماینده (پشتیبانی از tag_code و ثبت دستی)
     * POST /api/admin/agents/{id}/customers
     */
    public function storeCustomer(Request $request, $id): JsonResponse
    {
        $agent = User::where('is_agent', true)->find($id);

        if (!$agent) {
            return response()->json(['success' => false, 'message' => 'نماینده یافت نشد.'], 404);
        }

        // اگر کلاینت tag_code فرستاده بود (جستجوی هوشمند)
        if ($request->has('tag_code')) {
            $request->validate(['tag_code' => 'required|string']);
            $tagCode = $request->input('tag_code');

            $business = \App\Models\Business::where('tag_code', $tagCode)
                ->orWhereHas('physicalTags', function ($query) use ($tagCode) {
                    $query->where('tag_code', $tagCode);
                })->first();

            if (!$business) {
                return response()->json(['success' => false, 'message' => 'کسب‌وکاری با این کد تگ یافت نشد.'], 404);
            }

            if (AgentSale::where('business_id', $business->id)->exists()) {
                return response()->json(['success' => false, 'message' => 'این مشتری قبلاً در زیرمجموعه یک نماینده ثبت شده است.'], 422);
            }

            $totalAmount = 0; // در آینده می‌توانید این مبلغ را از جدول تراکنش‌ها بخوانید
            $planName    = 'ثبت سیستمی با تگ';
            $commissionRate = $agent->commission_rate ?? 0;
            $agentProfit = (int) ($totalAmount * ($commissionRate / 100));

            $sale = AgentSale::create([
                'agent_id'             => $agent->id,
                'business_id'          => $business->id,
                'manual_business_name' => $business->name ?? $business->display_name,
                'item_name'            => $planName,
                'tag_codes'            => $tagCode,
                'total_amount'         => $totalAmount,
                'agent_profit'         => $agentProfit,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'مشتری با موفقیت به نماینده متصل شد.',
                'data'    => ['id' => $sale->id, 'agent_profit' => $agentProfit]
            ], 201);
        }

        // اگر ثبت کاملاً دستی بود
        $request->validate([
            'business_name' => 'required|string|max:255',
            'plan_name'     => 'required|string|max:255',
            'tag_codes'     => 'nullable|string|max:255',
            'amount'        => 'required|numeric|min:0',
        ]);

        $commissionRate = $agent->commission_rate ?? 0;
        $agentProfit = (int) ($request->input('amount') * ($commissionRate / 100));

        $sale = AgentSale::create([
            'agent_id'             => $agent->id,
            'business_id'          => null,
            'manual_business_name' => $request->input('business_name'),
            'item_name'            => $request->input('plan_name'),
            'tag_codes'            => $request->input('tag_codes'),
            'total_amount'         => (int) $request->input('amount'),
            'agent_profit'         => $agentProfit,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'مشتری دستی ثبت شد.',
            'data'    => ['id' => $sale->id]
        ], 201);
    }

    /**
     * ۴. ویرایش درصد پورسانت نماینده
     * PUT /api/admin/agents/{id}/commission
     */
    public function updateCommission(Request $request, $id): JsonResponse
    {
        $agent = User::where('is_agent', true)->find($id);

        if (!$agent) {
            return response()->json(['success' => false, 'message' => 'نماینده یافت نشد.'], 404);
        }

        $request->validate([
            'commission_rate' => 'required|integer|min:0|max:100',
        ]);

        $agent->update(['commission_rate' => $request->input('commission_rate')]);

        return response()->json(['success' => true, 'message' => 'درصد پورسانت بروزرسانی شد.'], 200);
    }

    /**
     * ۵. قطع ارتباط و حذف مشتری از لیست نماینده
     * DELETE /api/admin/agents/{agent_id}/customers/{customer_id}
     */
    public function destroyCustomer($agent_id, $customer_id): JsonResponse
    {
        $sale = AgentSale::where('agent_id', $agent_id)->find($customer_id);

        if (!$sale) {
            return response()->json([
                'success' => false,
                'message' => 'رکورد مشتری در لیست این نماینده یافت نشد.'
            ], 404);
        }

        $sale->delete();

        return response()->json([
            'success' => true,
            'message' => 'ارتباط مشتری با نماینده قطع شد.'
        ], 200);
    }
}