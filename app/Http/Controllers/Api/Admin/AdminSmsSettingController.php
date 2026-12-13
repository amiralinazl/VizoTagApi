<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessSmsSetting;
use App\Models\SmsGlobalSetting;
use App\Models\SmsLog;
use App\Models\SmsWalletTransaction;
use Illuminate\Http\Request;

class AdminSmsSettingController extends Controller
{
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
            'settings'    => $settings,
            'stats'       => $stats,
            'recent_logs' => $recentLogs,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'cost_per_sms'                     => ['required', 'integer', 'min:0', 'max:1000000'],
            'min_charge_amount'                => ['required', 'integer', 'min:1000', 'max:50000000'],
            'owner_new_order_template_id'      => ['nullable', 'string', 'max:100'],
            'customer_new_order_template_id'   => ['nullable', 'string', 'max:100'],
            'customer_status_template_id'      => ['nullable', 'string', 'max:100'],
            'is_plugin_enabled'                => ['required', 'boolean'],
        ]);

        $settings = SmsGlobalSetting::firstOrCreate(['id' => 1]);
        $settings->update($validated);

        return response()->json([
            'message'  => 'تنظیمات و تعرفه پیامک با موفقیت ذخیره شد.',
            'settings' => $settings,
        ]);
    }
}
