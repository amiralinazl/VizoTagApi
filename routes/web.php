<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\File;
use Ipe\Sdk\SmsirService;
use App\Models\PhysicalTag;
use Illuminate\Support\Str;


/*
|--------------------------------------------------------------------------
| نمایش فایل‌ها و تصاویر استوریج (مخصوص هاست اشتراکی)
|--------------------------------------------------------------------------
*/

Route::get('/storage/{folder}/{filename}', function ($folder, $filename) {
    $baseStorage = storage_path('app/public');
    $path = realpath($baseStorage . '/' . $folder . '/' . $filename);

    // بررسی وجود فایل و جلوگیری از خروج از مسیر مجاز (ضد Path Traversal)
    if (!$path || !str_starts_with($path, $baseStorage) || !File::exists($path)) {
        abort(404, 'فایل یافت نشد.');
    }

    $type = File::mimeType($path);

    // استفاده از response()->file برای استریم مستقیم بدون اشغال رم
    return response()->file($path, [
        'Content-Type'                => $type,
        'Cache-Control'               => 'public, max-age=86400',
        'Access-Control-Allow-Origin' => '*',
        'Content-Disposition'         => 'inline; filename="' . $filename . '"',
    ]);
})->where(['folder' => '[a-zA-Z0-9_\-]+', 'filename' => '[a-zA-Z0-9_\-\.]+']);



/*
|--------------------------------------------------------------------------
| روت‌های کاربردی و ابزارهای توسعه (Artisan)
|--------------------------------------------------------------------------
*/

// ۱. پاک‌سازی کامل تمام کش‌ها و نمایش خروجی
Route::get('/clear-cache', function () {
    Artisan::call('optimize:clear');
    return '<pre style="background:#111; color:#0f0; padding:20px; font-family:monospace; direction:ltr;">'
        . "=== CACHE CLEARED SUCCESSFULLY ===\n\n"
        . Artisan::output()
        . '</pre>';
});

// ۲. مشاهده جدول تمام روت‌های فعال
Route::get('/list-routes', function () {
    Artisan::call('route:list');
    return '<pre style="background:#111; color:#0f0; padding:20px; font-family:monospace; direction:ltr;">'
        . Artisan::output()
        . '</pre>';
});

// ۳. اجرای مایگریشن‌های جدید بدون پاک شدن اطلاعات قبلی (Safe Migrate)
Route::get('/run-migrate', function () {
    try {
        Artisan::call('migrate', ['--force' => true]);
        return '<pre style="background:#111; color:#0f0; padding:20px; font-family:monospace; direction:ltr;">'
            . "=== MIGRATION COMPLETED ===\n\n"
            . Artisan::output()
            . '</pre>';
    } catch (\Throwable $e) {
        return '<pre style="background:#111; color:#f33; padding:20px; font-family:monospace; direction:ltr;">'
            . "خطا در اجرای مایگریشن:\n"
            . $e->getMessage()
            . '</pre>';
    }
});

// ۴. اجرای سیدر دیتابیس (در صورت نیاز)
Route::get('/run-seed', function () {
    try {
        Artisan::call('db:seed', ['--force' => true]);
        return '<pre style="background:#111; color:#0f0; padding:20px; font-family:monospace; direction:ltr;">'
            . "=== SEEDING COMPLETED ===\n\n"
            . Artisan::output()
            . '</pre>';
    } catch (\Throwable $e) {
        return '<pre style="background:#111; color:#f33; padding:20px; font-family:monospace; direction:ltr;">'
            . "خطا در اجرای سیدر:\n"
            . $e->getMessage()
            . '</pre>';
    }
});

// ۵. ساخت مجدد لینک سیمبلیک استوریج
Route::get('/storage-link', function () {
    Artisan::call('storage:link');
    return '<pre style="background:#111; color:#0f0; padding:20px; font-family:monospace; direction:ltr;">'
        . Artisan::output()
        . '</pre>';
});


Route::get('/fix-plans-id', function () {
    try {
        // ۱. اضافه کردن ستون slug در صورت عدم وجود
        if (!\Illuminate\Support\Facades\Schema::hasColumn('plans', 'slug')) {
            \Illuminate\Support\Facades\DB::statement("ALTER TABLE `plans` ADD `slug` VARCHAR(50) NULL");
        }

        // ۲. کپی کردن نام‌های فعلی (مثل normal) به ستون slug
        \Illuminate\Support\Facades\DB::statement("UPDATE `plans` SET `slug` = `id` WHERE `slug` IS NULL OR `slug` = ''");

        // ۳. حذف ستون new_id در صورت باقی ماندن از تلاش قبلی
        if (\Illuminate\Support\Facades\Schema::hasColumn('plans', 'new_id')) {
            \Illuminate\Support\Facades\DB::statement("ALTER TABLE `plans` DROP COLUMN `new_id`");
        }

        // ۴. حذف کلید اصلی (Primary Key) قدیمی از ستون متنی id
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE `plans` DROP PRIMARY KEY");

        // ۵. ساخت ستون عددی جدید با قابلیت Auto Increment و تعیین آن به عنوان کلید اصلی
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE `plans` ADD `new_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST");

        // ۶. حذف ستون متنی قدیمی id
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE `plans` DROP COLUMN `id`");

        // ۷. تغییر نام ستون جدید به id
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE `plans` CHANGE `new_id` `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT");

        return response()->json([
            'status'  => 'success',
            'message' => 'ستون id با موفقیت به BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY تبدیل شد.'
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

Route::get('/fix-subscriptions-status', function () {
    try {
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE `subscriptions` MODIFY `status` VARCHAR(20) NOT NULL DEFAULT 'active'");
        return response()->json([
            'status'  => 'success',
            'message' => 'نوع ستون status با موفقیت به VARCHAR(20) تغییر یافت و مقدار queued مجاز شد.'
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

Route::get('/deploy', function () {
    try {
        // ۱. اجرای مایگریشن‌های دیتابیس
        Artisan::call('migrate', ['--force' => true]);
        $migrateOutput = trim(Artisan::output());

        // ۲. پاک‌سازی کامل تمام کش‌های قدیمی
        Artisan::call('optimize:clear');
        Artisan::call('cache:clear');

        // ۳. کش کردن مجدد تنظیمات، روت‌ها و ویوها برای افزایش سرعت
        Artisan::call('config:cache');
        Artisan::call('route:cache');
        Artisan::call('view:cache');

        return response()->json([
            'status'         => 'success',
            'message'        => 'مایگریشن‌ها اجرا شدند، کش‌های قدیمی پاک شدند و بهینه‌سازی سرعت با موفقیت انجام شد.',
            'migrate_output' => $migrateOutput ?: 'Nothing to migrate.',
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'status'  => 'error',
            'message' => $e->getMessage(),
        ], 500);
    }
});

Route::get('/run-storage-link', function () {
    Artisan::call('storage:link');
    return 'پوشه استوریج با موفقیت متصل شد!';
});