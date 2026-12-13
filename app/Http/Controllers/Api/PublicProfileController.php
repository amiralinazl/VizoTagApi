<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class PublicProfileController extends Controller
{
    public function show($slug): JsonResponse
    {
        $cleanSlug = rawurldecode(trim((string) $slug));

        $business = Business::with(['products', 'services', 'user'])
            ->where('slug', $cleanSlug)
            ->first();

        if (!$business || !$business->is_public || !$business->user || !$business->user->is_verified) {
            return response()->json([
                'success' => false,
                'message' => 'این صفحه هنوز فعال یا تایید هویت نشده است.'
            ], 404);
        }

        // ساخت لینک کامل تصویر روی https://api.vizotag.ir بدون تکرار storage/
        $resolveImageUrl = function (?string $path): ?string {
            $path = trim((string) $path);
            if ($path === '') {
                return null;
            }
            if (Str::startsWith($path, ['http://', 'https://'])) {
                return $path;
            }
            $cleanPath = ltrim($path, '/');
            if (Str::startsWith($cleanPath, 'storage/')) {
                $cleanPath = substr($cleanPath, strlen('storage/'));
            }
            return rtrim(config('app.url', 'https://api.vizotag.ir'), '/') . '/storage/' . ltrim($cleanPath, '/');
        };

        $rawCards = $business->bank_cards;
        if (is_string($rawCards)) {
            $rawCards = json_decode($rawCards, true) ?: [];
        }
        $bankCards = is_array($rawCards) ? collect($rawCards)->map(function ($card) {
            $c = (array) $card;
            return [
                'card_number' => $c['card_number'] ?? '',
                'holder_name' => $c['holder_name'] ?? '',
                'bank_name'   => $c['bank_name'] ?? '',
            ];
        })->values()->all() : [];

        $products = $business->products->map(function ($p) use ($resolveImageUrl) {
            return [
                'id'          => $p->id,
                'name'        => $p->name,
                'title'       => $p->name,
                'category'    => $p->category,
                'description' => $p->description,
                'is_featured' => $p->is_featured,
                'price'       => (int) $p->price,
                'image'       => $resolveImageUrl($p->image),
            ];
        })->values()->all();

        $services = $business->services->map(function ($s) use ($resolveImageUrl) {
            return [
                'id'             => $s->id,
                'name'           => $s->name,
                'description'    => $s->description,
                'price'          => (int) $s->price,
                'duration_value' => $s->duration_value ?? null,
                'duration_unit'  => $s->duration_unit ?? 'minute',
                'image'          => $resolveImageUrl($s->image ?? null),
            ];
        })->values()->all();

        $activePlugins = \App\Models\BusinessPlugin::where('business_id', $business->id)
            ->where('is_purchased', true)
            ->pluck('plugin_key')
            ->values()
            ->all();

        $storeOrderConfig = null;
        if (in_array('store_ordering', $activePlugins, true)) {
            $setting = \App\Models\StoreOrderSetting::where('business_id', $business->id)->first();
            $storeOrderConfig = [
                'enable_card_to_card'    => (bool) ($setting?->enable_card_to_card ?? true),
                'card_instructions'      => $setting?->card_instructions,
                'enable_custom_gateway'  => (bool) ($setting?->enable_custom_gateway ?? false),
                'enable_vizotag_gateway' => (bool) ($setting?->enable_vizotag_gateway ?? false),
            ];
        }

        // استخراج لوگو، عنوان و layout منطبق با مستندات فرانت‌اند
        $logoUrl = $resolveImageUrl($business->logo ?? $business->avatar ?? null);
        $title = trim((string) ($business->headline ?: ($business->display_name ?: 'متخصص و مدیر کسب‌وکار')));
        $layout = trim((string) ($business->layout ?: 'store'));

        $businessData = [
            'id'           => $business->id,
            'name'         => $business->name,
            'slug'         => $business->slug,
            'title'        => $title,
            'display_name' => $business->display_name,
            'headline'     => $business->headline,
            'bio'          => $business->description,
            'description'  => $business->description,
            'layout'       => $layout,
            'avatar'       => $logoUrl,
            'logo'         => $logoUrl,
            'cover'        => $resolveImageUrl($business->cover),

            // لینک کامل مشاهده و دانلود کاتالوگ PDF
            'catalog'      => $resolveImageUrl($business->catalog),

            'theme'        => $business->theme ?? 'blue',

            // اطلاعات تماس و موقعیت مکانی جدید
            'phone'        => $business->phone ?? $business->user->phone,
            'email'        => $business->email ?? ($business->user->email ?? null),
            'address'      => $business->address,
            'latitude'     => $business->latitude !== null ? (string) $business->latitude : null,
            'longitude'    => $business->longitude !== null ? (string) $business->longitude : null,
            'neshan_url'   => $business->neshan_url,
            'balad_url'    => $business->balad_url,

            // شبکه‌های اجتماعی و پیام‌رسان‌ها
            'whatsapp'     => $business->whatsapp,
            'telegram'     => $business->telegram,
            'instagram'    => $business->instagram,
            'linkedin'     => $business->linkedin ?? null,
            'website'      => $business->website,
            'eitaa'        => $business->eitaa,
            'rubika'       => $business->rubika,
            'soroush'      => $business->soroush,

            // کارت‌های بانکی، محصولات و خدمات
            'bank_cards'   => $bankCards,
            'products'     => $products,
            'services'     => $services,

            // در آرایه خروجی business و ریشه data:
            'active_plugins'     => $activePlugins,
            'store_order_config' => $storeOrderConfig,
        ];

        // پشتیبانی همزمان از data.id و data.business.id برای سازگاری کامل با فرانت‌اند
        $responseData = $businessData;
        $responseData['business'] = $businessData;

        return response()->json([
            'success'  => true,
            // قرار دادن مقادیر اصلی در سطح اول JSON هم برای سازگاری با initialTrustedBusinesses
            'name'     => $business->name,
            'title'    => $title,
            'logo'     => $logoUrl,
            'avatar'   => $logoUrl,
            'layout'   => $layout,
            'business' => $businessData,
            'data'     => $responseData,
        ], 200);
    }
}
