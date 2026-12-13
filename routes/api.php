<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PublicProfileController;
use App\Http\Controllers\Api\TagResolverController;
use App\Http\Controllers\Api\Dashboard\ProfileController;
use App\Http\Controllers\Api\Dashboard\ProductController;
use App\Http\Controllers\Api\Dashboard\ServiceController;
use App\Http\Controllers\Api\Dashboard\CustomerController;
use App\Http\Controllers\Api\Dashboard\SettingsController;
use App\Http\Controllers\Api\Dashboard\SubscriptionController;
use App\Http\Controllers\Api\Dashboard\TagBindingController;
use App\Http\Controllers\Api\Dashboard\ScanAnalyticsController;
use App\Http\Controllers\Api\Dashboard\TicketController;
use App\Http\Controllers\Api\Dashboard\DiscountController;
use App\Http\Controllers\Api\Dashboard\DashboardPluginController;
use App\Http\Controllers\Api\Dashboard\DashboardSmsPluginController;
use App\Http\Controllers\Api\Admin\AdminDashboardController;
use App\Http\Controllers\Api\Admin\AdminCouponController;
use App\Http\Controllers\Api\Admin\AdminTicketController;
use App\Http\Controllers\Api\Admin\AdminAgentController;
use App\Http\Controllers\Api\Admin\AdminPlanController;
use App\Http\Controllers\Api\Admin\AdminAccountingController;
use App\Http\Controllers\Api\Admin\AdminKycSettingsController;
use App\Http\Controllers\Api\Admin\AdminStoreOrderController;
use App\Http\Controllers\Api\Admin\AdminAuthController;
use App\Http\Controllers\Api\Admin\AdminPluginController;
use App\Http\Controllers\Api\Admin\AdminSmsPluginController;
use App\Http\Controllers\Api\Store\StoreOrderController;
use App\Http\Controllers\Api\PublicBusinessOrderController;
use App\Http\Controllers\Auth\KycController;
use App\Http\Middleware\IsAdminMiddleware;
use App\Http\Controllers\SeoController;

/*
|--------------------------------------------------------------------------
| ۰. روت‌های نگهداری سرور (مخصوص هاست اشتراکی بدون SSH)
|--------------------------------------------------------------------------
*/
Route::get('/run-migrate', function () {
    try {
        Artisan::call('migrate', ['--force' => true]);
        return response()->json([
            'status' => 'success',
            'output' => Artisan::output(),
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage(),
        ], 500);
    }
});

Route::get('/clear-cache', function () {
    try {
        Artisan::call('optimize:clear');
        Artisan::call('cache:clear');

        // پاک کردن کش OPcache تا نسخه جدید فایل‌های PHP اجرا شود
        $opcacheCleared = function_exists('opcache_reset') ? opcache_reset() : false;

        return response()->json([
            'status'          => 'success',
            'message'         => 'تمام کش‌های لاراول و محدودیت‌های موقت با موفقیت پاک‌سازی شدند.',
            'opcache_cleared' => $opcacheCleared,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage(),
        ], 500);
    }
});

Route::get('/optimize-all', function () {
    try {
        Artisan::call('optimize:clear');
        Artisan::call('config:cache');
        Artisan::call('view:cache');

        return response()->json([
            'status'  => 'success',
            'message' => 'بهینه‌سازی و کش تنظیمات و ویوها با موفقیت فعال شد.',
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage(),
        ], 500);
    }
});

Route::get('/all-work', function () {
    try {
        Artisan::call('migrate', ['--force' => true]);
        $migrateOutput = trim(Artisan::output());

        Artisan::call('optimize:clear');
        Artisan::call('cache:clear');
        Artisan::call('config:cache');
        Artisan::call('view:cache');

        return response()->json([
            'status'         => 'success',
            'message'        => 'مایگریشن‌ها اجرا شدند، کش‌های قدیمی پاک شدند و بهینه‌سازی با موفقیت انجام شد.',
            'migrate_output' => $migrateOutput ?: 'Nothing to migrate.',
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage(),
        ], 500);
    }
});

