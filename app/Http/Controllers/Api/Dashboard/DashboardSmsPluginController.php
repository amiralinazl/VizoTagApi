<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessPlugin;
use App\Models\BusinessSmsSetting;
use App\Models\SmsGlobalSetting;
use App\Models\SmsLog;
use App\Models\SmsWalletTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class DashboardSmsPluginController extends Controller
{
    protected function resolveBusiness(Request $request): ?Business
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        return $user->business ?: Business::where('user_id', $user->id)->first();
    }

    protected function getOrCreateSmsSetting(int $businessId, ?string $defaultPhone = null): BusinessSmsSetting
    {
        return BusinessSmsSetting::firstOrCreate(
            ['business_id' => $businessId],
            [
                'wallet_balance'                  => 0,
                'owner_phone'                     => $defaultPhone,
                'notify_owner_on_new_order'       => true,
                'notify_customer_on_new_order'    => true,
                'notify_customer_on_order_status' => true,
            ]
        );
    }

    /**
     * بررسی و تایید خودکار تراکنش‌های در انتظار (pending) کسب‌وکار با زرین‌پال
     */
    public function syncPendingTransactions(int $businessId): void
    {
        $pendingTxs = SmsWalletTransaction::where('business_id', $businessId)
            ->where('status', 'pending')
            ->whereNotNull('authority')
            ->where('created_at', '>=', Carbon::now()->subHours(2))
            ->get();

        if ($pendingTxs->isEmpty()) {
            return;
        }

        $merchantId = config('services.zarinpal.merchant_id', env('ZARINPAL_MERCHANT_ID'));
        $sandbox    = (bool) config('services.zarinpal.sandbox', env('ZARINPAL_SANDBOX', false));
        $verifyUrl  = $sandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/verify.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/verify.json';

        foreach ($pendingTxs as $tx) {
            try {
                $response = Http::timeout(10)->post($verifyUrl, [
                    'merchant_id' => $merchantId,
                    'amount'      => ((int) $tx->amount) * 10,
                    'authority'   => $tx->authority,
                ]);

                $body  = $response->json();
                $code  = $body['data']['code'] ?? null;
                $refId = $body['data']['ref_id'] ?? null;

                if (in_array($code, [100, 101])) {
                    $this->finalizeWalletCharge($tx, (string) $refId);
                }
            } catch (\Throwable $e) {
                // نادیده گرفتن خطای شبکه موقت
            }
        }
    }

    /**
     * شارژ نهایی کیف پول و ثبت وضعیت paid در دیتابیس به صورت اتمیک (Transaction)
     */
    public function finalizeWalletCharge(SmsWalletTransaction $tx, ?string $refId = null): int
    {
        $newBalance = 0;

        DB::transaction(function () use ($tx, $refId, &$newBalance) {
            $lockedTx = SmsWalletTransaction::where('id', $tx->id)->lockForUpdate()->first();
            if (!$lockedTx) {
                return;
            }

            $settings = BusinessSmsSetting::where('business_id', $lockedTx->business_id)
                ->lockForUpdate()
                ->first();

            if (!$settings) {
                $settings = BusinessSmsSetting::create([
                    'business_id'    => $lockedTx->business_id,
                    'wallet_balance' => 0,
                ]);
            }

            if ($lockedTx->status === 'paid') {
                $newBalance = (int) $settings->wallet_balance;
                return;
            }

            $newBalance = ((int) $settings->wallet_balance) + ((int) $lockedTx->amount);
            $settings->update(['wallet_balance' => $newBalance]);

            $lockedTx->update([
                'status'        => 'paid',
                'ref_id'        => $refId,
                'balance_after' => $newBalance,
            ]);
        });

        return $newBalance;
    }

    public function index(Request $request)
    {
        return $this->show($request);
    }

    public function show(Request $request)
    {
        $user = $request->user();
        $business = $this->resolveBusiness($request);

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        // اگر تراکنش pending پرداخت شده‌ای وجود دارد، همین‌جا خودکار با زرین‌پال Verify و شارژ شود
        $this->syncPendingTransactions($business->id);

        $global = SmsGlobalSetting::firstOrCreate(
            ['id' => 1],
            [
                'cost_per_sms'      => 1500,
                'min_charge_amount' => 50000,
                'is_plugin_enabled' => true,
            ]
        );

        $settings = $this->getOrCreateSmsSetting($business->id, $user->phone);
        $settings->refresh();

        $isPluginActive = BusinessPlugin::where('business_id', $business->id)
            ->where('plugin_key', 'sms_notification')
            ->where('is_purchased', true)
            ->exists();

        $transactions = SmsWalletTransaction::where('business_id', $business->id)
            ->latest()
            ->limit(25)
            ->get();

        $logs = SmsLog::where('business_id', $business->id)
            ->latest()
            ->limit(30)
            ->get();

        $costPerSms = (int) ($global->cost_per_sms ?: 1500);
        $minCharge  = (int) ($global->min_charge_amount ?: 50000);

        return response()->json([
            'success'          => true,
            'is_plugin_active' => $isPluginActive,
            'global'           => [
                'cost_per_sms'      => $costPerSms,
                'min_charge_amount' => $minCharge,
                'is_plugin_enabled' => (bool) ($global->is_plugin_enabled ?? true),
            ],
            'settings' => [
                'wallet_balance'                  => (int) $settings->wallet_balance,
                'owner_phone'                     => $settings->owner_phone ?: $user->phone,
                'notify_owner_on_new_order'       => (bool) $settings->notify_owner_on_new_order,
                'notify_customer_on_new_order'    => (bool) $settings->notify_customer_on_new_order,
                'notify_customer_on_order_status' => (bool) $settings->notify_customer_on_order_status,
            ],
            'data' => [
                'wallet_balance'                  => (int) $settings->wallet_balance,
                'owner_phone'                     => $settings->owner_phone ?: $user->phone,
                'notify_owner_on_new_order'       => (bool) $settings->notify_owner_on_new_order,
                'notify_customer_on_new_order'    => (bool) $settings->notify_customer_on_new_order,
                'notify_customer_on_order_status' => (bool) $settings->notify_customer_on_order_status,
                'tariffs'                         => [
                    'cost_per_sms'               => $costPerSms,
                    'owner_new_order_cost'       => $costPerSms,
                    'customer_new_order_cost'    => $costPerSms,
                    'customer_order_status_cost' => $costPerSms,
                    'promotional_sms_cost'       => $costPerSms,
                    'min_charge_amount'          => $minCharge,
                ],
            ],
            'transactions' => $transactions,
            'logs'         => $logs,
        ]);
    }

    /**
     * اگر روتی با کلید store_ordering به این متد برسد، به کنترلر فروشگاه پاس داده می‌شود
     */
    public function saveConfig(Request $request, ?string $pluginKey = null)
    {
        if ($pluginKey === 'store_ordering' || str_contains($request->path(), 'store_ordering')) {
            return app(DashboardPluginController::class)->saveStoreOrderingConfig($request);
        }

        return $this->updateSettings($request);
    }

    public function saveSmsConfig(Request $request)
    {
        return $this->updateSettings($request);
    }

    public function saveSettings(Request $request)
    {
        return $this->updateSettings($request);
    }

    public function updateSettings(Request $request)
    {
        $user = $request->user();
        $business = $this->resolveBusiness($request);

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        // پشتیبانی از هر دو حالت ارسال دیتا از فرانت: { config: { ... } } یا { owner_phone: ... }
        $input = is_array($request->input('config'))
            ? $request->input('config')
            : $request->all();

        $validator = Validator::make($input, [
            'owner_phone'                     => ['required', 'string', 'regex:/^09\d{9}$/'],
            'notify_owner_on_new_order'       => ['required', 'boolean'],
            'notify_customer_on_new_order'    => ['required', 'boolean'],
            'notify_customer_on_order_status' => ['required', 'boolean'],
        ], [
            'owner_phone.required' => 'شماره موبایل مسئول سفارش‌ها الزامی است.',
            'owner_phone.regex'    => 'شماره موبایل باید ۱۱ رقم و با 09 شروع شود.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        $settings = $this->getOrCreateSmsSetting($business->id, $user->phone);
        $settings->update([
            'owner_phone'                     => $validated['owner_phone'],
            'notify_owner_on_new_order'       => (bool) $validated['notify_owner_on_new_order'],
            'notify_customer_on_new_order'    => (bool) $validated['notify_customer_on_new_order'],
            'notify_customer_on_order_status' => (bool) $validated['notify_customer_on_order_status'],
        ]);

        return response()->json([
            'success'  => true,
            'message'  => 'تنظیمات اطلاع‌رسانی پیامکی با موفقیت ذخیره شد.',
            'settings' => $settings,
        ]);
    }

    public function chargeWallet(Request $request)
    {
        return $this->initiateTopUp($request);
    }

    public function initiateTopUp(Request $request)
    {
        $user = $request->user();
        $business = $this->resolveBusiness($request);

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        $global = SmsGlobalSetting::first();
        $minAmount = max(10000, (int) ($global?->min_charge_amount ?: 50000));

        $validated = $request->validate([
            'amount'       => ['required', 'integer', "min:{$minAmount}", 'max:50000000'],
            'callback_url' => ['nullable', 'url'],
        ], [
            'amount.min' => 'حداقل مبلغ شارژ کیف پول ' . number_format($minAmount) . ' تومان است.',
        ]);

        $amountToman = (int) $validated['amount'];

        BusinessPlugin::updateOrCreate(
            ['business_id' => $business->id, 'plugin_key' => 'sms_notification'],
            ['is_purchased' => true, 'paid_amount' => 0, 'purchased_at' => Carbon::now()]
        );

        $tx = SmsWalletTransaction::create([
            'business_id' => $business->id,
            'user_id'     => $user->id,
            'type'        => 'charge',
            'amount'      => $amountToman,
            'status'      => 'pending',
            'gateway'     => 'zarinpal',
            'description' => 'شارژ کیف پول پیامک',
        ]);

        $merchantId  = config('services.zarinpal.merchant_id', env('ZARINPAL_MERCHANT_ID'));
        $sandbox     = (bool) config('services.zarinpal.sandbox', env('ZARINPAL_SANDBOX', false));

        $frontendBase = rtrim(env('FRONTEND_URL', 'https://vizotag.ir'), '/');
        $defaultFrontendCallback = $frontendBase . '/dashboard/plugins?payment_type=sms_wallet&tx_id=' . $tx->id;
        $callbackUrl = !empty($validated['callback_url']) ? $validated['callback_url'] : $defaultFrontendCallback;

        if (!$merchantId) {
            return response()->json([
                'success' => false,
                'message' => 'مرچنت‌کد درگاه پرداخت زرین‌پال در سرور تنظیم نشده است.',
            ], 422);
        }

        $baseUrl = $sandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/request.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/request.json';

        $response = Http::timeout(15)->post($baseUrl, [
            'merchant_id'  => $merchantId,
            'amount'       => $amountToman * 10,
            'currency'     => 'IRR',
            'callback_url' => $callbackUrl,
            'description'  => "شارژ کیف پول پیامک - کسب‌وکار {$business->name}",
            'metadata'     => [
                'mobile' => $user->phone ?? '',
            ],
        ]);

        $body      = $response->json();
        $authority = $body['data']['authority'] ?? null;
        $code      = $body['data']['code'] ?? null;

        if ($code == 100 && $authority) {
            $tx->update(['authority' => $authority]);

            $startPayUrl = $sandbox
                ? "https://sandbox.zarinpal.com/pg/StartPay/{$authority}"
                : "https://payment.zarinpal.com/pg/StartPay/{$authority}";

            return response()->json([
                'success'     => true,
                'payment_url' => $startPayUrl,
                'authority'   => $authority,
                'tx_id'       => $tx->id,
            ]);
        }

        $tx->update(['status' => 'failed']);

        return response()->json([
            'success' => false,
            'message' => 'خطا در اتصال به درگاه پرداخت زرین‌پال.',
            'error'   => $body['errors'] ?? null,
        ], 422);
    }

    public function verifyWalletPayment(Request $request)
    {
        return $this->handleCallback($request);
    }

    public function walletCallback(Request $request)
    {
        return $this->handleCallback($request);
    }

    /**
     * کال‌بک عمومی زرین‌پال برای شارژ کیف پول (روت‌های wallet/callback و topup/callback)
     */
    public function walletPaymentCallback(Request $request)
    {
        return $this->handleCallback($request);
    }

    public function handleCallback(Request $request)
    {
        $authority = $request->input('Authority') ?? $request->input('authority');
        $status    = $request->input('Status') ?? $request->input('status');
        $txId      = $request->input('tx_id');

        $wantsJson = $request->expectsJson() || $request->isMethod('post') || $request->ajax();
        $frontendUrl = rtrim(env('FRONTEND_URL', 'https://vizotag.ir'), '/') . '/dashboard/plugins';

        $tx = SmsWalletTransaction::query()
            ->when($authority, fn($q) => $q->where('authority', $authority))
            ->when(!$authority && $txId, fn($q) => $q->where('id', $txId))
            ->first();

        if (!$tx) {
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'تراکنش مورد نظر یافت نشد.'], 404);
            }
            return redirect($frontendUrl . '?sms_wallet=failed&sms_payment=not_found');
        }

        if ($tx->status === 'paid') {
            $settings = BusinessSmsSetting::where('business_id', $tx->business_id)->first();
            if ($wantsJson) {
                return response()->json([
                    'success'        => true,
                    'message'        => 'این تراکنش قبلاً با موفقیت تایید شده است.',
                    'ref_id'         => $tx->ref_id,
                    'wallet_balance' => (int) ($settings?->wallet_balance ?? 0),
                ]);
            }
            return redirect($frontendUrl . '?sms_wallet=success&sms_payment=already_paid');
        }

        if ($status && strtoupper((string) $status) !== 'OK') {
            $tx->update(['status' => 'failed']);
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'پرداخت توسط کاربر لغو شد یا ناموفق بود.'], 422);
            }
            return redirect($frontendUrl . '?sms_wallet=failed&sms_payment=cancelled');
        }

        $merchantId = config('services.zarinpal.merchant_id', env('ZARINPAL_MERCHANT_ID'));
        $sandbox    = (bool) config('services.zarinpal.sandbox', env('ZARINPAL_SANDBOX', false));

        $verifyUrl = $sandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/verify.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/verify.json';

        $response = Http::timeout(15)->post($verifyUrl, [
            'merchant_id' => $merchantId,
            'amount'      => ((int) $tx->amount) * 10,
            'authority'   => $tx->authority ?: $authority,
        ]);

        $body  = $response->json();
        $code  = $body['data']['code'] ?? null;
        $refId = $body['data']['ref_id'] ?? null;

        if (in_array($code, [100, 101])) {
            $newBalance = $this->finalizeWalletCharge($tx, (string) $refId);

            if ($wantsJson) {
                return response()->json([
                    'success'        => true,
                    'message'        => 'کیف پول پیامک با موفقیت شارژ شد.',
                    'ref_id'         => (string) $refId,
                    'amount'         => (int) $tx->amount,
                    'wallet_balance' => $newBalance,
                ]);
            }

            return redirect($frontendUrl . '?sms_wallet=success&sms_payment=success&ref_id=' . $refId);
        }

        $tx->update(['status' => 'failed']);

        if ($wantsJson) {
            return response()->json([
                'success' => false,
                'message' => 'تایید تراکنش از سمت زرین‌پال ناموفق بود.',
            ], 422);
        }

        return redirect($frontendUrl . '?sms_wallet=failed&sms_payment=failed');
    }

    public function logs(Request $request)
    {
        $business = $this->resolveBusiness($request);
        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        // هنگام باز کردن تب لاگ و تراکنش‌ها هم اگر تراکنش pending پرداخت‌شده‌ای هست، خودکار تایید شود
        $this->syncPendingTransactions($business->id);

        $logs = SmsLog::where('business_id', $business->id)
            ->latest()
            ->limit(100)
            ->get();

        $transactions = SmsWalletTransaction::where('business_id', $business->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'success'      => true,
            'data'         => [
                'logs'         => $logs,
                'transactions' => $transactions,
            ],
            'logs'         => $logs,
            'transactions' => $transactions,
        ]);
    }
}
