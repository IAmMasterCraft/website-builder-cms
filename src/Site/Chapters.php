<?php
declare(strict_types=1);

namespace Site;

/**
 * Addendum G2: the chapters list (/chapters, grouped by country, with search
 * and a country filter) and chapter pages (/chapters/{slug}). The old
 * /branches address redirects here (its #slug anchors still land, because
 * every chapter in the list keeps id="slug").
 */
final class Chapters
{
    public static function legacy(array $p): void
    {
        redirect('/chapters', 301);
    }

    public static function index(array $p): void
    {
        $q = mb_substr(query_param('q'), 0, 100);
        $countries = chapter_countries();
        $country = strtoupper(query_param('country'));
        $country = isset($countries[$country]) ? $country : '';
        $groups = chapters_by_country($q, $country);
        $settings = chapter_settings();
        $counts = [];
        if ($settings['member_count']) {
            foreach ($groups as $g) {
                foreach ($g['rows'] as $c) {
                    $counts[(int) $c['id']] = chapter_member_count(chapter_descendant_ids((int) $c['id'], true));
                }
            }
        }
        $word = chapter_word();
        render('site/chapters_index', [
            'title' => $word, 'word' => $word, 'groups' => $groups, 'countries' => $countries, 'q' => $q, 'country' => $country,
            'counts' => $counts, 'total' => array_sum(array_map(static fn (array $g): int => count($g['rows']), $groups)),
            'filtered' => $q !== '' || $country !== '', 'noindex' => $q !== '' || $country !== '', 'canonical' => '/chapters',
            'meta_description' => 'Find your nearest ' . chapter_word(false, true) . ': where it meets and who to contact.',
        ]);
    }

    public static function show(array $p): void
    {
        $c = chapter_by_slug((string) $p['slug']);
        if ($c === null) {
            abort(404);
        }
        $viewer = current_user();
        $id = (int) $c['id'];
        $ids = chapter_descendant_ids($id, true);
        $settings = chapter_settings();
        $posts = chapter_posts($ids, $viewer, 4, $settings['global_content']);
        $events = chapter_events($ids, $viewer, 4, $settings['global_content']);
        $posts = posts_with_bylines($posts);
        media_preload(array_merge(array_column($posts, 'cover_media_id'), [$c['desk_photo_media_id']]));
        engagement_preload('post', array_map('intval', array_column($posts, 'id')));
        $leaders = chapter_leaders($id);
        media_preload(array_column($leaders, 'photo_media_id'));
        $place = chapter_place($c);
        $join = null;
        if (feature_on('membership')) {
            $join = '/join' . ($place !== null && $place['country_code'] !== null
                ? '?' . http_build_query(array_filter(['country' => $place['country_code'], 'state' => (string) $place['admin1_code']], static fn (string $v): bool => $v !== ''))
                : '');
        }
        // One-time messages of the contact form (as for the Contact section).
        $sent = isset($_SESSION['contact_sent']) && is_int($_SESSION['contact_sent']) && $_SESSION['contact_sent'] > time() - 600;
        $errors = is_array($_SESSION['contact_errors'] ?? null) ? $_SESSION['contact_errors'] : [];
        $old = is_array($_SESSION['contact_old'] ?? null) ? $_SESSION['contact_old'] : [];
        unset($_SESSION['contact_sent'], $_SESSION['contact_errors'], $_SESSION['contact_old']);
        $parent = $c['parent_id'] !== null ? chapter_find((int) $c['parent_id']) : null;
        // H3: acknowledged reports for the chapter's own members, when the owner allows it (never public).
        $memberReports = reports_for_chapter_page($c, $viewer);
        if ($memberReports !== []) {
            response_header('Cache-Control: private, no-store');
        }
        render('site/chapter_show', [
            'member_reports' => $memberReports,
            'title' => $c['name'],
            'meta_description' => excerpt((string) ($c['description'] ?: $c['desk_body'] ?: $c['name'] . ' ' . chapter_place_label($c)), 300),
            'c' => $c,
            'word' => chapter_word(false),
            'plural' => chapter_word(),
            'place' => chapter_place_label($c),
            'parent' => $parent !== null && chapter_is_published($parent) ? $parent : null,
            'coordinator' => chapter_coordinator(chapter_public($c)), 'pub' => chapter_public($c),
            'desk_photo' => media_find($c['desk_photo_media_id'] ? (int) $c['desk_photo_media_id'] : null),
            'leaders' => $leaders,
            'posts' => $posts,
            'events' => $events,
            'children' => chapter_children($id),
            'member_count' => $settings['member_count'] ? chapter_member_count($ids) : null,
            'join_url' => $join,
            'own_posts' => count(array_filter($posts, static fn (array $r): bool => $r['chapter_id'] !== null)),
            'own_events' => count(array_filter($events, static fn (array $r): bool => $r['chapter_id'] !== null)),
            'contact' => ['sent' => $sent, 'errors' => $errors, 'old' => $old],
            'canonical' => chapter_url($c),
        ]);
    }
}
