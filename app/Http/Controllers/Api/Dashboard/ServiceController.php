<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServiceRequest;
use App\Http\Requests\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ServiceController extends Controller
{
    // لیست خدمات
    public function index(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار یافت نشد.'
            ], 404);
        }

        $services = $business->services()->latest()->get();
        $limit = (int) $business->getServiceLimit();

        return response()->json([
            'success' => true,
            'data'    => ServiceResource::collection($services),
            'meta'    => [
                'total'        => $services->count(),
                'limit'        => $limit,
                'is_unlimited' => ($limit <= 0),
            ]
        ], 200);
    }

    /**
     * ثبت خدمت جدید با بررسی سقف پلن فعال
     * POST /api/dashboard/services
     */
    public function store(StoreServiceRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $business = $user->business;

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکار یافت نشد.'
                ], 404);
            }

            // بررسی تایید هویت و فعال‌سازی دائمی حساب
            if (!$user->is_verified) {
                return response()->json([
                    'success' => false,
                    'message' => 'برای ثبت خدمت ابتدا باید مراحل احراز هویت و فعال‌سازی حساب خود را تکمیل کنید.',
                ], 403);
            }

            $limit = 100;
            $currentCount = $business->services()->count();

            // بررسی سقف ثابت ۱۰۰ خدمت
            if ($currentCount >= $limit) {
                return response()->json([
                    'success'       => false,
                    'message'       => 'حداکثر ظرفیت مجاز ثبت خدمت (۱۰۰ عدد) تکمیل شده است.',
                    'limit_reached' => true,
                    'limit'         => $limit,
                    'current_count' => $currentCount,
                ], 422);
            }

            $validated = $request->validated();

            $data = [
                'name'           => $validated['name'] ?? $request->input('title'),
                'description'    => $validated['description'] ?? null,
                'price'          => $validated['price'] ?? 0,
                'duration_value' => $validated['durationValue'] ?? $request->input('duration_value'),
                'duration_unit'  => $validated['durationUnit'] ?? $request->input('duration_unit', 'minute'),
            ];

            if ($request->hasFile('image')) {
                $data['image'] = $this->storeServiceImageAsWebp($request->file('image'), $business->id);
            }

            $service = $business->services()->create($data);

            return response()->json([
                'success' => true,
                'message' => 'خدمت با موفقیت ایجاد شد.',
                'data'    => new ServiceResource($service),
            ], 201);

        } catch (\Throwable $e) {
            Log::error('Service Store Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت خدمت: ' . $e->getMessage(),
            ], 500);
        }
    }
    
    // ویرایش خدمت (کاملاً امن در برابر IDOR و آپلود فایل)
    public function update(UpdateServiceRequest $request, $id): JsonResponse
    {
        try {
            $business = $request->user()->business;

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکار یافت نشد.'
                ], 404);
            }

            $service = $business->services()->find($id);

            if (!$service) {
                return response()->json([
                    'success' => false,
                    'message' => 'خدمت مورد نظر یافت نشد یا دسترسی مجاز نیست.'
                ], 404);
            }

            $validated = $request->validated();

            $data = [];
            if (array_key_exists('name', $validated)) {
                $data['name'] = $validated['name'];
            } elseif ($request->filled('title')) {
                $data['name'] = $request->input('title');
            }

            if (array_key_exists('description', $validated)) {
                $data['description'] = $validated['description'];
            }
            if (array_key_exists('price', $validated)) {
                $data['price'] = $validated['price'];
            }
            if (array_key_exists('durationValue', $validated)) {
                $data['duration_value'] = $validated['durationValue'];
            } elseif ($request->has('duration_value')) {
                $data['duration_value'] = $request->input('duration_value');
            }
            if (array_key_exists('durationUnit', $validated)) {
                $data['duration_unit'] = $validated['durationUnit'];
            } elseif ($request->has('duration_unit')) {
                $data['duration_unit'] = $request->input('duration_unit');
            }

            if ($request->hasFile('image')) {
                // حذف عکس قبلی در صورت وجود
                if ($service->image && Storage::disk('public')->exists($service->image)) {
                    Storage::disk('public')->delete($service->image);
                }

                $data['image'] = $this->storeServiceImageAsWebp($request->file('image'), $business->id);
            }

            $service->update($data);

            return response()->json([
                'success' => true,
                'message' => 'خدمت با موفقیت ویرایش شد.',
                'data'    => new ServiceResource($service),
            ], 200);

        } catch (\Throwable $e) {
            Log::error('Service Update Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در ویرایش خدمت: ' . $e->getMessage(),
            ], 500);
        }
    }

    // حذف خدمت
    public function destroy(Request $request, $id): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار یافت نشد.'
            ], 404);
        }

        $service = $business->services()->find($id);

        if (!$service) {
            return response()->json([
                'success' => false,
                'message' => 'خدمت مورد نظر یافت نشد یا دسترسی غیرمجاز است.'
            ], 404);
        }

        if ($service->image && Storage::disk('public')->exists($service->image)) {
            Storage::disk('public')->delete($service->image);
        }

        $service->delete();

        return response()->json([
            'success' => true,
            'message' => 'خدمت با موفقیت حذف شد.',
        ], 200);
    }

    /**
     * تبدیل خودکار عکس به WebP با حفظ دقیق الگوی نام‌گذاری:
     * services/srv_{business_id}_{time}_{random8}.webp
     */
    protected function storeServiceImageAsWebp(UploadedFile $file, int $businessId): string
    {
        $baseName = 'srv_' . $businessId . '_' . time() . '_' . Str::random(8);

        if (function_exists('imagewebp') && function_exists('imagecreatefromstring')) {
            try {
                $srcImage = @imagecreatefromstring(file_get_contents($file->getRealPath()));

                if ($srcImage !== false) {
                    $origWidth = imagesx($srcImage);
                    $origHeight = imagesy($srcImage);
                    $maxWidth = 900; // حداکثر عرض استاندارد برای خدمت جهت کاهش حجم

                    if ($origWidth > $maxWidth) {
                        $newWidth = $maxWidth;
                        $newHeight = (int) round($origHeight * ($maxWidth / $origWidth));
                    } else {
                        $newWidth = $origWidth;
                        $newHeight = $origHeight;
                    }

                    $dstImage = imagecreatetruecolor($newWidth, $newHeight);

                    // حفظ شفافیت برای تصاویر PNG
                    imagealphablending($dstImage, false);
                    imagesavealpha($dstImage, true);
                    $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
                    imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);

                    imagecopyresampled($dstImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

                    $relativePath = 'services/' . $baseName . '.webp';
                    $fullPath = Storage::disk('public')->path($relativePath);

                    if (!is_dir(dirname($fullPath))) {
                        mkdir(dirname($fullPath), 0755, true);
                    }

                    // ذخیره با کیفیت ۸۰٪ در فرمت WebP
                    imagewebp($dstImage, $fullPath, 80);

                    // آزادسازی فوری رم سرور
                    imagedestroy($srcImage);
                    imagedestroy($dstImage);

                    return $relativePath;
                }
            } catch (\Throwable $e) {
                Log::warning('Service WebP conversion fallback triggered: ' . $e->getMessage());
            }
        }

        // حالت پشتیبان (Fallback): در صورت عدم پشتیبانی سرور از WebP، ذخیره با پسوند اصلی
        $extension = $file->extension() ?: 'jpg';
        $fileName = $baseName . '.' . $extension;

        return $file->storeAs('services', $fileName, 'public');
    }
}