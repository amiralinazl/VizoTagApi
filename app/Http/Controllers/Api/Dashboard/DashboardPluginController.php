<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\BusinessPlugin;
use App\Models\BusinessSmsSetting;
use App\Models\BusinessStoreOrder;
use App\Models\Plugin;
use App\Models\SmsGlobalSetting;
use App\Models\SmsWalletTransaction;
use App\Models\StoreOrderSetting;
use App\Services\OrderSmsNotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class DashboardPluginController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $business = $request->user()->business;
        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        // استعلام و تایید خودکار تراکنش‌های در انتظار کیف پول پیامک به محض باز شدن صفحه افزونه‌ها
        app(DashboardSmsPluginController::class)->syncPendingTransactions($business->id);

        $plugins = Plugin::where('is_active', true)->orderBy('id')->get();
        $purchasedKeys = BusinessPlugin::where('business_id', $business->id)
            ->where('is_purchased', true)
            ->pluck('plugin_key')
            ->flip();

        $storeSetting = StoreOrderSetting::where('business_id', $business->id)->first();
        $smsSetting   = BusinessSmsSetting::where('business_id', $business->id)->first();
        $smsGlobal    = SmsGlobalSetting::firstOrCreate(
            ['id' => 1],
            [
                'cost_per_sms'      => 1500,
                'min_charge_amount' => 50000,
                'is_plugin_enabled' => true,
            ]
        );

        $data = $plugins->map(function (Plugin $plugin) use ($purchasedKeys, $storeSetting, $smsSetting, $smsGlobal, $request) {
            $isPurchased = $purchasedKeys->has($plugin->key);

            $config = null;
            if ($plugin->key === 'store_ordering') {
                $config = $storeSetting ? [
                    'enable_card_to_card'     => (bool) $storeSetting->enable_card_to_card,
                    'card_instructions'       => $storeSetting->card_instructions,
                    'enable_custom_gateway'   => (bool) $storeSetting->enable_custom_gateway,
                    'custom_gateway_provider' => $storeSetting->custom_gateway_provider ?? 'zarinpal',
                    'custom_gateway_merchant' => $storeSetting->custom_gateway_merchant ?? '',
                    'enable_vizotag_gateway'  => (bool) $storeSetting->enable_vizotag_gateway,
                    'settlement_sheba'        => $storeSetting->settlement_sheba ?? '',
                ] : [
                    'enable_card_to_card'     => true,
                    'card_instructions'       => '',
                    'enable_custom_gateway'   => false,
                    'custom_gateway_provider' => 'zarinpal',
                    'custom_gateway_merchant' => '',
                    'enable_vizotag_gateway'  => false,
                    'settlement_sheba'        => '',
                ];
            } elseif ($plugin->key === 'sms_notification') {
                $costPerSms = (int) ($smsGlobal->cost_per_sms ?: 1500);
                $minCharge  = (int) ($smsGlobal->min_charge_amount ?: 50000);

                $config = [
                    'wallet_balance'                  => (int) ($smsSetting?->wallet_balance ?? 0),
                    'owner_phone'                     => $smsSetting?->owner_phone ?: $request->user()->phone,
                    'notify_owner_on_new_order'       => (bool) ($smsSetting ? $smsSetting->notify_owner_on_new_order : true),
                    'notify_customer_on_new_order'    => (bool) ($smsSetting ? $smsSetting->notify_customer_on_new_order : true),
                    'notify_customer_on_order_status' => (bool) ($smsSetting ? $smsSetting->notify_customer_on_order_status : true),
                    'tariffs'                         => [
                        'cost_per_sms'               => $costPerSms,
                        'owner_new_order_cost'       => $costPerSms,
                        'customer_new_order_cost'    => $costPerSms,
                        'customer_order_status_cost' => $costPerSms,
                        'promotional_sms_cost'       => $costPerSms,
                        'min_charge_amount'          => $minCharge,
                    ],
                ];
            }

            return [
                'id'           => $plugin->id,
                'key'          => $plugin->key,
                'title'        => $plugin->title,
                'subtitle'     => $plugin->subtitle,
                'description'  => $plugin->description,
                'price'        => (int) $plugin->price,
                'billing_type' => $plugin->billing_type,
                'icon'         => $plugin->icon,
                'badge'        => $plugin->badge,
                'is_active'    => (bool) $plugin->is_active,
                'is_purchased' => $isPurchased,
                'config'       => $config,
                'features'     => $plugin->features ?? [],
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    public function purchase(Request $request, string $pluginKey): JsonResponse
    {
        $business = $request->user()->business;
        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        $plugin = Plugin::where('key', $pluginKey)->where('is_active', true)->first();
        if (!$plugin) {
            return response()->json(['success' => false, 'message' => 'افزونه مورد نظر یافت نشد.'], 404);
        }

        $existing = BusinessPlugin::where('business_id', $business->id)
            ->where('plugin_key', $pluginKey)
            ->first();

        if ($existing && $existing->is_purchased) {
            return response()->json(['success' => false, 'message' => 'این افزونه قبلاً برای کسب‌وکار شما فعال شده است.'], 422);
        }

        if ((int) $plugin->price <= 0) {
            BusinessPlugin::updateOrCreate(
                ['business_id' => $business->id, 'plugin_key' => $pluginKey],
                ['is_purchased' => true, 'paid_amount' => 0, 'purchased_at' => Carbon::now()]
            );

            if ($pluginKey === 'sms_notification') {
                BusinessSmsSetting::firstOrCreate(
                    ['business_id' => $business->id],
                    [
                        'wallet_balance'                  => 0,
                        'owner_phone'                     => $request->user()->phone,
                        'notify_owner_on_new_order'       => true,
                        'notify_customer_on_new_order'    => true,
                        'notify_customer_on_order_status' => true,
                    ]
                );
            }

            return response()->json([
                'success'     => true,
                'is_free'     => true,
                'activated'   => true,
                'payment_url' => "https://vizotag.ir/dashboard/plugins?payment=success&plugin={$pluginKey}",
            ]);
        }

        $amountInRials = (int) $plugin->price * 10;
        $merchantId    = config('services.zarinpal.merchant_id', env('ZARINPAL_MERCHANT_ID'));
        $isSandbox     = config('services.zarinpal.sandbox', env('ZARINPAL_SANDBOX', false));

        $frontendBase = rtrim(env('FRONTEND_URL', 'https://vizotag.ir'), '/');
        $defaultFrontendCallback = "{$frontendBase}/dashboard/plugins?payment_type=plugin_purchase&plugin_key={$pluginKey}";
        $callbackUrl = $request->input('callback_url') ?: $defaultFrontendCallback;

        $requestUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/request.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/request.json';

        $startPayBase = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/StartPay/'
            : 'https://payment.zarinpal.com/pg/StartPay/';

        try {
            $response = Http::timeout(15)->post($requestUrl, [
                'merchant_id'  => $merchantId,
                'amount'       => $amountInRials,
                'currency'     => 'IRR',
                'description'  => "خرید افزونه {$plugin->title} - کسب‌وکار {$business->name}",
                'callback_url' => $callbackUrl,
                'metadata'     => ['mobile' => $request->user()->phone ?? ''],
            ]);

            $result = $response->json();

            if (isset($result['data']['code']) && $result['data']['code'] == 100) {
                $authority = $result['data']['authority'];

                BusinessPlugin::updateOrCreate(
                    ['business_id' => $business->id, 'plugin_key' => $pluginKey],
                    [
                        'is_purchased' => false,
                        'paid_amount'  => (int) $plugin->price,
                        'authority'    => $authority,
                    ]
                );

                return response()->json([
                    'success'     => true,
                    'payment_url' => $startPayBase . $authority,
                    'authority'   => $authority,
                    'plugin_key'  => $pluginKey,
                ]);
            }
        } catch (\Throwable $e) {
            // خطا در اتصال به درگاه
        }

        return response()->json([
            'success' => false,
            'message' => 'خطا در اتصال به درگاه پرداخت بانکی.',
        ], 502);
    }

    public function paymentCallback(Request $request)
    {
        $authority = $request->input('Authority') ?? $request->input('authority');
        $status    = $request->input('Status') ?? $request->input('status');

        $wantsJson = $request->expectsJson() || $request->isMethod('post') || $request->ajax();
        $frontendUrl = rtrim(env('FRONTEND_URL', 'https://vizotag.ir'), '/') . '/dashboard/plugins';

        if (empty($authority)) {
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'کد مرجع تراکنش (Authority) ارسال نشده است.'], 422);
            }
            return redirect($frontendUrl . '?payment=failed');
        }

        // اگر فرانت‌اند Authority مربوط به شارژ کیف پول پیامک را به این روت فرستاده باشد، مستقیم پاس بده به کنترلر پیامک!
        $walletTx = SmsWalletTransaction::where('authority', $authority)->first();
        if ($walletTx) {
            return app(DashboardSmsPluginController::class)->handleCallback($request);
        }

        $record = BusinessPlugin::where('authority', $authority)->first();
        if (!$record) {
            if ($wantsJson) {
                return response()->json(['success' => false, 'message' => 'تراکنش خرید افزونه یافت نشد.'], 404);
            }
            return redirect($frontendUrl . '?payment=failed');
        }

        if ($record->is_purchased) {
            if ($wantsJson) {
                return response()->json([
                    'success'    => true,
                    'message'    => 'این افزونه قبلاً پرداخت و فعال شده است.',
                    'plugin_key' => $record->plugin_key,
                ]);
            }
            return redirect("{$frontendUrl}?payment=success&plugin={$record->plugin_key}");
        }

        if (strtoupper((string) $status) !== 'OK') {
            if ($wantsJson) {
                return response()->json([
                    'success'    => false,
                    'message'    => 'پرداخت توسط کاربر لغو شد یا ناموفق بود.',
                    'plugin_key' => $record->plugin_key,
                ], 422);
            }
            return redirect("{$frontendUrl}?payment=failed&plugin={$record->plugin_key}");
        }

        $merchantId    = config('services.zarinpal.merchant_id', env('ZARINPAL_MERCHANT_ID'));
        $isSandbox     = config('services.zarinpal.sandbox', env('ZARINPAL_SANDBOX', false));
        $amountInRials = (int) ($record->paid_amount * 10);

        $verifyUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/verify.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/verify.json';

        try {
            $response = Http::timeout(15)->post($verifyUrl, [
                'merchant_id' => $merchantId,
                'amount'      => $amountInRials,
                'authority'   => $authority,
            ]);

            $result = $response->json();

            if (isset($result['data']['code']) && in_array($result['data']['code'], [100, 101])) {
                $refId = $result['data']['ref_id'] ?? null;

                DB::transaction(function () use ($record) {
                    $locked = BusinessPlugin::where('id', $record->id)->lockForUpdate()->first();
                    if ($locked && !$locked->is_purchased) {
                        $locked->update([
                            'is_purchased' => true,
                            'purchased_at' => Carbon::now(),
                        ]);
                    }
                });

                if ($wantsJson) {
                    return response()->json([
                        'success'    => true,
                        'message'    => 'پرداخت با موفقیت تایید شد و افزونه فعال گردید.',
                        'plugin_key' => $record->plugin_key,
                        'ref_id'     => $refId ? (string) $refId : null,
                    ]);
                }

                return redirect("{$frontendUrl}?payment=success&plugin={$record->plugin_key}");
            }
        } catch (\Throwable $e) {
            // خطا در تایید
        }

        if ($wantsJson) {
            return response()->json([
                'success'    => false,
                'message'    => 'تایید تراکنش از سمت درگاه بانکی ناموفق بود.',
                'plugin_key' => $record->plugin_key,
            ], 422);
        }

        return redirect("{$frontendUrl}?payment=failed&plugin={$record->plugin_key}");
    }

    /**
     * هندلر عمومی برای روت‌های داینامیک plugins/{pluginKey}/config
     */
    public function saveConfig(Request $request, ?string $pluginKey = null): JsonResponse
    {
        if ($pluginKey === 'sms_notification' || $request->has('owner_phone') || $request->has('config.owner_phone')) {
            return $this->saveSmsConfig($request);
        }

        return $this->saveStoreOrderingConfig($request);
    }

    public function savePluginConfig(Request $request, ?string $pluginKey = null): JsonResponse
    {
        return $this->saveConfig($request, $pluginKey);
    }

    public function saveSmsConfig(Request $request): JsonResponse
    {
        return app(DashboardSmsPluginController::class)->updateSettings($request);
    }

    public function saveSmsNotificationConfig(Request $request): JsonResponse
    {
        return app(DashboardSmsPluginController::class)->updateSettings($request);
    }

