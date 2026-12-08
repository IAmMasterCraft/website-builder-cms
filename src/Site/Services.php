<?php
declare(strict_types=1);

namespace Site;

/** E2: the public services list and one page per service. */
final class Services
{
    public static function index(array $p): void
    {
        $categories = service_categories();
        $category = query_param('category');
        if ($category !== '' && !in_array($category, $categories, true)) {
            $category = '';
        }
        business_jsonld_request(true);
        render('site/services_index', [
            'title' => 'Services', 'services' => services_published($category), 'categories' => array_combine($categories, $categories) ?: [],
            'category' => $category, 'canonical' => '/services' . ($category !== '' ? '?category=' . rawurlencode($category) : ''),
        ]);
    }

    public static function show(array $p): void
    {
        $service = q_one("SELECT * FROM services WHERE slug = ? AND status = 'published'", [$p['slug']]);
        if ($service === null) {
            abort(404);
        }
        $title = trim((string) ($service['seo_title'] ?? '')) !== '' ? (string) $service['seo_title'] : (string) $service['name'];
        $desc = trim((string) ($service['seo_description'] ?? '')) !== '' ? (string) $service['seo_description'] : (string) ($service['summary'] ?? '');
        business_jsonld_request(true);
        render('site/service_show', [
            'title' => $title, 'meta_description' => excerpt($desc, 160), 'service' => $service,
            'cover' => media_find($service['cover_media_id'] ? (int) $service['cover_media_id'] : null),
            'team' => leaders_for_service((int) $service['id']), 'canonical' => '/services/' . $service['slug'],
        ]);
    }
}
