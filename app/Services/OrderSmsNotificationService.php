<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessPlugin;
use App\Models\BusinessSmsSetting;
use App\Models\BusinessStoreOrder;
use App\Models\SmsGlobalSetting;
use App\Models\SmsLog;
use App\Models\SmsWalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderSmsNotificationService
{
    /**
     * ارسال پیامک هنگام ثبت سفارش جدید (هم برای مدیر کسب‌وکار و هم برای مشتری)
     */
    public function handleNewOrderNotifications(BusinessStoreOrder $order): void
    {
        try {
            // جلوگیری از ارسال تکراری برای یک سفارش
            $alreadyProcessed = SmsLog::where('order_id', $order->id)
                ->where('event', 'new_order')
                ->exists();

            if ($alreadyProcessed) {
                return;
            }

            $business = Business::with('user')->find($order->business_id);
            if (!$business) {
                return;
            }

            $global = SmsGlobalSetting::first();
            if ($global && !$global->is_plugin_enabled) {
                return;
            }

            $settings = BusinessSmsSetting::firstOrCreate(
                ['business_id' => $business->id],
                [
                    'wallet_balance'                  => 0,
                    'owner_phone'                     => $business->user?->phone,
                    'notify_owner_on_new_order'       => true,
                    'notify_customer_on_new_order'    => true,
                    'notify_customer_on_order_status' => true,
                ]
            );

            $hasPlugin = BusinessPlugin::where('business_id', $business->id)
                ->where('plugin_key', 'sms_notification')
                ->where('is_purchased', true)
                ->exists();

            if (!$hasPlugin && (int) $settings->wallet_balance <= 0) {
                return;
            }

            $costPerSms    = (int) ($global?->cost_per_sms ?: 1500);
            $orderCode     = (string) ($order->order_code ?: $order->id);
            $customerName  = mb_substr((string) ($order->customer_name ?: 'مشتری'), 0, 24);
            $businessName  = mb_substr((string) ($business->name ?: 'فروشگاه'), 0, 24);
            $formattedCost = number_format((int) $order->total_amount);

            // ۱. ارسال پیامک سفارش جدید به مدیر کسب‌وکار (فروشنده)
            $ownerPhone = $settings->owner_phone ?: $business->user?->phone;
            $ownerTemplateId = $global?->owner_new_order_template_id
                ?: config('services.smsir.owner_new_order_template_id', env('SMSIR_OWNER_NEW_ORDER_TEMPLATE_ID'));

            if ($settings->notify_owner_on_new_order && !empty($ownerPhone)) {
                $this->chargeAndSendVerifySms(
                    business: $business,
                    settings: $settings,
                    orderId: $order->id,
                    recipientType: 'owner',
                    event: 'new_order',
                    mobile: $ownerPhone,
                    templateId: (string) $ownerTemplateId,
                    cost: $costPerSms,
                    parameters: [
                        ['name' => 'ORDER_NUMBER', 'value' => $orderCode],
                        ['name' => 'ORDER_CODE', 'value' => $orderCode],
                        ['name' => 'CUSTOMER', 'value' => $customerName],
                        ['name' => 'CUSTOMER_NAME', 'value' => $customerName],
                        ['name' => 'BUSINESS', 'value' => $businessName],
                        ['name' => 'BUSINESS_NAME', 'value' => $businessName],
                        ['name' => 'TOTAL_AMOUNT', 'value' => $formattedCost],
                        ['name' => 'AMOUNT', 'value' => $formattedCost],
                        ['name' => 'PRICE', 'value' => $formattedCost],
                    ]
                );
            }

            // ۲. ارسال پیامک ثبت سفارش به مشتری
            $customerTemplateId = $global?->customer_new_order_template_id
                ?: config('services.smsir.customer_new_order_template_id', env('SMSIR_CUSTOMER_NEW_ORDER_TEMPLATE_ID'));

            if ($settings->notify_customer_on_new_order && !empty($order->customer_phone)) {
                $settings->refresh();
                $this->chargeAndSendVerifySms(
                    business: $business,
                    settings: $settings,
                    orderId: $order->id,
                    recipientType: 'customer',
                    event: 'new_order',
                    mobile: $order->customer_phone,
                    templateId: (string) $customerTemplateId,
                    cost: $costPerSms,
                    parameters: [
                        ['name' => 'CUSTOMER', 'value' => $customerName],
                        ['name' => 'CUSTOMER_NAME', 'value' => $customerName],
                        ['name' => 'BUSINESS', 'value' => $businessName],
                        ['name' => 'BUSINESS_NAME', 'value' => $businessName],
                        ['name' => 'ORDER_NUMBER', 'value' => $orderCode],
                        ['name' => 'ORDER_CODE', 'value' => $orderCode],
                        ['name' => 'TOTAL_AMOUNT', 'value' => $formattedCost],
                        ['name' => 'AMOUNT', 'value' => $formattedCost],
                        ['name' => 'PRICE', 'value' => $formattedCost],
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::error('OrderSmsNotificationService@handleNewOrderNotifications error: ' . $e->getMessage());
        }
    }

    /**
     * ارسال پیامک هنگام تغییر وضعیت سفارش به مشتری
     */
    public function handleOrderStatusNotification(BusinessStoreOrder $order): void
    {
        try {
            $business = Business::with('user')->find($order->business_id);
            if (!$business || empty($order->customer_phone)) {
                return;
            }

            $global = SmsGlobalSetting::first();
            if ($global && !$global->is_plugin_enabled) {
                return;
            }

            $settings = BusinessSmsSetting::where('business_id', $business->id)->first();
            if (!$settings || !$settings->notify_customer_on_order_status) {
                return;
            }

            $statusTemplateId = $global?->customer_status_template_id
                ?: config('services.smsir.customer_status_template_id', env('SMSIR_CUSTOMER_STATUS_TEMPLATE_ID'));

            $costPerSms   = (int) ($global?->cost_per_sms ?: 1500);
            $orderCode    = (string) ($order->order_code ?: $order->id);
            $statusLabel  = $this->translateOrderStatus($order->order_status, $order->payment_status);
            $customerName = mb_substr((string) ($order->customer_name ?: 'مشتری'), 0, 24);
            $businessName = mb_substr((string) ($business->name ?: 'فروشگاه'), 0, 24);

            $this->chargeAndSendVerifySms(
                business: $business,
                settings: $settings,
                orderId: $order->id,
                recipientType: 'customer',
                event: 'status_change',
                mobile: $order->customer_phone,
                templateId: (string) $statusTemplateId,
                cost: $costPerSms,
                parameters: [
                    ['name' => 'CUSTOMER', 'value' => $customerName],
                    ['name' => 'CUSTOMER_NAME', 'value' => $customerName],
                    ['name' => 'ORDER_NUMBER', 'value' => $orderCode],
                    ['name' => 'ORDER_CODE', 'value' => $orderCode],
                    ['name' => 'STATUS', 'value' => $statusLabel],
                    ['name' => 'BUSINESS', 'value' => $businessName],
                    ['name' => 'BUSINESS_NAME', 'value' => $businessName],
                ]
            );
        } catch (\Throwable $e) {
            Log::error('OrderSmsNotificationService@handleOrderStatusNotification error: ' . $e->getMessage());
        }
    }

    protected function translateOrderStatus(?string $orderStatus, ?string $paymentStatus): string
    {
        if ($paymentStatus === 'rejected') {
            return 'رد فیش پرداخت';
        }

        return match ($orderStatus) {
            'pending'   => 'در انتظار بررسی',
            'confirmed' => 'تایید و در حال آماده‌سازی',
            'shipped'   => 'ارسال شده',
            'delivered' => 'تحویل داده شده',
            'cancelled' => 'لغو شده',
            default     => 'به‌روزرسانی شده',
        };
    }

    protected function chargeAndSendVerifySms(
        Business $business,
        BusinessSmsSetting $settings,
        ?int $orderId,
        string $recipientType,
        string $event,
        string $mobile,
        string $templateId,
        int $cost,
        array $parameters
    ): bool {
        if (empty(trim($templateId))) {
            SmsLog::create([
                'business_id'       => $business->id,
                'order_id'          => $orderId,
                'recipient_type'    => $recipientType,
                'event'             => $event,
                'mobile'            => $mobile,
                'template_id'       => null,
                'cost'              => 0,
                'status'            => 'failed',
                'provider_response' => 'کد قالب (Template ID) در تنظیمات ادمین پیامک ثبت نشده است.',
            ]);
            return false;
        }

        if ((int) $settings->wallet_balance < $cost) {
            SmsLog::create([
                'business_id'       => $business->id,
                'order_id'          => $orderId,
                'recipient_type'    => $recipientType,
                'event'             => $event,
                'mobile'            => $mobile,
                'template_id'       => $templateId,
                'cost'              => 0,
                'status'            => 'failed',
                'provider_response' => 'موجودی کیف پول پیامک کافی نیست.',
            ]);
            return false;
        }

        $apiKey = config('services.smsir.api_key')
            ?: config('smsir.api_key')
                ?: env('SMSIR_API_KEY')
                    ?: env('SMS_IR_API_KEY');

        if (empty($apiKey)) {
            SmsLog::create([
                'business_id'       => $business->id,
                'order_id'          => $orderId,
                'recipient_type'    => $recipientType,
                'event'             => $event,
                'mobile'            => $mobile,
                'template_id'       => $templateId,
                'cost'              => 0,
                'status'            => 'failed',
                'provider_response' => 'کلید وب‌سرویس SMSIR_API_KEY در فایل .env تنظیم نشده است.',
            ]);
            return false;
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'X-API-KEY'    => $apiKey,
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                ])
                ->post('https://api.sms.ir/v1/send/verify', [
                    'mobile'     => $mobile,
                    'templateId' => (int) $templateId,
                    'parameters' => $parameters,
                ]);

            $body   = $response->json();
            $status = $body['status'] ?? 0;

            if ($response->successful() && $status == 1) {
                $messageId = $body['data']['messageId'] ?? null;

                DB::transaction(function () use ($business, $orderId, $recipientType, $event, $mobile, $templateId, $cost, $messageId, $body) {
                    $lockedSettings = BusinessSmsSetting::where('business_id', $business->id)
                        ->lockForUpdate()
                        ->first();

                    $newBalance = max(0, ((int) $lockedSettings->wallet_balance) - $cost);
                    $lockedSettings->update(['wallet_balance' => $newBalance]);

                    SmsWalletTransaction::create([
                        'business_id'   => $business->id,
                        'user_id'       => $business->user_id,
                        'type'          => 'deduct',
                        'amount'        => $cost,
                        'balance_after' => $newBalance,
                        'status'        => 'paid',
                        'description'   => "ارسال پیامک ({$event}) به {$mobile}",
                    ]);

                    SmsLog::create([
                        'business_id'         => $business->id,
                        'order_id'            => $orderId,
                        'recipient_type'      => $recipientType,
                        'event'               => $event,
                        'mobile'              => $mobile,
                        'template_id'         => $templateId,
                        'cost'                => $cost,
                        'status'              => 'sent',
                        'provider_message_id' => $messageId ? (string) $messageId : null,
                        'provider_response'   => json_encode($body, JSON_UNESCAPED_UNICODE),
                    ]);
                });

                return true;
            }

            SmsLog::create([
                'business_id'       => $business->id,
                'order_id'          => $orderId,
                'recipient_type'    => $recipientType,
                'event'             => $event,
                'mobile'            => $mobile,
                'template_id'       => $templateId,
                'cost'              => 0,
                'status'            => 'failed',
                'provider_response' => json_encode($body, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Throwable $e) {
            SmsLog::create([
                'business_id'       => $business->id,
                'order_id'          => $orderId,
                'recipient_type'    => $recipientType,
                'event'             => $event,
                'mobile'            => $mobile,
                'template_id'       => $templateId,
                'cost'              => 0,
                'status'            => 'failed',
                'provider_response' => $e->getMessage(),
            ]);
        }

        return false;
    }
}
