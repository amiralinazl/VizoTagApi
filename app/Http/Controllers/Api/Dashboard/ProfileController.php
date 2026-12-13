<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateBusinessProfileRequest;
use App\Http\Resources\BusinessProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    /**
     * دریافت مشخصات پروفایل کسب‌وکار
     * GET /api/dashboard/profile
     */
    public function show(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'کاربر احراز هویت نشده است.',
                ], 401);
            }

            $business = $user->business;

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکاری برای این کاربر یافت نشد.',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data'    => new BusinessProfileResource($business),
            ], 200);

        } catch (\Throwable $e) {
            Log::error('Profile Show Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در واکشی مشخصات پروفایل: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * به‌روزرسانی مشخصات و فایل‌های پروفایل
     * POST /api/dashboard/profile
     */
    public function update(UpdateBusinessProfileRequest $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'کاربر احراز هویت نشده است.',
                ], 401);
            }

            $business = $user->business;

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکاری برای این کاربر یافت نشد.',
                ], 404);
            }

            $validated = $request->validated();
            $data = [];

            // ۱. نگاشت فیلدهای کارت بانکی (پشتیبانی از آرایه و رشته JSON در multipart/form-data)
            if (array_key_exists('bank_cards', $validated)) {
                $cards = $validated['bank_cards'];
                if (is_string($cards)) {
                    $decoded = json_decode($cards, true);
                    $cards = json_last_error() === JSON_ERROR_NONE ? $decoded : [];
                }
                $data['bank_cards'] = is_array($cards) ? $cards : [];
            }

            // ۲. نگاشت تم و وضعیت انتشار
            if (array_key_exists('theme', $validated))     $data['theme'] = $validated['theme'];
            if (array_key_exists('is_public', $validated)) $data['is_public'] = (bool) $validated['is_public'];

            // ۳. نگاشت مشخصات هویتی و عمومی (پشتیبانی همزمان از title و headline)
            if (array_key_exists('businessName', $validated)) $data['name'] = $validated['businessName'];
            if (array_key_exists('name', $validated))         $data['name'] = $validated['name'];
            if (array_key_exists('displayName', $validated))  $data['display_name'] = $validated['displayName'];
            if (array_key_exists('display_name', $validated)) $data['display_name'] = $validated['display_name'];
            if (array_key_exists('title', $validated))        $data['headline'] = $validated['title'];
            if (array_key_exists('headline', $validated))     $data['headline'] = $validated['headline'];
            if (array_key_exists('description', $validated))  $data['description'] = $validated['description'];
            if (array_key_exists('bio', $validated))          $data['description'] = $validated['bio'];
            if (array_key_exists('phone', $validated))        $data['phone'] = $validated['phone'];
            if (array_key_exists('email', $validated))        $data['email'] = $validated['email'];
            if (array_key_exists('address', $validated))      $data['address'] = $validated['address'];

            // ۴. نگاشت موقعیت مکانی و لینک‌های مسیریابی (نشان و بلد)
            if (array_key_exists('latitude', $validated))   $data['latitude'] = $validated['latitude'];
            if (array_key_exists('longitude', $validated))  $data['longitude'] = $validated['longitude'];
            if (array_key_exists('neshan_url', $validated)) $data['neshan_url'] = $validated['neshan_url'];
            if (array_key_exists('balad_url', $validated))  $data['balad_url'] = $validated['balad_url'];

            // ۵. شبکه‌های اجتماعی و پیام‌رسان‌ها
            if (array_key_exists('whatsapp', $validated))  $data['whatsapp'] = $validated['whatsapp'];
            if (array_key_exists('telegram', $validated))  $data['telegram'] = $validated['telegram'];
            if (array_key_exists('instagram', $validated)) $data['instagram'] = $validated['instagram'];
            if (array_key_exists('linkedin', $validated))  $data['linkedin'] = $validated['linkedin'];
            if (array_key_exists('website', $validated))   $data['website'] = $validated['website'];
            if (array_key_exists('eitaa', $validated))     $data['eitaa'] = $validated['eitaa'];
            if (array_key_exists('rubika', $validated))    $data['rubika'] = $validated['rubika'];
            if (array_key_exists('soroush', $validated))   $data['soroush'] = $validated['soroush'];

            // ۶. مدیریت آپلود یا حذف لوگو (تبدیل به WebP)
            if ($request->hasFile('logo')) {
                if ($business->logo && Storage::disk('public')->exists($business->logo)) {
                    Storage::disk('public')->delete($business->logo);
                }

                $data['logo'] = $this->storeProfileImageAsWebp(
                    $request->file('logo'),
                    'logos',
                    'logo_' . $business->id,
                    600,
                    85
                );
            } elseif ($request->boolean('remove_logo')) {
                if ($business->logo && Storage::disk('public')->exists($business->logo)) {
                    Storage::disk('public')->delete($business->logo);
                }
                $data['logo'] = null;
            }

            // ۷. مدیریت آپلود یا حذف کاور (تبدیل به WebP)
            if ($request->hasFile('cover')) {
                if ($business->cover && Storage::disk('public')->exists($business->cover)) {
                    Storage::disk('public')->delete($business->cover);
                }

                $data['cover'] = $this->storeProfileImageAsWebp(
                    $request->file('cover'),
                    'covers',
                    'cover_' . $business->id,
                    1400,
                    80
                );
            } elseif ($request->boolean('remove_cover')) {
                if ($business->cover && Storage::disk('public')->exists($business->cover)) {
                    Storage::disk('public')->delete($business->cover);
                }
                $data['cover'] = null;
            }

            // ۸. مدیریت آپلود یا حذف فایل کاتالوگ دیجیتال (PDF)
            $rawCatalog = $business->getRawOriginal('catalog');

            if ($request->hasFile('catalog')) {
                // حذف فایل قبلی کاتالوگ در صورت وجود
                if ($rawCatalog && Storage::disk('public')->exists($rawCatalog)) {
                    Storage::disk('public')->delete($rawCatalog);
                }

                // ذخیره با نام یونیک و ایمن
                $catalogFile = $request->file('catalog');
                $catalogExt = $catalogFile->getClientOriginalExtension() ?: 'pdf';
                $catalogName = 'catalog_' . $business->id . '_' . time() . '_' . Str::random(6) . '.' . $catalogExt;

                $data['catalog'] = $catalogFile->storeAs('catalogs', $catalogName, 'public');
            } elseif ($request->boolean('remove_catalog') || ($request->exists('catalog') && empty($request->input('catalog')))) {
                // حذف کاتالوگ با کلیک روی سطل زباله
                if ($rawCatalog && Storage::disk('public')->exists($rawCatalog)) {
                    Storage::disk('public')->delete($rawCatalog);
                }
                $data['catalog'] = null;
            }

            $business->update($data);

            return response()->json([
                'success' => true,
                'message' => 'اطلاعات کسب‌وکار با موفقیت ذخیره شد.',
                'data'    => new BusinessProfileResource($business->fresh()),
            ], 200);

        } catch (\Throwable $e) {
            Log::error('Profile Update Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت اطلاعات پروفایل: ' . $e->getMessage(),
            ], 500);
        }
    }

    protected function storeProfileImageAsWebp(
        UploadedFile $file,
        string $folder,
        string $prefix,
        int $maxWidth = 1000,
        int $quality = 80
    ): string {
        $baseName = $prefix . '_' . time() . '_' . Str::random(6);

        if (function_exists('imagewebp') && function_exists('imagecreatefromstring')) {
            try {
                $srcImage = @imagecreatefromstring(file_get_contents($file->getRealPath()));

                if ($srcImage !== false) {
                    $origWidth = imagesx($srcImage);
                    $origHeight = imagesy($srcImage);

                    if ($origWidth > $maxWidth) {
                        $newWidth = $maxWidth;
                        $newHeight = (int) round($origHeight * ($maxWidth / $origWidth));
                    } else {
                        $newWidth = $origWidth;
                        $newHeight = $origHeight;
                    }

                    $dstImage = imagecreatetruecolor($newWidth, $newHeight);

                    imagealphablending($dstImage, false);
                    imagesavealpha($dstImage, true);
                    $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
                    imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);

                    imagecopyresampled($dstImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

                    $relativePath = trim($folder, '/') . '/' . $baseName . '.webp';
                    $fullPath = Storage::disk('public')->path($relativePath);

                    if (!is_dir(dirname($fullPath))) {
                        mkdir(dirname($fullPath), 0755, true);
                    }

                    imagewebp($dstImage, $fullPath, $quality);

                    imagedestroy($srcImage);
                    imagedestroy($dstImage);

                    return $relativePath;
                }
            } catch (\Throwable $e) {
                Log::warning('Profile WebP conversion fallback triggered: ' . $e->getMessage());
            }
        }

        $extension = $file->extension() ?: 'jpg';
        $fileName = $baseName . '.' . $extension;

        return $file->storeAs($folder, $fileName, 'public');
    }
}