// ⚠️ روت موقت عیب‌یابی: بعد از رفع مشکل حتماً حذف شود
Route::get('/debug-deploy', function () {
    $sms   = new \ReflectionClass(DashboardSmsPluginController::class);
    $store = new \ReflectionClass(DashboardPluginController::class);

    return response()->json([
        'base_path' => base_path(),
        'sms_controller' => [
            'file'                      => $sms->getFileName(),
            'modified_at'               => date('Y-m-d H:i:s', filemtime($sms->getFileName())),
            'has_saveConfig'            => $sms->hasMethod('saveConfig'),
            'has_updateSettings'        => $sms->hasMethod('updateSettings'),
            'has_walletPaymentCallback' => $sms->hasMethod('walletPaymentCallback'),
        ],
        'plugin_controller' => [
            'file'                        => $store->getFileName(),
            'modified_at'                 => date('Y-m-d H:i:s', filemtime($store->getFileName())),
            'has_saveStoreOrderingConfig' => $store->hasMethod('saveStoreOrderingConfig'),
        ],
    ]);
});

/*
|--------------------------------------------------------------------------
| ۱. احراز هویت و ثبت‌نام پیامکی (OTP Flow & KYC)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->middleware('throttle:auth-api')->group(function () {
    Route::post('/check-phone', [AuthController::class, 'checkPhone']);
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// احراز هویت ۳ مرحله‌ای کسب‌وکار و درگاه پرداخت
Route::middleware('auth:sanctum')->prefix('auth/kyc')->group(function () {
    Route::get('/status', [KycController::class, 'status']);
    Route::post('/step-1', [KycController::class, 'submitStep1']);
    Route::post('/step-2', [KycController::class, 'submitStep2'])->middleware('throttle:5,10');
    Route::post('/check-discount', [KycController::class, 'checkDiscount'])->middleware('throttle:15,1');
    Route::post('/step-3/pay', [KycController::class, 'initiatePayment'])->middleware('throttle:10,1');
});
Route::get('/auth/kyc/payment/callback', [KycController::class, 'paymentCallback'])->name('kyc.payment.callback');

/*
|--------------------------------------------------------------------------
| ۲. روت‌های عمومی و سخت‌افزاری تگ‌ها + ثبت سفارش عمومی فروشگاه‌ها
|--------------------------------------------------------------------------
*/
// ورود مدیر کل (نسخه قدیمی + ورود دو مرحله‌ای OTP ایمیلی)
Route::post('/admin/login', [AdminDashboardController::class, 'login'])
    ->middleware('throttle:admin-login');

Route::prefix('admin/login')->group(function () {
    Route::post('/send-otp', [AdminAuthController::class, 'sendOtp'])->middleware('throttle:5,5');
    Route::post('/verify-otp', [AdminAuthController::class, 'verifyOtp'])->middleware('throttle:10,5');
});

Route::middleware('throttle:public-api')->group(function () {
    // صفحه عمومی تگ / رزومه بر اساس slug
    Route::get('/public/business/{slug}', [PublicProfileController::class, 'show']);

    // تایید تراکنش اشتراک
    Route::match(['get', 'post'], '/payment/verify', [SubscriptionController::class, 'verifyPayment']);

    // استعلام عمومی و حل مقصد تگ‌های فیزیکی NFC و QR Code
    Route::get('/tags/resolve/{tag_code}', [TagResolverController::class, 'resolve']);
});

// ثبت سفارش و پرداخت مشتریان در صفحه عمومی کسب‌وکار (افزونه store_ordering)
Route::prefix('public')->group(function () {
    Route::post('/business/{slug}/orders', [PublicBusinessOrderController::class, 'store'])->middleware('throttle:15,1');
    Route::post('/orders/{orderCode}/pay', [PublicBusinessOrderController::class, 'pay'])->middleware('throttle:15,1');
    Route::delete('/orders/{orderCode}', [PublicBusinessOrderController::class, 'cancel']);
    Route::get('/orders/payment/callback', [PublicBusinessOrderController::class, 'paymentCallback'])
        ->name('public.orders.payment.callback');
});

// مسیرهای عمومی فروشگاه اصلی ویزوتگ (کارت و استند)
Route::prefix('store')->group(function () {
    Route::get('/products', [StoreOrderController::class, 'getProducts']);
    Route::post('/orders/checkout', [StoreOrderController::class, 'checkout']);
    Route::get('/payment/callback', [StoreOrderController::class, 'paymentCallback']);
    Route::get('/orders/track', [StoreOrderController::class, 'track']);
});

