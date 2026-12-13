<?php

namespace App\Http\Controllers;

use App\Models\Business;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SeoController extends Controller
{
    public function sitemap()
    {
        $xml = Cache::remember('vizotag_sitemap_xml', now()->addMinutes(30), function () {
            $baseUrl = 'https://vizotag.ir';

            $businesses = Business::query()
                ->select(['slug', 'updated_at'])
                ->where('is_public', true)
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderByDesc('updated_at')
                ->limit(5000)
                ->get();

            $urls = [
                [
                    'loc'        => $baseUrl . '/',
                    'lastmod'    => now()->toAtomString(),
                    'changefreq' => 'daily',
                    'priority'   => '1.0',
                ],
                [
                    'loc'        => $baseUrl . '/plans',
                    'lastmod'    => now()->toAtomString(),
                    'changefreq' => 'weekly',
                    'priority'   => '0.8',
                ],
            ];

            foreach ($businesses as $biz) {
                $cleanSlug = rawurlencode(trim((string) $biz->slug));
                if ($cleanSlug === '') {
                    continue;
                }

                $lastmod = $biz->updated_at
                    ? Carbon::parse($biz->updated_at)->toAtomString()
                    : now()->toAtomString();

                $urls[] = [
                    'loc'        => $baseUrl . '/profile/' . $cleanSlug,
                    'lastmod'    => $lastmod,
                    'changefreq' => 'weekly',
                    'priority'   => '0.9',
                ];
            }

            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            foreach ($urls as $u) {
                $out .= "  <url>\n";
                $out .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8') . "</loc>\n";
                $out .= '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
                $out .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
                $out .= '    <priority>' . $u['priority'] . "</priority>\n";
                $out .= "  </url>\n";
            }

            $out .= '</urlset>';

            return $out;
        });

        return response($xml, 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function botProfile(Request $request, string $slug)
    {
        $cleanSlug = rawurldecode(trim($slug));

        $business = Cache::remember("seo_business_{$cleanSlug}", now()->addMinutes(15), function () use ($cleanSlug) {
            return Business::where('slug', $cleanSlug)->where('is_public', true)->first();
        });

        if (!$business) {
            return response('<!doctype html><html lang="fa"><head><meta charset="UTF-8"><title>صفحه یافت نشد - ویزوتگ</title><meta name="robots" content="noindex, nofollow"></head><body><h1>404 - کسب‌وکار یافت نشد</h1></body></html>', 404)
                ->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $name = trim((string) ($business->name ?? 'کارت ویزیت هوشمند'));
        $subtitle = trim((string) ($business->headline ?: ($business->display_name ?: '')));
        $bio = trim((string) ($business->description ?? ''));
        $layout = trim((string) ($business->layout ?? 'store'));

        $layoutLabel = match ($layout) {
            'menu'  => 'منوی دیجیتال',
            'store' => 'فروشگاه آنلاین',
            default => 'کارت ویزیت هوشمند',
        };

        $title = $subtitle !== ''
            ? "{$name} | {$subtitle} - ویزوتگ"
            : "{$name} | {$layoutLabel} - ویزوتگ";

        $descriptionText = $bio !== ''
            ? $bio
            : ($subtitle !== '' ? "{$name} ({$subtitle})؛ مشاهده {$layoutLabel}، راه‌های ارتباطی و خدمات در ویزوتگ." : "صفحه رسمی و {$layoutLabel} {$name} در ویزوتگ.");

        $description = mb_substr(preg_replace('/\s+/u', ' ', strip_tags($descriptionText)), 0, 160);
        $canonical = 'https://vizotag.ir/profile/' . rawurlencode($cleanSlug);

        // ساخت لینک کامل لوگو دقیقاً مشابه PublicProfileController
        $rawLogo = trim((string) ($business->logo ?? ''));
        if ($rawLogo !== '') {
            if (Str::startsWith($rawLogo, ['http://', 'https://'])) {
                $image = $rawLogo;
            } else {
                $cleanPath = ltrim($rawLogo, '/');
                if (Str::startsWith($cleanPath, 'storage/')) {
                    $cleanPath = substr($cleanPath, strlen('storage/'));
                }
                $image = 'https://api.vizotag.ir/storage/' . ltrim($cleanPath, '/');
            }
        } else {
            $image = 'https://vizotag.ir/favicon.ico';
        }

        $schemaType = match ($layout) {
            'menu'  => 'FoodEstablishment',
            'store' => 'Store',
            default => 'LocalBusiness',
        };

        $schema = [
            '@context'    => 'https://schema.org',
            '@type'       => $schemaType,
            'name'        => $name,
            'description' => $description,
            'url'         => $canonical,
            'image'       => $image,
            'logo'        => $image,
        ];

        $eTitle = e($title);
        $eDesc  = e($description);
        $eCanon = e($canonical);
        $eImage = e($image);
        $eName  = e($name);
        $jsonLd = json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $html = <<<HTML
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{$eTitle}</title>
  <meta name="description" content="{$eDesc}" />
  <link rel="canonical" href="{$eCanon}" />
  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="ویزوتگ" />
  <meta property="og:title" content="{$eTitle}" />
  <meta property="og:description" content="{$eDesc}" />
  <meta property="og:url" content="{$eCanon}" />
  <meta property="og:image" content="{$eImage}" />
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="{$eTitle}" />
  <meta name="twitter:description" content="{$eDesc}" />
  <meta name="twitter:image" content="{$eImage}" />
  <script type="application/ld+json">{$jsonLd}</script>
</head>
<body>
  <main>
    <h1>{$eName}</h1>
    <p>{$eDesc}</p>
    <p><a href="{$eCanon}">مشاهده صفحه کامل در ویزوتگ</a></p>
  </main>
</body>
</html>
HTML;

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
