<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageUploadService
{
    /**
     * تبدیل خودکار تصویر به WebP، کاهش ابعاد اضافی و ذخیره در استوریج
     *
     * @param UploadedFile $file فایل آپلود شده
     * @param string $folder نام پوشه مقصد (مثلاً products, services, logos, covers)
     * @param string $prefix پیشوند نام فایل (مثلاً prod_12)
     * @param int $maxWidth حداکثر عرض مجاز تصویر برای جلوگیری از تصاویر غول‌پیکر
     * @param int $quality کیفیت فشرده‌سازی (بین 1 تا 100 - عدد 80 بهترین تعادل حجم و کیفیت است)
     * @return string مسیر فایل ذخیره شده
     */
    public static function uploadAsWebp(
        UploadedFile $file,
        string $folder,
        string $prefix = 'img',
        int $maxWidth = 1200,
        int $quality = 80
    ): string {
        $fileName = $prefix . '_' . time() . '_' . Str::random(8) . '.webp';
        $relativePath = trim($folder, '/') . '/' . $fileName;
        $fullPath = Storage::disk('public')->path($relativePath);

        // اطمینان از وجود پوشه مقصد
        $directory = dirname($fullPath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        // اگر اکستنشن GD یا تابع imagewebp روی سرور فعال نباشد، به روش عادی ذخیره کن تا سایت خطا ندهد
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromstring')) {
            $ext = $file->extension() ?: 'jpg';
            $fallbackName = $prefix . '_' . time() . '_' . Str::random(8) . '.' . $ext;
            return $file->storeAs($folder, $fallbackName, 'public');
        }

        try {
            $imageContent = file_get_contents($file->getRealPath());
            $srcImage = @imagecreatefromstring($imageContent);

            if (!$srcImage) {
                // در صورت عدم پشتیبانی فرمت خاص، ذخیره مستقیم
                return $file->storeAs($folder, $fileName, 'public');
            }

            $origWidth = imagesx($srcImage);
            $origHeight = imagesy($srcImage);

            // محاسبه ابعاد جدید در صورتی که عرض عکس از حد مجاز بزرگتر باشد
            if ($origWidth > $maxWidth) {
                $ratio = $maxWidth / $origWidth;
                $newWidth = $maxWidth;
                $newHeight = (int) round($origHeight * $ratio);
            } else {
                $newWidth = $origWidth;
                $newHeight = $origHeight;
            }

            $dstImage = imagecreatetruecolor($newWidth, $newHeight);

            // حفظ شفافیت (Transparency) برای فایل‌های PNG و WebP(مثل لوگوهای بدون پس‌زمینه)
            imagealphablending($dstImage, false);
            imagesavealpha($dstImage, true);
            $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
            imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);

            // تغییر سایز با کیفیت بالا
            imagecopyresampled(
                $dstImage, $srcImage,
                0, 0, 0, 0,
                $newWidth, $newHeight,
                $origWidth, $origHeight
            );

            // ذخیره خروجی نهایی با فرمت WebP
            imagewebp($dstImage, $fullPath, $quality);

            // آزادسازی فوری رم سرور (بسیار مهم برای هاست اشتراکی)
            imagedestroy($srcImage);
            imagedestroy($dstImage);

            return $relativePath;
        } catch (\Throwable $e) {
            // در صورت بروز هرگونه خطای پیش‌بینی نشده، ذخیره معمولی انجام شود
            $ext = $file->extension() ?: 'jpg';
            $fallbackName = $prefix . '_' . time() . '_' . Str::random(8) . '.' . $ext;
            return $file->storeAs($folder, $fallbackName, 'public');
        }
    }
}