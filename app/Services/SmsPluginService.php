<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessPlugin;
use App\Models\BusinessStoreOrder;
use App\Models\SmsGlobalSetting;
use App\Models\SmsLog;
use App\Models\SmsPluginSetting;
use App\Models\SmsWalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsPluginService
{
    /**
     * فراخوانی خودکار هنگام ثبت/پرداخت سفارش جدید
     * ۱. ارسال پیامک با قالب مسئول فروشگاه
     * ۲. ارسال پیامک با قالب مشتری
     */
    public function handleNewOrderNotifications(BusinessStoreOrder $order): void
    {
        $order->loadMissing('business.user');
        $business = $order->business;

        if (!$business || !$this->isPluginPurchased($business->id)) {
            return;
        }

        $setting = SmsPluginSetting::firstOrCreate(
            ['business_id' => $business->id],
            [
                'wallet_balance'                  => 0,
                'owner_phone'                     => $business->user?->phone ?? $business->phone,
                'notify_owner_on_new_order'       => true,
                'notify_customer_on_new_order'    => true,
                'notify_customer_on_order_status' => true,
            ]
        );

        $global = SmsGlobalSetting::current();

        // ۱. پیامک ثبت سفارش برای مسئول فروشگاه
        if ($setting->notify_owner_on_new_order && !empty($global->owner_new_order_template_id)) {
            $ownerPhone = $setting->owner_phone ?: ($business->user?->phone ?: $business->phone);
            if (!empty($ownerPhone)) {
                $price = (int) $global->owner_new_order_price;
                $text  = "سفارش جدید {$order->order_code} توسط {$order->customer_name} به مبلغ " . number_format($order->total_amount) . " تومان ثبت شد.";

                $this->chargeAndSendByTemplate(
                    business: $business,
                    orderId: $order->id,
                    recipientPhone: $ownerPhone,
                    eventType: 'owner_new_order',
                    price: $price,
                    templateId: (int) $global->owner_new_order_template_id,
                    parameters: [
                        ['name' => 'ORDER_CODE', 'value' => (string) $order->order_code],
                        ['name' => 'CUSTOMER', 'value' => (string) $order->customer_name],
                        ['name' => 'AMOUNT', 'value' => number_format($order->total_amount)],
                    ],
                    logText: $text,
                    description: "هزینه پیامک ثبت سفارش ({$order->order_code}) به مسئول فروشگاه"
                );
            }
        }

        // ۲. پیامک ثبت سفارش برای مشتری
        if (
            $setting->notify_customer_on_new_order &&
            !empty($order->customer_phone) &&
            !empty($global->customer_new_order_template_id)
        ) {
            $price = (int) $global->customer_new_order_price;
            $text  = "{$order->customer_name} عزیز، سفارش شما با کد {$order->order_code} در {$business->name} ثبت شد.";

            $this->chargeAndSendByTemplate(
                business: $business,
                orderId: $order->id,
                recipientPhone: $order->customer_phone,
                eventType: 'customer_new_order',
                price: $price,
                templateId: (int) $global->customer_new_order_template_id,
                parameters: [
                    ['name' => 'CUSTOMER', 'value' => (string) $order->customer_name],
                    ['name' => 'ORDER_CODE', 'value' => (string) $order->order_code],
                    ['name' => 'BUSINESS', 'value' => (string) $business->name],
                ],
                logText: $text,
                description: "هزینه پیامک ثبت سفارش ({$order->order_code}) به مشتری"
            );
        }
    }

    /**
     * فراخوانی خودکار هنگام تغییر وضعیت سفارش برای مشتری
     */
    public function handleOrderStatusNotification(BusinessStoreOrder $order): void
    {
        $order->loadMissing('business');
        $business = $order->business;

        if (!$business || empty($order->customer_phone) || !$this->isPluginPurchased($business->id)) {
            return;
        }

        $setting = SmsPluginSetting::where('business_id', $business->id)->first();
        if (!$setting || !$setting->notify_customer_on_order_status) {
            return;
        }

        $global = SmsGlobalSetting::current();
        if (empty($global->customer_status_template_id)) {
            return;
        }

        $price       = (int) $global->customer_order_status_price;
        $statusLabel = $this->translateOrderStatus($order->order_status, $order->payment_status);
        $text        = "{$order->customer_name} عزیز، وضعیت سفارش {$order->order_code} در {$business->name} به «{$statusLabel}» تغییر یافت.";

        $this->chargeAndSendByTemplate(
            business: $business,
            orderId: $order->id,
            recipientPhone: $order->customer_phone,
            eventType: 'customer_order_status',
            price: $price,
            templateId: (int) $global->customer_status_template_id,
            parameters: [
                ['name' => 'CUSTOMER', 'value' => (string) $order->customer_name],
                ['name' => 'ORDER_CODE', 'value' => (string) $order->order_code],
                ['name' => 'STATUS', 'value' => $statusLabel],
                ['name' => 'BUSINESS', 'value' => (string) $business->name],
            ],
            logText: $text,
            description: "هزینه پیامک تغییر وضعیت سفارش ({$order->order_code}) به مشتری"
        );
    }

    /**
     * بررسی فعال بودن افزونه برای کسب‌وکار
     */
    public function isPluginPurchased(int $businessId): bool
    {
        return BusinessPlugin::where('business_id', $businessId)
            ->where('plugin_key', 'sms_notification')
            ->where('is_purchased', true)
            ->exists();
    }

    /**
     * کسر اتمیک از کیف پول و ارسال پیامک با Template ID اختصاصی در SMS.ir
     */
    private function chargeAndSendByTemplate(
        Business $business,
        ?int $orderId,
        string $recipientPhone,
        string $eventType,
        int $price,
        int $templateId,
        array $parameters,
        string $logText,
        string $description
    ): bool {
        if ($templateId <= 0) {
            return false;
        }

        // ۱. کسر موجودی از کیف پول با lockForUpdate
        $deducted = DB::transaction(function () use ($business, $price, $eventType, $description) {
            $wallet = SmsPluginSetting::where('business_id', $business->id)->lockForUpdate()->first();
            if (!$wallet || $wallet->wallet_balance < $price) {
                return false;
            }

            $newBalance = max(0, $wallet->wallet_balance - $price);
            $wallet->update(['wallet_balance' => $newBalance]);

            SmsWalletTransaction::create([
                'business_id'   => $business->id,
                'type'          => 'deduct',
                'amount'        => $price,
                'balance_after' => $newBalance,
                'status'        => 'paid',
                'event_type'    => $eventType,
                'description'   => $description,
            ]);

            return true;
        });

        if (!$deducted) {
            return false;
        }

        // ۲. ارسال از طریق قالب SMS.ir
        $sendResult = $this->sendSmsIrVerify($recipientPhone, $templateId, $parameters);

        // ۳. بازگشت وجه به کیف پول در صورت خطای اپراتور پیامک
        if (!$sendResult['success']) {
            DB::transaction(function () use ($business, $price, $eventType) {
                $wallet = SmsPluginSetting::where('business_id', $business->id)->lockForUpdate()->first();
                if ($wallet) {
                    $newBalance = $wallet->wallet_balance + $price;
                    $wallet->update(['wallet_balance' => $newBalance]);

                    SmsWalletTransaction::create([
                        'business_id'   => $business->id,
                        'type'          => 'refund',
                        'amount'        => $price,
                        'balance_after' => $newBalance,
                        'status'        => 'paid',
                        'event_type'    => $eventType,
                        'description'   => 'بازگشت وجه به دلیل خطای اپراتور در ارسال پیامک',
                    ]);
                }
            });
        }

        // ۴. ثبت لاگ پیامک
        SmsLog::create([
            'business_id'       => $business->id,
            'order_id'          => $orderId,
            'recipient_phone'   => $recipientPhone,
            'event_type'        => $eventType,
            'message_text'      => "[Template #{$templateId}] " . $logText,
            'cost'              => $sendResult['success'] ? $price : 0,
            'status'            => $sendResult['success'] ? 'sent' : 'failed',
            'provider_response' => mb_substr($sendResult['response'] ?? '', 0, 490),
        ]);

        return $sendResult['success'];
    }

    /**
     * فراخوانی اندپوینت Verify در SMS.ir با Template ID
     */
    private function sendSmsIrVerify(string $mobile, int $templateId, array $parameters): array
    {
        $apiKey = config('services.smsir.api_key');
        if (empty($apiKey) || $templateId <= 0) {
            return ['success' => false, 'response' => 'Missing API key or Template ID'];
        }

        try {
            $response = Http::withHeaders([
                'x-api-key'    => $apiKey,
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ])->timeout(8)->post('https://api.sms.ir/v1/send/verify', [
                'mobile'     => $mobile,
                'templateId' => $templateId,
                'parameters' => $parameters,
            ]);

            return [
                'success'  => $response->successful(),
                'response' => $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error('SMS.ir template send error: ' . $e->getMessage());
            return ['success' => false, 'response' => 'Connection error'];
        }
    }

    /**
     * ترجمه وضعیت سفارش به فارسی برای متغیر #STATUS# در قالب پیامک
     */
    private function translateOrderStatus(?string $orderStatus, ?string $paymentStatus): string
    {
        if ($paymentStatus === 'rejected') {
            return 'رد فیش واریزی';
        }

        return match ($orderStatus) {
            'confirmed' => 'تایید و در حال آماده‌سازی',
            'shipped'   => 'ارسال شده',
            'delivered' => 'تحویل داده شده',
            'cancelled' => 'لغو شده',
            default     => 'در انتظار بررسی',
        };
    }
}
