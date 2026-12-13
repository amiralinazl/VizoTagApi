<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    /**
     * دریافت لیست محصولات به همراه meta
     * GET /api/dashboard/products
     */
    public function index(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار یافت نشد.'
            ], 404);
        }

        // مرتب‌سازی: ابتدا کالای شاخص (is_featured) و سپس جدیدترین محصولات
        $products = $business->products()
            ->orderByDesc('is_featured')
            ->latest()
            ->get();

        $limit = 100;

        return response()->json([
            'success' => true,
            'data'    => ProductResource::collection($products),
            'meta'    => [
                'total'        => $products->count(),
                'limit'        => $limit,
                'is_unlimited' => false,
            ]
        ], 200);
    }

    /**
     * ایجاد محصول جدید با بررسی سقف ۱۰۰ عدد و مدیریت کالای شاخص
     * POST /api/dashboard/products
     */
    public function store(StoreProductRequest $request): JsonResponse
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
                    'message' => 'برای ثبت محصول ابتدا باید مراحل احراز هویت و فعال‌سازی حساب خود را تکمیل کنید.',
                ], 403);
            }

            $limit = 100;
            $currentCount = $business->products()->count();

            // بررسی اولیه سقف ثابت ۱۰۰ محصول
            if ($currentCount >= $limit) {
                return response()->json([
                    'success'       => false,
                    'message'       => 'حداکثر ظرفیت مجاز ثبت محصول (۱۰۰ عدد) تکمیل شده است.',
                    'limit_reached' => true,
                    'limit'         => $limit,
                    'current_count' => $currentCount,
                ], 422);
            }

            $validated = $request->validated();

            $productName = $validated['name']
                ?? $request->input('title')
                ?? $request->input('product_name')
                ?? 'محصول جدید';

            $isFeatured = filter_var($request->input('is_featured', false), FILTER_VALIDATE_BOOLEAN);

            $data = [
                'name'        => trim($productName),
                'category'    => $validated['category'] ?? $request->input('category'),
                'description' => $validated['description'] ?? $request->input('description') ?? '',
                'price'       => max(0, (int) ($validated['price'] ?? $request->input('price', 0))),
                'is_featured' => $isFeatured,
            ];

            if ($request->hasFile('image')) {
                $data['image'] = $this->storeProductImageAsWebp($request->file('image'), $business->id);
            }

            // اجرای اتمیک داخل تراکنش برای جلوگیری از ثبت هم‌زمان بیش از سقف و حفظ تک‌محصول شاخص
            $product = DB::transaction(function () use ($business, $data, $isFeatured, $limit) {
                $lockedCount = $business->products()->lockForUpdate()->count();
                if ($lockedCount >= $limit) {
                    throw new \RuntimeException('LIMIT_EXCEEDED');
                }

                if ($isFeatured) {
                    $business->products()->update(['is_featured' => false]);
                }

                return $business->products()->create($data);
            });

            return response()->json([
                'success' => true,
                'message' => 'محصول با موفقیت اضافه شد.',
                'data'    => new ProductResource($product),
            ], 201);

        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'LIMIT_EXCEEDED') {
                return response()->json([
                    'success'       => false,
                    'message'       => 'حداکثر ظرفیت مجاز ثبت محصول (۱۰۰ عدد) تکمیل شده است.',
                    'limit_reached' => true,
                    'limit'         => 100,
                    'current_count' => 100,
                ], 422);
            }

            Log::error('Product Store Runtime Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت محصول. لطفاً مجدداً تلاش کنید.',
            ], 500);

        } catch (\Throwable $e) {
            // پاک‌سازی فایل آپلودشده در صورت شکست تراکنش دیتابیس
            if (!empty($data['image']) && Storage::disk('public')->exists($data['image'])) {
                Storage::disk('public')->delete($data['image']);
            }

            Log::error('Product Store Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت محصول. لطفاً اطلاعات ورودی را بررسی کنید.',
            ], 500);
        }
    }

    /**
     * ویرایش محصول و وضعیت کالای شاخص
     * POST / PUT /api/dashboard/products/{id}
     */
    public function update(UpdateProductRequest $request, $id): JsonResponse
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

            if (!$user->is_verified) {
                return response()->json([
                    'success' => false,
                    'message' => 'برای ویرایش محصول ابتدا باید حساب خود را فعال‌سازی کنید.',
                ], 403);
            }

            $product = $business->products()->find($id);

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'محصول مورد نظر یافت نشد یا دسترسی به آن مجاز نیست.'
                ], 404);
            }

            $validated = $request->validated();
            $data = [];

            if (array_key_exists('description', $validated)) {
                $data['description'] = $validated['description'] ?? '';
            }
            if (array_key_exists('price', $validated)) {
                $data['price'] = max(0, (int) $validated['price']);
            }
            if (array_key_exists('category', $validated)) {
                $data['category'] = $validated['category'];
            }

            if ($request->filled('name') || $request->filled('title')) {
                $data['name'] = trim($request->input('name') ?: $request->input('title'));
            }

            $hasFeaturedInput = $request->has('is_featured');
            $isFeatured = $hasFeaturedInput
                ? filter_var($request->input('is_featured'), FILTER_VALIDATE_BOOLEAN)
                : (bool) $product->is_featured;

            if ($hasFeaturedInput) {
                $data['is_featured'] = $isFeatured;
            }

            $oldImage = $product->image;

            if ($request->hasFile('image')) {
                $data['image'] = $this->storeProductImageAsWebp($request->file('image'), $business->id);
            }

            DB::transaction(function () use ($business, $product, $data, $hasFeaturedInput, $isFeatured) {
                if ($hasFeaturedInput && $isFeatured) {
                    $business->products()
                        ->where('id', '!=', $product->id)
                        ->update(['is_featured' => false]);
                }

                $product->update($data);
            });

            // حذف تصویر قبلی تنها پس از موفقیت قطعی آپدیت
            if ($request->hasFile('image') && $oldImage && Storage::disk('public')->exists($oldImage)) {
                Storage::disk('public')->delete($oldImage);
            }

            return response()->json([
                'success' => true,
                'message' => 'محصول با موفقیت ویرایش شد.',
                'data'    => new ProductResource($product->fresh()),
            ], 200);

        } catch (\Throwable $e) {
            if (!empty($data['image']) && Storage::disk('public')->exists($data['image'])) {
                Storage::disk('public')->delete($data['image']);
            }

            Log::error('Product Update Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در ویرایش محصول. لطفاً مجدداً تلاش کنید.',
            ], 500);
        }
    }

    /**
     * حذف محصول
     * DELETE /api/dashboard/products/{id}
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار یافت نشد.'
            ], 404);
        }

        $product = $business->products()->find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'محصول مورد نظر یافت نشد یا دسترسی غیرمجاز است.'
            ], 404);
        }

        if ($product->image && Storage::disk('public')->exists($product->image)) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'محصول با موفقیت حذف شد.',
        ], 200);
    }

    /**
     * تبدیل خودکار عکس به WebP با حفظ دقیق الگوی نام‌گذاری:
     * products/prod_{business_id}_{time}_{random8}.webp
     */
    protected function storeProductImageAsWebp(UploadedFile $file, int $businessId): string
    {
        $baseName = 'prod_' . $businessId . '_' . time() . '_' . Str::random(8);

        if (function_exists('imagewebp') && function_exists('imagecreatefromstring')) {
            try {
                $realPath = $file->getRealPath();
                $imageInfo = @getimagesize($realPath);

                // بررسی ابعاد تصویر برای جلوگیری از پر شدن RAM هاست (حداکثر 5000x5000 پیکسل)
                if ($imageInfo !== false && $imageInfo[0] <= 5000 && $imageInfo[1] <= 5000) {
                    $srcImage = @imagecreatefromstring(file_get_contents($realPath));

                    if ($srcImage !== false) {
                        $origWidth = imagesx($srcImage);
                        $origHeight = imagesy($srcImage);
                        $maxWidth = 900;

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

                        $relativePath = 'products/' . $baseName . '.webp';
                        $fullPath = Storage::disk('public')->path($relativePath);

                        if (!is_dir(dirname($fullPath))) {
                            mkdir(dirname($fullPath), 0755, true);
                        }

                        imagewebp($dstImage, $fullPath, 80);

                        imagedestroy($srcImage);
                        imagedestroy($dstImage);

                        return $relativePath;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('WebP conversion fallback triggered: ' . $e->getMessage());
            }
        }

        // حالت پشتیبان (Fallback)
        $extension = $file->extension() ?: 'jpg';
        $fileName = $baseName . '.' . $extension;

        return $file->storeAs('products', $fileName, 'public');
    }
}