//    public function saveStoreOrderingConfig(Request $request): JsonResponse
//    {
//        $business = $request->user()->business;
//        if (!$business) {
//            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
//        }
//
//        // اگر درخواست مربوط به تنظیمات پیامک بود که اشتباهاً به این متد روت شده، پاس بده به متد پیامک
//        if ($request->has('owner_phone') || $request->has('config.owner_phone')) {
//            return $this->saveSmsConfig($request);
//        }
//
//        $hasPlugin = BusinessPlugin::where('business_id', $business->id)
//            ->where('plugin_key', 'store_ordering')
//            ->where('is_purchased', true)
//            ->exists();
//
//        if (!$hasPlugin) {
//            return response()->json(['success' => false, 'message' => 'ابتدا باید افزونه ثبت سفارش فروشگاهی را فعال کنید.'], 403);
//        }
//
//        $validated = $request->validate([
//            'config'                         => 'required|array',
//            'config.enable_card_to_card'     => 'required|boolean',
//            'config.card_instructions'       => 'nullable|string|max:1000',
//            'config.enable_custom_gateway'   => 'required|boolean',
//            'config.custom_gateway_provider' => 'nullable|string|in:zarinpal,zibal,payping,idpay,nextpay',
//            'config.custom_gateway_merchant' => 'nullable|string|max:150',
//            'config.enable_vizotag_gateway'  => 'required|boolean',
//            'config.settlement_sheba'        => ['nullable', 'string', 'regex:/^IR\d{24}$/i'],
//        ]);
//
//        $cfg = $validated['config'];
//
//        if ($cfg['enable_vizotag_gateway'] && empty($cfg['settlement_sheba'])) {
//            return response()->json([
//                'success' => false,
//                'message' => 'برای فعال‌سازی درگاه امن ویزوتگ، وارد کردن شماره شبا (IR + ۲۴ رقم) الزامی است.',
//            ], 422);
//        }
//
//        StoreOrderSetting::updateOrCreate(
//            ['business_id' => $business->id],
//            [
//                'enable_card_to_card'     => $cfg['enable_card_to_card'],
//                'card_instructions'       => $cfg['card_instructions'] ?? null,
//                'enable_custom_gateway'   => $cfg['enable_custom_gateway'],
//                'custom_gateway_provider' => $cfg['custom_gateway_provider'] ?? null,
//                'custom_gateway_merchant' => $cfg['custom_gateway_merchant'] ?? null,
//                'enable_vizotag_gateway'  => $cfg['enable_vizotag_gateway'],
//                'settlement_sheba'        => !empty($cfg['settlement_sheba']) ? strtoupper($cfg['settlement_sheba']) : null,
//            ]
//        );
//
//        return response()->json([
//            'success' => true,
//            'message' => 'تنظیمات پرداخت فروشگاه با موفقیت ذخیره شد.',
//        ]);
//    }

    public function saveStoreOrderingConfig(Request $request): JsonResponse
    {
        try {
            $business = $request->user()->business;

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکاری یافت نشد.',
                ], 404);
            }

            $hasPlugin = BusinessPlugin::where('business_id', $business->id)
                ->where('plugin_key', 'store_ordering')
                ->where('is_purchased', true)
                ->exists();

            if (!$hasPlugin) {
                return response()->json([
                    'success' => false,
                    'message' => 'ابتدا باید افزونه ثبت سفارش فروشگاهی را فعال کنید.',
                ], 403);
            }

            // درخواست شما به‌صورت تخت ارسال می‌شود،
            // ولی اگر داخل config هم باشد پشتیبانی می‌شود.
            $data = $request->input('config');

            if (!is_array($data)) {
                $data = $request->all();
            }

            $validator = Validator::make($data, [
                'enable_card_to_card'     => ['required', 'boolean'],
                'card_instructions'       => ['nullable', 'string', 'max:1000'],
                'enable_custom_gateway'   => ['required', 'boolean'],
                'custom_gateway_provider' => ['nullable', 'string', 'max:100'],
                'custom_gateway_merchant' => ['nullable', 'string', 'max:150'],
                'enable_vizotag_gateway'  => ['required', 'boolean'],
                'settlement_sheba'        => ['nullable', 'string', 'max:34'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'اطلاعات ارسال‌شده صحیح نیست.',
                    'errors'  => $validator->errors(),
                ], 422);
            }

            $data = $validator->validated();

            $sheba = trim((string) ($data['settlement_sheba'] ?? ''));

            if ($sheba !== '') {
                $sheba = strtoupper(str_replace([' ', '-'], '', $sheba));

                if (substr($sheba, 0, 2) !== 'IR') {
                    $sheba = 'IR' . $sheba;
                }

                if (!preg_match('/^IR[0-9]{24}$/', $sheba)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'شماره شبا باید با IR و سپس ۲۴ رقم باشد.',
                    ], 422);
                }
            } else {
                $sheba = null;
            }

            StoreOrderSetting::updateOrCreate(
                [
                    'business_id' => $business->id,
                ],
                [
                    'enable_card_to_card'     => (bool) $data['enable_card_to_card'],
                    'card_instructions'       => $data['card_instructions'] ?? null,
                    'enable_custom_gateway'   => (bool) $data['enable_custom_gateway'],
                    'custom_gateway_provider' => $data['custom_gateway_provider'] ?? null,
                    'custom_gateway_merchant' => $data['custom_gateway_merchant'] ?? null,
                    'enable_vizotag_gateway'  => (bool) $data['enable_vizotag_gateway'],
                    'settlement_sheba'        => $sheba,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'تنظیمات پرداخت فروشگاه با موفقیت ذخیره شد.',
            ]);
        } catch (\Throwable $e) {
            \Log::error('Store ordering config save failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ذخیره تنظیمات فروشگاه انجام نشد.',
            ], 500);
        }
    }




    public function orders(Request $request): JsonResponse
    {
        $business = $request->user()->business;
        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        BusinessStoreOrder::where('business_id', $business->id)
            ->where('payment_status', 'awaiting_payment')
            ->where('expires_at', '<=', Carbon::now())
            ->delete();

        $orders = BusinessStoreOrder::with('items')
            ->where('business_id', $business->id)
            ->orderByDesc('id')
            ->get();

        $data = $orders->map(function (BusinessStoreOrder $order) {
            return [
                'id'             => $order->id,
                'order_code'     => $order->order_code,
                'customer_name'  => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'address'        => $order->address,
                'postal_code'    => $order->postal_code,
                'latitude'       => (float) $order->latitude,
                'longitude'      => (float) $order->longitude,
                'total_amount'   => (int) $order->total_amount,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'order_status'   => $order->order_status,
                'receipt_text'   => $order->receipt_text,
                'receipt_image'  => $order->receipt_image ? url('storage/' . $order->receipt_image) : null,
                'vizotag_fee'    => (int) $order->vizotag_fee,
                'created_at'     => $order->created_at?->timezone('Asia/Tehran')->format('Y/m/d H:i'),
                'items'          => $order->items->map(fn($i) => [
                    'id'       => $i->id,
                    'name'     => $i->name,
                    'price'    => (int) $i->price,
                    'quantity' => (int) $i->quantity,
                ]),
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    public function updateOrderStatus(Request $request, int $orderId, OrderSmsNotificationService $smsService): JsonResponse
    {
        $business = $request->user()->business;
        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکاری یافت نشد.'], 404);
        }

        $validated = $request->validate([
            'order_status'   => 'nullable|string|in:pending,confirmed,shipped,delivered,cancelled',
            'payment_status' => 'nullable|string|in:awaiting_payment,receipt_uploaded,paid,rejected',
        ]);

        $order = BusinessStoreOrder::where('id', $orderId)
            ->where('business_id', $business->id)
            ->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'سفارش مورد نظر یافت نشد.'], 404);
        }

        $oldOrderStatus   = (string) $order->order_status;
        $oldPaymentStatus = (string) $order->payment_status;

        $updates = [];
        if (!empty($validated['order_status'])) {
            $updates['order_status'] = $validated['order_status'];
        }
        if (!empty($validated['payment_status'])) {
            $updates['payment_status'] = $validated['payment_status'];
            if ($validated['payment_status'] === 'paid' && !$order->paid_at) {
                $updates['paid_at'] = Carbon::now();
            }
        }

        $order->update($updates);

        $statusChanged = (!empty($validated['order_status']) && $validated['order_status'] !== $oldOrderStatus)
            || (!empty($validated['payment_status']) && $validated['payment_status'] === 'rejected' && $oldPaymentStatus !== 'rejected');

        if ($statusChanged) {
            $smsService->handleOrderStatusNotification($order->fresh());
        }

        return response()->json([
            'success' => true,
            'message' => 'وضعیت سفارش به‌روزرسانی شد.',
        ]);
    }
}
