<?php

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\StoreProduct;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class StoreOrderController extends Controller
{
    /**
     * لیست محصولات معتبر
     * GET /api/store/products
     */
    public function getProducts(): JsonResponse
    {
        $products = StoreProduct::where('is_active', true)->get(['id', 'title', 'price']);

        return response()->json([
            'success' => true,
            'data'    => $products,
        ]);
    }

    /**
     * صدور پیش‌فاکتور و ایجاد لینک درگاه پرداخت
     * POST /api/store/orders/checkout
     */
    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer.full_name'     => 'required|string|max:150',
            'customer.national_code' => 'required|digits:10',
            'customer.phone'         => ['required', 'regex:/^09\d{9}$/'],
            'customer.province'      => 'required|string|max:50',
            'customer.postal_code'   => 'nullable|string|max:10',
            'customer.address'       => 'required|string',
            'customer.notes'         => 'nullable|string',
            'items'                  => 'required|array|min:1',
            'items.*.id'             => 'required|string',
            'items.*.quantity'       => 'required|integer|min:1|max:5',
            'items.*.variant'        => 'required|string|max:100',
        ]);

        $subtotal = 0;
        $orderItemsData = [];

        foreach ($validated['items'] as $item) {
            $baseProductId = explode('-', $item['id'])[0];
            $product = StoreProduct::where('id', $baseProductId)->where('is_active', true)->first();

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => "محصول با شناسه {$item['id']} نامعتبر است.",
                ], 422);
            }

            $subtotal += ($product->price * $item['quantity']);

            $orderItemsData[] = [
                'product_id' => $product->id,
                'variant'    => $item['variant'],
                'quantity'   => $item['quantity'],
                'unit_price' => $product->price,
            ];
        }

        $isIsfahan = trim($validated['customer']['province']) === 'اصفهان';
        $shippingFee = $isIsfahan ? 0 : 45000;
        $totalAmount = $subtotal + $shippingFee;

        $amountInRials = (int) ($totalAmount * 10);
        $orderNumber = 'VZ-' . rand(10000, 99999);

        $order = DB::transaction(function () use ($validated, $orderNumber, $subtotal, $shippingFee, $totalAmount, $orderItemsData) {
            $createdOrder = StoreOrder::create([
                'order_number'    => $orderNumber,
                'customer_name'   => $validated['customer']['full_name'],
                'national_code'   => $validated['customer']['national_code'],
                'phone'           => $validated['customer']['phone'],
                'province'        => $validated['customer']['province'],
                'postal_code'     => $validated['customer']['postal_code'] ?? null,
                'address'         => $validated['customer']['address'],
                'notes'           => $validated['customer']['notes'] ?? null,
                'subtotal_amount' => $subtotal,
                'shipping_fee'    => $shippingFee,
                'total_amount'    => $totalAmount,
                'status'          => 'pending_payment',
            ]);

            foreach ($orderItemsData as $item) {
                $item['order_id'] = $createdOrder->id;
                StoreOrderItem::create($item);
            }

            return $createdOrder;
        });

        $merchantId = config('services.zarinpal.merchant_id');
        $isSandbox  = config('services.zarinpal.sandbox');

        $requestUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/request.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/request.json';

        $startPayBase = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/StartPay/'
            : 'https://payment.zarinpal.com/pg/StartPay/';

        $response = Http::post($requestUrl, [
            'merchant_id'  => $merchantId,
            'amount'       => $amountInRials,
            'currency'     => 'IRR',
            'description'  => "پرداخت فاکتور فروشگاه ویزوتگ {$order->order_number}",
            'callback_url' => url('/api/store/payment/callback'),
            'metadata'     => [
                'mobile' => $order->phone,
            ],
        ]);

        $result = $response->json();

        if (isset($result['data']['code']) && $result['data']['code'] == 100) {
            $authority = $result['data']['authority'];
            $order->update(['authority' => $authority]);

            return response()->json([
                'success'      => true,
                'order_number' => $order->order_number,
                'total_amount' => (int) $order->total_amount,
                'payment_url'  => $startPayBase . $authority,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'خطا در اتصال به درگاه پرداخت بانکی.',
            'error'   => $result['errors'] ?? null,
        ], 500);
    }

    /**
     * کال‌بک بازگشت از درگاه پرداخت
     * GET /api/store/payment/callback
     */
    public function paymentCallback(Request $request): RedirectResponse
    {
        $authority = $request->query('Authority');
        $status = $request->query('Status');

        $order = StoreOrder::where('authority', $authority)->first();

        if (!$order) {
            return redirect('https://vizotag.ir/cart?payment=failed&reason=not_found');
        }

        if ($status !== 'OK') {
            $order->update(['status' => 'failed']);
            return redirect("https://vizotag.ir/cart?payment=canceled&order={$order->order_number}");
        }

        $merchantId = env('ZARINPAL_MERCHANT_ID');
        $isSandbox = env('ZARINPAL_SANDBOX', false);
        $amountInRials = (int) ($order->total_amount * 10);

        $verifyUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/verify.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/verify.json';

        $response = Http::post($verifyUrl, [
            'merchant_id' => $merchantId,
            'amount'      => $amountInRials,
            'authority'   => $authority,
        ]);

        $result = $response->json();

        if (isset($result['data']['code']) && in_array($result['data']['code'], [100, 101])) {
            $refId = (string) $result['data']['ref_id'];

            $order->update([
                'status'       => 'paid',
                'reference_id' => $refId,
                'paid_at'      => Carbon::now(),
            ]);

            return redirect("https://vizotag.ir/track-order?status=success&order={$order->order_number}&ref_id={$refId}");
        }

        $order->update(['status' => 'failed']);
        return redirect("https://vizotag.ir/cart?payment=failed&order={$order->order_number}");
    }

    /**
     * استعلام سفارشات با کد ملی (فقط سفارش‌های پرداخت‌شده و معتبر)
     * GET /api/store/orders/track?national_code=...
     */
    public function track(Request $request): JsonResponse
    {
        $request->validate([
            'national_code' => 'required|digits:10',
        ]);

        $orders = StoreOrder::with(['items.product'])
            ->where('national_code', $request->query('national_code'))
            ->whereIn('status', ['paid', 'shipped', 'delivered'])
            ->orderByDesc('id')
            ->get();

        $data = $orders->map(function ($order) {
            return [
                'order_number'         => $order->order_number,
                'customer_name'        => $order->customer_name,
                'total_amount'         => (int) $order->total_amount,
                'status'               => $order->status,
                'postal_tracking_code' => $order->postal_tracking_code,
                'created_at'           => $order->created_at ? $order->created_at->format('Y/m/d') : null,
                'items'                => $order->items->map(function ($item) {
                    return [
                        'title'    => $item->product ? $item->product->title : 'محصول نامشخص',
                        'variant'  => $item->variant,
                        'quantity' => $item->quantity,
                    ];
                }),
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }
}