/*
|--------------------------------------------------------------------------
| ۳. روت‌های محافظت‌شده داشبورد کاربران (نیازمند توکن Bearer)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'throttle:dashboard-api'])->prefix('dashboard')->group(function () {
    // پروفایل کسب‌وکار
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::match(['post', 'put', 'patch'], '/profile', [ProfileController::class, 'update']);

    // مدیریت و اتصال کارت‌ها/تگ‌های فیزیکی NFC و QR Code
    Route::prefix('tags')->group(function () {
        Route::get('/', [TagBindingController::class, 'myTags']);
        Route::post('/bind', [TagBindingController::class, 'bind']);
        Route::put('/{tag_code}', [TagBindingController::class, 'updateTitle']);
        Route::delete('/{tag_code}', [TagBindingController::class, 'destroy']);
        Route::post('/{tag_code}/delete', [TagBindingController::class, 'destroy']);
    });

    // تیکت‌های پشتیبانی کاربر
    Route::prefix('tickets')->group(function () {
        Route::get('/', [TicketController::class, 'index']);
        Route::post('/', [TicketController::class, 'store']);
        Route::get('/{id}', [TicketController::class, 'show']);
        Route::post('/{id}/reply', [TicketController::class, 'reply']);
    });

    // آمار اسکن‌های فیزیکی کارت و استند
    Route::get('/analytics/scans', [ScanAnalyticsController::class, 'getBusinessScans']);

    // محصولات
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::match(['put', 'post'], '/products/{id}', [ProductController::class, 'update']);
    Route::delete('/products/{id}', [ProductController::class, 'destroy']);

    // خدمات
    Route::get('/services', [ServiceController::class, 'index']);
    Route::post('/services', [ServiceController::class, 'store']);
    Route::match(['put', 'post'], '/services/{id}', [ServiceController::class, 'update']);
    Route::delete('/services/{id}', [ServiceController::class, 'destroy']);

    // باشگاه مشتریان
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::post('/customers', [CustomerController::class, 'store']);
    Route::put('/customers/{id}', [CustomerController::class, 'update']);
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy']);

    // مشاهده تعرفه‌ها و استعلام تکی پلن‌ها
    Route::get('/plans', [SubscriptionController::class, 'getPlans']);
    Route::get('/plans/{slug_or_id}', [SubscriptionController::class, 'getPlanDetails']);

    // وضعیت اشتراک و اتصال به درگاه
    Route::prefix('subscription')->group(function () {
        Route::get('/', [SubscriptionController::class, 'getSubscriptionStatus']);
        Route::get('/current', [SubscriptionController::class, 'current']);
        Route::post('/purchase', [SubscriptionController::class, 'purchase']);
    });

    // اعتبارسنجی کد تخفیف
    Route::post('/discount/validate', [DiscountController::class, 'validateCoupon']);

    // مدیریت افزونه‌ها و سفارش‌های فروشگاه کسب‌وکار
    Route::prefix('plugins')->group(function () {
        Route::get('/', [DashboardPluginController::class, 'index']);
        Route::post('/{pluginKey}/purchase', [DashboardPluginController::class, 'purchase']);

        // تنظیمات افزونه ثبت سفارش فروشگاهی (store_ordering)
        Route::match(['post', 'put'], '/store_ordering/config', [DashboardPluginController::class, 'saveStoreOrderingConfig']);

        // تنظیمات، شارژ کیف پول و تاریخچه افزونه پیامک (sms_notification)
        Route::get('/sms_notification', [DashboardSmsPluginController::class, 'show']);
        Route::match(['post', 'put'], '/sms_notification/config', [DashboardSmsPluginController::class, 'updateSettings']);
        Route::post('/sms_notification/wallet/charge', [DashboardSmsPluginController::class, 'chargeWallet']);
        Route::post('/sms_notification/topup', [DashboardSmsPluginController::class, 'chargeWallet']);
        Route::get('/sms_notification/history', [DashboardSmsPluginController::class, 'logs']);
    });

    Route::prefix('orders')->group(function () {
        Route::get('/', [DashboardPluginController::class, 'orders']);
        Route::post('/{orderId}/status', [DashboardPluginController::class, 'updateOrderStatus']);
    });

    // تنظیمات داشبورد
    Route::get('/settings', [SettingsController::class, 'getSettings']);
    Route::put('/settings/account', [SettingsController::class, 'updateAccount']);
    Route::match(['post', 'put', 'patch'], '/settings/theme', [SettingsController::class, 'updateTheme']);
    Route::post('/settings/change-password', [SettingsController::class, 'changePassword']);
    Route::delete('/settings/account', [SettingsController::class, 'deleteAccount']);
    Route::patch('/settings/public-page', [SettingsController::class, 'updatePublicPage']);
    Route::post('/settings/layout', [SettingsController::class, 'updateLayout']);

    // تنظیمات تغییر شماره موبایل
    Route::post('/settings/request-phone-otp', [SettingsController::class, 'requestPhoneOtp']);
    Route::post('/settings/verify-phone-otp', [SettingsController::class, 'verifyPhoneOtp']);
});

// کال‌بک خرید افزونه در داشبورد (عمومی و بدون نیاز به توکن)
Route::get('/dashboard/plugins/payment/callback', [DashboardPluginController::class, 'paymentCallback'])
    ->name('dashboard.plugins.callback');

// کال‌بک شارژ کیف پول پیامک در داشبورد (عمومی و بدون نیاز به توکن)
Route::get('/dashboard/plugins/sms_notification/wallet/callback', [DashboardSmsPluginController::class, 'walletPaymentCallback'])
    ->name('dashboard.plugins.sms.wallet.callback');

Route::get('/dashboard/plugins/sms_notification/topup/callback', [DashboardSmsPluginController::class, 'walletPaymentCallback'])
    ->name('dashboard.plugins.sms.topup.callback');

/*
|--------------------------------------------------------------------------
| ۴. روت‌های اختصاصی پنل مدیریت کل (OTP ایمیلی - گارد auth:admin)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:admin')->prefix('admin')->group(function () {
    // مدیریت افزونه‌ها
    Route::get('/plugins', [AdminPluginController::class, 'index']);
    Route::post('/plugins', [AdminPluginController::class, 'store']);
    Route::post('/plugins/{key}', [AdminPluginController::class, 'update']);

    // مدیریت تعرفه‌ها و کدهای قالب (Template ID) افزونه پیامک
    Route::get('/sms-settings', [AdminSmsPluginController::class, 'index']);
    Route::post('/sms-settings', [AdminSmsPluginController::class, 'update']);
    Route::get('/sms-plugin/settings', [AdminSmsPluginController::class, 'index']);
    Route::post('/sms-plugin/settings', [AdminSmsPluginController::class, 'update']);

    // تسویه‌حساب هفتگی درگاه ویزوتگ
    Route::get('/vizotag-gateway/settlements', [AdminPluginController::class, 'settlements']);
    Route::post('/vizotag-gateway/settlements/{orderId}/settle', [AdminPluginController::class, 'settle']);
});

/*
|--------------------------------------------------------------------------
| ۵. روت‌های پنل سوپرادمین (گارد auth:sanctum + IsAdminMiddleware)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', IsAdminMiddleware::class, 'throttle:dashboard-api'])->prefix('admin')->group(function () {
    // آمار داشبورد ادمین
    Route::get('/stats', [AdminDashboardController::class, 'stats']);

    // آمار کل اسکن‌های سامانه
    Route::get('/analytics/scans', [ScanAnalyticsController::class, 'getAdminTotalScans']);

    // مدیریت کسب‌وکارها و کاربران
    Route::get('/businesses', [AdminDashboardController::class, 'getBusinesses']);
    Route::get('/users', [AdminDashboardController::class, 'getBusinesses']);
    Route::post('/users', [AdminDashboardController::class, 'createUser']);
    Route::put('/businesses/{id}', [AdminDashboardController::class, 'updateBusiness']);
    Route::delete('/businesses/{id}', [AdminDashboardController::class, 'deleteBusiness']);
    Route::put('/businesses/{id}/plan', [AdminDashboardController::class, 'updatePlan']);
    Route::delete('/businesses/{id}/subscription', [AdminDashboardController::class, 'resetSubscription']);

    // ورود مستقیم ادمین به پنل کاربر (Impersonate)
    Route::post('/impersonate/{business_id}', [AdminDashboardController::class, 'impersonate']);

    // آمار مالی و خریدهای یک مشتری
    Route::get('/customers/{business_id}/analytics', [AdminDashboardController::class, 'customerAnalytics']);

    // مدیریت پلن‌های اشتراک (CRUD پویا)
    Route::prefix('plans')->group(function () {
        Route::get('/', [AdminPlanController::class, 'index']);
        Route::get('/active', [AdminDashboardController::class, 'getActivePlans']);
        Route::post('/', [AdminPlanController::class, 'store']);
        Route::put('/{id}', [AdminPlanController::class, 'update']);
        Route::delete('/{id}', [AdminPlanController::class, 'destroy']);
    });

    // مدیریت تیکت‌های پشتیبانی سامانه
    Route::prefix('tickets')->group(function () {
        Route::get('/', [AdminTicketController::class, 'index']);
        Route::get('/{id}', [AdminTicketController::class, 'show']);
        Route::post('/{id}/reply', [AdminTicketController::class, 'reply']);
        Route::put('/{id}/status', [AdminTicketController::class, 'updateStatus']);
    });

    // تولید انبوه تگ‌های خام و لیست تگ‌ها
    Route::post('/tags/generate-batch', [AdminDashboardController::class, 'generateTagsBatch']);
    Route::get('/tags', [AdminDashboardController::class, 'getPhysicalTags']);

    // مدیریت کدهای تخفیف (Coupons)
    Route::prefix('coupons')->group(function () {
        Route::get('/', [AdminCouponController::class, 'index']);
        Route::post('/', [AdminCouponController::class, 'store']);
        Route::put('/{id}/status', [AdminCouponController::class, 'updateStatus']);
        Route::delete('/{id}', [AdminCouponController::class, 'destroy']);
    });

    // مدیریت نمایندگان فروش (Agents)
    Route::prefix('agents')->group(function () {
        Route::get('/', [AdminAgentController::class, 'index']);
        Route::get('/{id}/sales', [AdminAgentController::class, 'sales']);
        Route::post('/{id}/customers', [AdminAgentController::class, 'storeCustomer']);
        Route::delete('/{agent_id}/customers/{customer_id}', [AdminAgentController::class, 'destroyCustomer']);
        Route::put('/{id}/commission', [AdminAgentController::class, 'updateCommission']);
    });

    // ماژول حسابداری و مدیریت مالی
    Route::prefix('accounting')->group(function () {
        Route::get('/data', [AdminAccountingController::class, 'index']);
        Route::post('/sales', [AdminAccountingController::class, 'storeSale']);
        Route::delete('/sales/{id}', [AdminAccountingController::class, 'destroySale']);
        Route::post('/expenses', [AdminAccountingController::class, 'storeExpense']);
        Route::delete('/expenses/{id}', [AdminAccountingController::class, 'destroyExpense']);
    });

    // تنظیمات تعرفه احراز هویت و کدهای تخفیف KYC
    Route::get('/kyc-settings', [AdminKycSettingsController::class, 'index']);
    Route::post('/kyc-settings/price', [AdminKycSettingsController::class, 'updatePrice']);
    Route::post('/kyc-discounts', [AdminKycSettingsController::class, 'storeDiscount']);
    Route::post('/kyc-discounts/{id}/toggle', [AdminKycSettingsController::class, 'toggleDiscount']);
    Route::delete('/kyc-discounts/{id}', [AdminKycSettingsController::class, 'destroyDiscount']);

    // مدیریت سفارش‌های فروشگاه اصلی ویزوتگ
    Route::prefix('store')->group(function () {
        Route::put('/orders/{order_number}', [AdminStoreOrderController::class, 'update']);
    });

});

//ربات sitemap.xml و سئو کردن
Route::get('/seo/sitemap.xml', [SeoController::class, 'sitemap']);
Route::get('/seo/profile/{slug}', [SeoController::class, 'botProfile']);

