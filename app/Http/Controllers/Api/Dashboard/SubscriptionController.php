<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SubscriptionController extends Controller
{
    /**
     * ۱) دریافت لیست پلن‌های فعال برای صفحه تعرفه‌ها
     * GET /api/dashboard/plans
     */
    public function getPlans(): JsonResponse
    {
        $plans = Plan::where('is_active', true)->orderBy('base_price', 'asc')->get();

        return response()->json([
            'success' => true,
            'data'    => $plans,
        ], 200);
    }

    /**
     * ۲) استعلام تکی جهت صدور پیش‌فاکتور (پشتیبانی از slug یا id)
     * GET /api/dashboard/plans/{slug_or_id}
     */
    public function getPlanDetails($slug_or_id): JsonResponse
    {
        $plan = Plan::where('is_active', true)
            ->where(function ($q) use ($slug_or_id) {
                $q->where('slug', $slug_or_id)->orWhere('id', $slug_or_id);
            })
            ->first();

        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'پلن مورد نظر یافت نشد یا غیرفعال است.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $plan,
        ], 200);
    }

    /**
     * دریافت وضعیت جاری اشتراک و سقف لیمیت‌های فعال
     * GET /api/dashboard/subscription
     */
    public function getSubscriptionStatus(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکاری یافت نشد.',
            ], 404);
        }

        $activeSub = Subscription::where('business_id', $business->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        $planSlug = $activeSub ? $activeSub->plan_id : ($business->plan ?? 'normal');
        $plan = Plan::where('slug', $planSlug)->orWhere('id', $planSlug)->first();

        $now = Carbon::now();
        $expiresAt = ($activeSub && $activeSub->expires_at) ? Carbon::parse($activeSub->expires_at) : null;
        $daysRemaining = ($expiresAt && $expiresAt->isFuture()) ? (int) $now->diffInDays($expiresAt, false) : 0;

        // استخراج محدودیت‌های پویا از جدول پلن‌ها (0 = نامحدود)
        $maxProducts = $plan ? (int) $plan->max_products : 10;
        $maxServices = $plan ? (int) $plan->max_services : 5;
        $maxCustomers = $plan ? (int) $plan->max_customers : 50;
        $themeAccess = $plan ? $plan->theme_access : 'basic';

        $queuedPlans = Subscription::where('business_id', $business->id)
            ->whereIn('status', ['queued', 'reserved'])
            ->oldest('id')
            ->get()
            ->map(function ($qSub) {
                $qPlan = Plan::where('slug', $qSub->plan_id)->orWhere('id', $qSub->plan_id)->first();
                return [
                    'id'         => $qSub->id,
                    'plan_name'  => $qPlan ? $qPlan->name : 'اشتراک رزرو شده',
                    'duration'   => $qPlan ? $qPlan->duration_days : 30,
                    'created_at' => Carbon::parse($qSub->created_at)->format('Y-m-d H:i:s'),
                ];
            });

        return response()->json([
            'success'      => true,
            'subscription' => [
                'plan_id'        => $plan ? $plan->slug : 'normal',
                'plan_name'      => $plan ? $plan->name : 'پلن پیش‌فرض',
                'days_left'      => $daysRemaining,
                'days_remaining' => $daysRemaining,
                'expires_at'     => $expiresAt ? $expiresAt->toDateTimeString() : 'نامحدود',
                'max_products'   => $maxProducts,
                'max_services'   => $maxServices,
                'max_customers'  => $maxCustomers,
                'theme_access'   => $themeAccess,
                'queued_plans'   => $queuedPlans,
            ],
            'data' => [
                'plan_id'        => $plan ? $plan->slug : 'normal',
                'plan_name'      => $plan ? $plan->name : 'پلن پیش‌فرض',
                'days_remaining' => $daysRemaining,
                'expires_at'     => $expiresAt ? $expiresAt->toDateTimeString() : 'نامحدود',
                'max_products'   => $maxProducts,
                'max_services'   => $maxServices,
                'max_customers'  => $maxCustomers,
                'theme_access'   => $themeAccess,
                'queued_plans'   => $queuedPlans,
            ]
        ], 200);
    }

    /**
     * ۳) اتصال به درگاه بانکی شاپرک (زرین‌پال) بدون ارزش افزوده و کد تخفیف
     * POST /api/dashboard/subscription/purchase
     */
    public function purchase(Request $request): JsonResponse
    {
        $user = $request->user();
        $business = $user->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکاری برای این حساب کاربری یافت نشد.',
            ], 404);
        }

        $request->validate([
            'plan_id' => 'required|string',
        ]);

        $planKey = $request->input('plan_id');

        // ۱. واکشی پلن از دیتابیس
        $plan = Plan::where('is_active', true)
            ->where(function ($q) use ($planKey) {
                $q->where('slug', $planKey)->orWhere('id', $planKey);
            })
            ->first();

        if (!$plan) {
            return response()->json([
                'success' => false,
                'message' => 'پلن انتخاب‌شده یافت نشد یا در دسترس نیست.',
            ], 422);
        }

        $basePrice = (int) $plan->base_price;
        $discountPercent = (int) $plan->discount_percent;

        // ۲. محاسبه مبلغ نهایی: FinalPrice = base_price - (base_price * discount_percent / 100)
        $discountAmount = 0;
        if ($discountPercent > 0) {
            $discountAmount = (int) round(($basePrice * $discountPercent) / 100);
        }

        $amountToman = max(0, $basePrice - $discountAmount);
        $amountRial  = $amountToman * 10;
        $durationDays = $plan->duration_days ?: 30;

        // لغو فاکتورهای معلق قبلی کاربر
        Order::where('business_id', $business->id)
            ->where('status', 'pending')
            ->update(['status' => 'failed']);

        $orderId = 'INV-' . strtoupper($plan->slug) . '-' . random_int(1000, 9999);
        $frontendUrl = env('FRONTEND_URL', 'https://vizotag.ir');
        $callbackUrl = rtrim($frontendUrl, '/') . '/payment/callback';

        $order = Order::create([
            'id'              => $orderId,
            'business_id'     => $business->id,
            'plan_id'         => $plan->slug,
            'amount'          => $amountToman,
            'discount_amount' => $discountAmount,
            'vat_amount'      => 0, // مالیات صفر
            'status'          => 'pending',
        ]);

        // اگر مبلغ نهایی صفر بود (پلن رایگان یا ۱۰۰٪ تخفیف)
        if ($amountToman === 0) {
            DB::transaction(function () use ($order, $business, $plan, $durationDays) {
                $order->update([
                    'status'        => 'success',
                    'tracking_code' => 'FREE-' . random_int(100000, 999999),
                ]);

                $activeSub = Subscription::where('business_id', $business->id)
                    ->where('status', 'active')
                    ->where('expires_at', '>', Carbon::now())
                    ->first();

                if ($activeSub) {
                    Subscription::create([
                        'business_id' => $business->id,
                        'plan_id'     => $plan->slug,
                        'started_at'  => null,
                        'expires_at'  => null,
                        'status'      => 'queued',
                    ]);
                } else {
                    Subscription::create([
                        'business_id' => $business->id,
                        'plan_id'     => $plan->slug,
                        'started_at'  => Carbon::now(),
                        'expires_at'  => Carbon::now()->addDays($durationDays),
                        'status'      => 'active',
                    ]);
                    $business->update(['plan' => $plan->slug]);
                }
            });

            return response()->json([
                'success'     => true,
                'message'     => 'اشتراک شما با موفقیت فعال شد.',
                'order_id'    => $order->id,
                'payment_url' => null,
            ], 200);
        }

        // ۳. ارتباط با درگاه زرین‌پال
        $isSandbox = env('ZARINPAL_SANDBOX', false);
        $requestUrl = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/v4/payment/request.json'
            : 'https://payment.zarinpal.com/pg/v4/payment/request.json';

        $startPayBase = $isSandbox
            ? 'https://sandbox.zarinpal.com/pg/StartPay/'
            : 'https://payment.zarinpal.com/pg/StartPay/';

        try {
            $response = Http::withHeaders([
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ])->timeout(10)->post($requestUrl, [
                'merchant_id'  => env('ZARINPAL_MERCHANT_ID'),
                'amount'       => $amountRial,
                'description'  => "خرید اشتراک {$plan->name} برای {$business->name}",
                'callback_url' => $callbackUrl,
                'metadata'     => [
                    'mobile'   => $user->phone,
                    'order_id' => $orderId,
                ],
            ]);

            $result = $response->json();

            if (isset($result['data']['code']) && $result['data']['code'] == 100) {
                $authority = $result['data']['authority'];
                $order->update(['authority' => $authority]);

                return response()->json([
                    'success'     => true,
                    'order_id'    => $order->id,
                    'payment_url' => $startPayBase . $authority,
                ], 200);
            }

            $order->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'خطا در ارتباط با درگاه: ' . ($result['errors']['message'] ?? 'کد نامعتبر'),
            ], 400);

        } catch (\Throwable $e) {
            Log::error('ZarinPal Request Error: ' . $e->getMessage());
            $order->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'عدم پاسخگویی درگاه بانکی. لطفاً لحظاتی دیگر تلاش کنید.',
            ], 500);
        }
    }
    /**
     * تایید تراکنش درگاه زرین‌پال و فعال‌سازی اشتراک
     * GET/POST /api/payment/verify
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        $authority = $request->input('Authority') ?? $request->input('authority');
        $status = $request->input('Status') ?? $request->input('status');

        // ۱. بررسی ارسال پارامترها (اگر کاربر آدرس را مستقیم در مرورگر باز کند)
        if (!$authority) {
            return response()->json([
                'success' => false,
                'message' => 'شناسه ارجاع تراکنش (Authority) ارسال نشده است. این آدرس مخصوص کال‌بک درگاه بانکی است.',
            ], 400);
        }

        // ۲. انصراف کاربر در صفحه درگاه
        if ($status !== 'OK') {
            Order::where('authority', $authority)
                ->where('status', 'pending')
                ->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'پرداخت توسط کاربر لغو شد یا ناموفق بود.',
            ], 400);
        }

        try {
            // ۳. پیدا کردن فاکتور با authority
            $order = Order::where('authority', $authority)->first();

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => 'سفارشی با این شناسه پرداخت در سیستم ثبت نشده است.',
                ], 404);
            }

            // اگر قبلاً تایید شده است
            if ($order->status === 'success') {
                return response()->json([
                    'success'       => true,
                    'message'       => 'این تراکنش قبلاً با موفقیت تایید و ثبت شده است.',
                    'tracking_code' => $order->tracking_code,
                ], 200);
            }

            // ۴. واکشی اطلاعات پلن
            $plan = Plan::where('slug', $order->plan_id)
                ->orWhere('id', $order->plan_id)
                ->first();

            $durationDays = $plan ? (int) $plan->duration_days : 30;
            $amountRial = ((int) $order->amount) * 10;

            // ۵. استعلام وریفای از زرین‌پال
            $isSandbox = env('ZARINPAL_SANDBOX', false);
            $verifyUrl = $isSandbox
                ? 'https://sandbox.zarinpal.com/pg/v4/payment/verify.json'
                : 'https://payment.zarinpal.com/pg/v4/payment/verify.json';

            $response = Http::withHeaders([
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ])->timeout(12)->post($verifyUrl, [
                'merchant_id' => env('ZARINPAL_MERCHANT_ID'),
                'amount'      => $amountRial,
                'authority'   => $authority,
            ]);

            $result = $response->json();
            $code = $result['data']['code'] ?? null;
            $refId = $result['data']['ref_id'] ?? null;

            if ($code === 100 || $code === 101) {
                DB::transaction(function () use ($order, $refId, $plan, $durationDays) {
                    $order->update([
                        'status'        => 'success',
                        'tracking_code' => (string) ($refId ?? random_int(100000, 999999)),
                    ]);

                    $business = Business::find($order->business_id);
                    if ($business) {
                        $now = Carbon::now();

                        $activeSub = Subscription::where('business_id', $business->id)
                            ->where('status', 'active')
                            ->where('expires_at', '>', $now)
                            ->first();

                        if ($activeSub) {
                            Subscription::create([
                                'business_id' => $business->id,
                                'plan_id'     => $plan ? $plan->slug : $order->plan_id,
                                'started_at'  => null,
                                'expires_at'  => null,
                                'status'      => 'queued',
                            ]);
                        } else {
                            Subscription::create([
                                'business_id' => $business->id,
                                'plan_id'     => $plan ? $plan->slug : $order->plan_id,
                                'started_at'  => $now,
                                'expires_at'  => $now->copy()->addDays($durationDays),
                                'status'      => 'active',
                            ]);

                            $business->update([
                                'plan' => $plan ? $plan->slug : $order->plan_id,
                            ]);
                        }
                    }
                });

                return response()->json([
                    'success'       => true,
                    'message'       => 'پرداخت با موفقیت انجام و اشتراک شما فعال شد.',
                    'tracking_code' => $refId ?? $order->tracking_code,
                    'order_id'      => $order->id,
                ], 200);
            }

            $order->update(['status' => 'failed']);

            return response()->json([
                'success' => false,
                'message' => 'تایید پرداخت از سمت بانک ناموفق بود: ' . ($result['errors']['message'] ?? 'کد وضعیت ' . $code),
            ], 400);

        } catch (\Throwable $e) {
            Log::error('Payment Verify Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در تایید تراکنش: ' . $e->getMessage(),
            ], 500);
        }
    }
}