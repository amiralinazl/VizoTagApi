<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessPlugin;
use App\Models\BusinessStoreOrder;
use App\Models\BusinessStoreOrderItem;
use App\Models\Product;
use App\Models\StoreOrderSetting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class PublicBusinessOrderController extends Controller
{
    /**
     * POST /api/public/business/{slug}/orders
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $business = Business::where('slug', $slug)->first();
        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکار یافت نشد.'], 404);
        }

        $hasPlugin = BusinessPlugin::where('business_id', $business->id)
            ->where('plugin_key', 'store_ordering')
            ->where('is_purchased', true)
            ->exists();

        if (!$hasPlugin) {
            return response()->json(['success' => false, 'message' => 'قابلیت ثبت سفارش برای این فروشگاه فعال نیست.'], 403);
        }

        $validated = $request->validate([
            'customer_name'      => 'required|string|max:150',
            'customer_phone'     => ['required', 'regex:/^09\d{9}$/'],
            'address'            => 'required|string|max:1000',
            'postal_code'        => 'nullable|string|max:15',
            'latitude'           => 'required|numeric|between:-90,90',
            'longitude'          => 'required|numeric|between:-180,180',
            'items'              => 'required|array|min:1|max:50',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity'   => 'required|integer|min:1|max:100',
        ]);

        // اعتبارسنجی قیمت محصولات از دیتابیس و محاسبه مجموع در سرور
        $productIds = collect($validated['items'])->pluck('product_id')->unique()->all();
        $products   = Product::where('business_id', $business->id)
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $totalAmount = 0;
        $itemsToSave = [];

        foreach ($validated['items'] as $row) {
            $product = $products->get($row['product_id']);
            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'یکی از محصولات انتخاب‌شده نامعتبر است.',
                ], 422);
            }

            $unitPrice    = (int) $product->price;
            $qty          = (int) $row['quantity'];
            $totalAmount += ($unitPrice * $qty);

            $itemsToSave[] = [
                'product_id' => $product->id,
                'name'       => $product->name,
                'price'      => $unitPrice,
                'quantity'   => $qty,
            ];
        }

        do {
            $orderCode = 'VZ-' . random_int(100000, 999999);
        } while (BusinessStoreOrder::where('order_code', $orderCode)->exists());

        $expiresAt = Carbon::now()->addHours(5);

        $order = DB::transaction(function () use ($business, $validated, $orderCode, $totalAmount, $expiresAt, $itemsToSave) {
            $created = BusinessStoreOrder::create([
                'order_code'     => $orderCode,
                'business_id'    => $business->id,
                'customer_name'  => $validated['customer_name'],
                'customer_phone' => $validated['customer_phone'],
                'address'        => $validated['address'],
                'postal_code'    => $validated['postal_code'] ?? null,
                'latitude'       => $validated['latitude'],
                'longitude'      => $validated['longitude'],
                'total_amount'   => $totalAmount,
                'payment_status' => 'awaiting_payment',
                'order_status'   => 'pending',
                'expires_at'     => $expiresAt,
            ]);

            foreach ($itemsToSave as $item) {
                $item['business_store_order_id'] = $created->id;
                BusinessStoreOrderItem::create($item);
            }

            return $created;
        });

        return response()->json([
            'success' => true,
            'data'    => [
                'order_code'   => $order->order_code,
                'total_amount' => (int) $order->total_amount,
                'expires_at'   => $order->expires_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * POST /api/public/orders/{orderCode}/pay
     */
    public function pay(Request $request, string $orderCode): JsonResponse
    {
        $order = BusinessStoreOrder::with('business')->where('order_code', $orderCode)->first();
        if (!$order) {
            return response()->json(['success' => false, 'message' => 'سفارش یافت نشد.'], 404);
        }

        if ($order->payment_status === 'paid') {
            return response()->json(['success' => false, 'message' => 'این سفارش قبلاً پرداخت شده است.'], 422);
        }

        if ($order->expires_at && Carbon::now()->greaterThan($order->expires_at)) {
            return response()->json([
                'success' => false,
                'message' => 'مهلت ۵ ساعته پرداخت این سفارش به پایان رسیده است. لطفاً مجدداً سفارش ثبت کنید.',
            ], 410);
        }

        $validated = $request->validate([
            'payment_method' => 'required|string|in:card_to_card,custom_gateway,vizotag_gateway',
            'receipt_text'   => 'nullable|string|max:500',
            'receipt_image'  => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $setting = StoreOrderSetting::where('business_id', $order->business_id)->first();
        $method  = $validated['payment_method'];

        // الف) پرداخت کارت‌به‌کارت
        if ($method === 'card_to_card') {
            if (!$setting || !$setting->enable_card_to_card) {
                return response()->json(['success' => false, 'message' => 'پرداخت کارت‌به‌کارت برای این فروشگاه غیرفعال است.'], 422);
            }

            if (!$request->filled('receipt_text') && !$request->hasFile('receipt_image')) {
                return response()->json(['success' => false, 'message' => 'لطفاً شماره پیگیری یا تصویر فیش واریزی را وارد کنید.'], 422);
            }

            $imagePath = $order->receipt_image;
            if ($request->hasFile('receipt_image')) {
                $imagePath = $request->file('receipt_image')->store('receipts', 'public');
            }

            // ۱. در متد pay() بلافاصله بعد از $order->update([...]) در بخش card_to_card:
            $order->update([
                'payment_method' => 'card_to_card',
                'payment_status' => 'receipt_uploaded',
                'receipt_text'   => $validated['receipt_text'] ?? $order->receipt_text,
                'receipt_image'  => $imagePath,
            ]);

            app(\App\Services\SmsPluginService::class)->handleNewOrderNotifications($order->fresh());

            return response()->json([
                'success' => true,
                'message' => 'فیش واریزی ثبت شد.',
            ]);

        }

        // ب) درگاه اختصاصی کسب‌وکار
        if ($method === 'custom_gateway') {
            if (!$setting || !$setting->enable_custom_gateway || empty($setting->custom_gateway_merchant)) {
                return response()->json(['success' => false, 'message' => 'درگاه پرداخت اختصاصی برای این فروشگاه پیکربندی نشده است.'], 422);
            }

            return $this->initiateGatewayPayment($order, 'custom_gateway', $setting->custom_gateway_merchant);
        }

        // ج) درگاه امن ویزوتگ
        if (!$setting || !$setting->enable_vizotag_gateway) {
            return response()->json(['success' => false, 'message' => 'درگاه پرداخت ویزوتگ برای این فروشگاه فعال نیست.'], 422);
        }

        return $this->initiateGatewayPayment($order, 'vizotag_gateway', config('services.zarinpal.merchant_id'));
    }

    /**
     * اتصال به درگاه پرداخت برای سفارش فروشگاه کسب‌وکار
     */
    private function initiateGatewayPayment(BusinessStoreOrder $order, string $method, string $merchantId): JsonResponse
    {
        $amountInRials = (int) $order->total_amount * 10;
        $isSandbox     = config('services.zarinpal.sandbox', false);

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
                'description'  => "پرداخت سفارش {$order->order_code} - فروشگاه {$order->business?->name}",
                'callback_url' => route('public.orders.payment.callback'),
                'metadata'     => ['mobile' => $order->customer_phone],
            ]);

            $result = $response->json();

            if (isset($result['data']['code']) && $result['data']['code'] == 100) {
                $order->update([
                    'payment_method' => $method,
                    'authority'      => $result['data']['authority'],
                ]);

                return response()->json([
                    'success'     => true,
                    'payment_url' => $startPayBase . $result['data']['authority'],
                ]);
            }
        } catch (\Throwable $e) {
            // خطا در اتصال به درگاه
        }

        return response()->json([
            'success' => false,
            'message' => 'خطا در برقراری ارتباط با درگاه پرداخت.',
        ], 502);
    }

    /**
     * GET /api/public/orders/payment/callback
     */
    public function paymentCallback(Request $request): RedirectResponse
    {
        $authority = $request->query('Authority');
        $status    = $request->query('Status');

        if (empty($authority)) {
            return redirect('https://vizotag.ir/?order_payment=failed');
        }

        $order = BusinessStoreOrder::with('business')->where('authority', $authority)->first();
        if (!$order) {
            return redirect('https://vizotag.ir/?order_payment=failed');
        }

        $slug = $order->business?->slug ?? '';

        if ($order->payment_status === 'paid') {
            return redirect("https://vizotag.ir/{$slug}?order_payment=success&order={$order->order_code}");
        }

        if ($status !== 'OK') {
            return redirect("https://vizotag.ir/{$slug}?order_payment=failed&order={$order->order_code}");
        }

        $setting    = StoreOrderSetting::where('business_id', $order->business_id)->first();
        $merchantId = $order->payment_method === 'custom_gateway'
            ? ($setting?->custom_gateway_merchant ?? '')
            : config('services.zarinpal.merchant_id');

        $isSandbox     = config('services.zarinpal.sandbox', false);
        $amountInRials = (int) ($order->total_amount * 10);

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
                $refId = (string) $result['data']['ref_id'];
                
// ۲. در متد paymentCallback() بلافاصله بعد از DB::transaction تایید پرداخت زرین‌پال:
                $justPaid = false;

                DB::transaction(function () use ($order, $refId, &$justPaid) {
                    $locked = BusinessStoreOrder::where('id', $order->id)->lockForUpdate()->first();
                    if ($locked && $locked->payment_status !== 'paid') {
                        $locked->update([
                            'payment_status' => 'paid',
                            'reference_id'   => $refId,
                            'vizotag_fee'    => $locked->payment_method === 'vizotag_gateway' ? 5000 : 0,
                            'is_settled'     => false,
                            'paid_at'        => Carbon::now(),
                        ]);
                        $justPaid = true;
                    }
                });

                if ($justPaid) {
                    app(\App\Services\SmsPluginService::class)->handleNewOrderNotifications($order->fresh());
                }

                return redirect("https://vizotag.ir/{$slug}?order_payment=success&order={$order->order_code}");
            }
        } catch (\Throwable $e) {
            // خطا در تایید
        }

        return redirect("https://vizotag.ir/{$slug}?order_payment=failed&order={$order->order_code}");
    }

    /**
     * DELETE /api/public/orders/{orderCode}
     */
    public function cancel(string $orderCode): JsonResponse
    {
        $order = BusinessStoreOrder::where('order_code', $orderCode)->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'سفارش یافت نشد.'], 404);
        }

        if ($order->payment_status !== 'awaiting_payment') {
            return response()->json(['success' => false, 'message' => 'امکان لغو سفارش پرداخت‌شده وجود ندارد.'], 422);
        }

        $order->delete();

        return response()->json([
            'success' => true,
            'message' => 'سفارش با موفقیت لغو و حذف شد.',
        ]);
    }
}