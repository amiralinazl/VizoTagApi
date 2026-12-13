<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AgentSale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAgentController extends Controller
{
    // ... متد index قبلی دست‌نخورده باقی می‌ماند ...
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

        return response()->json(['success' => true, 'data' => $agents], 200);
    }

    /**
     * دریافت تاریخچه فروش (آپدیت‌شده با tag_codes و plan_name)
     * GET /api/admin/agents/{id}/sales
     */
    public function sales($id): JsonResponse
    {
        $agent = User::where('is_agent', true)->find($id);

        if (!$agent) {
            return response()->json(['success' => false, 'message' => 'نماینده یافت نشد.'], 404);
        }

        $sales = AgentSale::with('business')
            ->where('agent_id', $id)
            ->latest()
            ->get()
            ->map(function ($sale) {
                $date = function_exists('verta')
                    ? verta($sale->created_at)->format('Y/m/d')
                    : $sale->created_at->format('Y/m/d');

                // اگر بیزینس در سیستم ثبت شده نامش را می‌گیرد، در غیر این صورت نام ثبت‌شده دستی را برمی‌گرداند
                $businessName = $sale->business
                    ? ($sale->business->name ?? $sale->business->display_name)
                    : ($sale->manual_business_name ?? 'کسب‌وکار نامشخص');

                return [
                    'id'            => $sale->id,
                    'business_name' => $businessName,
                    'plan_name'     => $sale->item_name, // مپ شده با کلید plan_name برای فرانت
                    'tag_codes'     => $sale->tag_codes, // کلید جدید
                    'date'          => $date,
                    'total_amount'  => (int) $sale->total_amount,
                    'agent_profit'  => (int) $sale->agent_profit,
                ];
            });

        return response()->json(['success' => true, 'data' => $sales], 200);
    }

    /**
     * ثبت مشتری برای نماینده (نسخه امن و بدون کرش)
     * POST /api/admin/agents/{id}/customers
     */
    public function storeCustomer(Request $request, $id): JsonResponse
    {
        $agent = User::where('is_agent', true)->find($id);

        if (!$agent) {
            return response()->json(['success' => false, 'message' => 'نماینده یافت نشد.'], 404);
        }

        // حالت اول: ثبت بر اساس کد تگ
        if ($request->filled('tag_code')) {
            $tagCode = trim($request->input('tag_code'));

            // ۱. جستجو مستقیم در جدول businesses
            $business = \App\Models\Business::where('tag_code', $tagCode)->first();

            // ۲. اگر پیدا نشد، جستجو در جدول physical_tags
            if (!$business && class_exists(\App\Models\PhysicalTag::class)) {
                $physicalTag = \App\Models\PhysicalTag::where('tag_code', $tagCode)->first();
                if ($physicalTag && $physicalTag->business_id) {
                    $business = \App\Models\Business::find($physicalTag->business_id);
                }
            }

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکاری با این کد تگ یافت نشد.'
                ], 404);
            }

            // ۳. بررسی ثبت تکراری برای نماینده
            $alreadyAssigned = AgentSale::where('business_id', $business->id)->exists();
            if ($alreadyAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'این مشتری قبلاً در زیرمجموعه یک نماینده ثبت شده است.'
                ], 422);
            }

            $businessName = $business->name ?? ($business->display_name ?? 'کسب‌وکار بدون نام');
            $totalAmount  = (int) $request->input('amount', 0);
            $planName     = $request->input('plan_name', 'پلن متصل شده با تگ');

            $commissionRate = (int) ($agent->commission_rate ?? 0);
            $agentProfit = (int) ($totalAmount * ($commissionRate / 100));

            $saleData = [
                'agent_id'             => $agent->id,
                'business_id'          => $business->id,
                'item_name'            => $planName,
                'total_amount'         => $totalAmount,
                'agent_profit'         => $agentProfit,
            ];

            // اگر این ستون‌ها در دیتابیس وجود داشتند ست شوند تا ارور SQL ندهد
            if (\Illuminate\Support\Facades\Schema::hasColumn('agent_sales', 'manual_business_name')) {
                $saleData['manual_business_name'] = $businessName;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('agent_sales', 'tag_codes')) {
                $saleData['tag_codes'] = $tagCode;
            }

            $sale = AgentSale::create($saleData);

            return response()->json([
                'success' => true,
                'message' => 'مشتری با موفقیت به نماینده متصل شد.',
                'data'    => [
                    'id'           => $sale->id,
                    'agent_profit' => $agentProfit
                ]
            ], 201);
        }

        // حالت دوم: ثبت دستی
        $request->validate([
            'business_name' => 'required|string|max:255',
            'plan_name'     => 'required|string|max:255',
            'amount'        => 'required|numeric|min:0',
        ]);

        $commissionRate = (int) ($agent->commission_rate ?? 0);
        $amount = (int) $request->input('amount');
        $agentProfit = (int) ($amount * ($commissionRate / 100));

        $saleData = [
            'agent_id'     => $agent->id,
            'business_id'  => null,
            'item_name'    => $request->input('plan_name'),
            'total_amount' => $amount,
            'agent_profit' => $agentProfit,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('agent_sales', 'manual_business_name')) {
            $saleData['manual_business_name'] = $request->input('business_name');
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('agent_sales', 'tag_codes')) {
            $saleData['tag_codes'] = $request->input('tag_codes');
        }

        $sale = AgentSale::create($saleData);

        return response()->json([
            'success' => true,
            'message' => 'مشتری با موفقیت ثبت شد.',
            'data'    => [
                'id'           => $sale->id,
                'agent_profit' => $agentProfit
            ]
        ], 201);
    }
    /**
     * ویرایش درصد پورسانت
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
}