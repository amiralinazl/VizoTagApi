<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessSmsSetting;
use App\Models\SmsGlobalSetting;
use App\Models\SmsLog;
use App\Models\SmsWalletTransaction;
use Illuminate\Http\Request;

class AdminSmsPluginController extends Controller
{
    public function index()
    {
        return $this->show();
    }

    public function show()
    {
        $settings = SmsGlobalSetting::firstOrCreate(
            ['id' => 1],
            [
                'cost_per_sms'      => 1500,
                'min_charge_amount' => 50000,
                'is_plugin_enabled' => true,
            ]
        );

        $costPerSms = (int) ($settings->cost_per_sms ?: 1500);
        $minCharge  = (int) ($settings->min_charge_amount ?: 50000);

        $stats = [
            'total_sms_sent'       => SmsLog::where('status', 'sent')->count(),
            'total_sms_failed'     => SmsLog::where('status', 'failed')->count(),
            'total_wallet_charged' => (int) SmsWalletTransaction::where('type', 'charge')->where('status', 'paid')->sum('amount'),
            'total_sms_revenue'    => (int) SmsLog::where('status', 'sent')->sum('cost'),
            'active_businesses'    => BusinessSmsSetting::where('wallet_balance', '>', 0)->count(),
        ];

        $recentLogs = SmsLog::with('business:id,name,slug')
            ->latest()
            ->limit(25)
            ->get();

        return response()->json([
            'success'     => true,
            'settings'    => $settings,
            'data'        => [
                'cost_per_sms'               => $costPerSms,
                'owner_new_order_cost'       => $costPerSms,
                'customer_new_order_cost'    => $costPerSms,
                'customer_order_status_cost' => $costPerSms,
                'promotional_sms_cost'       => $costPerSms,
                'min_charge_amount'          => $minCharge,
                'is_plugin_enabled'          => (bool) ($settings->is_plugin_enabled ?? true),
            ],
            'stats'       => $stats,
            'recent_logs' => $recentLogs,
        ]);
    }

    public function update(Request $request)
    {
        return $this->save($request);
    }

    public function save(Request $request)
    {
        $costPerSms = $request->input('cost_per_sms')
            ?? $request->input('owner_new_order_cost')
            ?? 1500;

        $minCharge = $request->input('min_charge_amount', 50000);

        $settings = SmsGlobalSetting::firstOrCreate(['id' => 1]);

        $settings->update([
            'cost_per_sms'                   => (int) $costPerSms,
            'min_charge_amount'              => (int) $minCharge,
            'owner_new_order_template_id'    => $request->input('owner_new_order_template_id', $settings->owner_new_order_template_id),
            'customer_new_order_template_id' => $request->input('customer_new_order_template_id', $settings->customer_new_order_template_id),
            'customer_status_template_id'    => $request->input('customer_status_template_id', $settings->customer_status_template_id),
            'is_plugin_enabled'              => (bool) $request->input('is_plugin_enabled', true),
        ]);

        return response()->json([
            'success'  => true,
            'message'  => 'تنظیمات و تعرفه پیامک با موفقیت ذخیره شد.',
            'settings' => $settings,
        ]);
    }
}
