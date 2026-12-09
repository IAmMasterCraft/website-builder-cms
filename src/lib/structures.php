<?php
declare(strict_types=1);

/*
 * Addendum F3: page structures. Ten whole-page shapes (after Hallmark's
 * macrostructures, rebuilt for Gather) that create a new DRAFT page from the
 * site's own content: 6 to 9 sections, each with an explicit composition so
 * neighbours never repeat. A structure is offered only when the site has the
 * content it needs; it never touches an existing page.
 */

/** What the site has to build pages from (counts of published content). */
function structure_content(): array
{
    $c = static fn (string $sql): int => (int) q_val($sql);
    $pub = published_sql();
    $has = [
        'posts' => section_available('latest_posts') ? $c("SELECT COUNT(*) FROM posts WHERE $pub") : 0,
        'events' => section_available('upcoming_events') ? $c("SELECT COUNT(*) FROM events WHERE $pub AND start_at >= UTC_TIMESTAMP()") : 0,
        'photos' => section_available('gallery') ? $c('SELECT COUNT(*) FROM album_photos') : 0,
        'services' => section_available('services') ? count(services_published()) : 0,
        'projects' => section_available('portfolio') ? count(portfolio_published()) : 0,
        'testimonials' => section_available('testimonials') ? count(testimonials_for_section(6)) : 0,
        'faqs' => section_available('faq') ? $c("SELECT COUNT(*) FROM faqs WHERE $pub") : 0,
        'downloads' => section_available('downloads') ? $c("SELECT COUNT(*) FROM downloads WHERE $pub") : 0,
        'leaders' => section_available('leaders') ? $c("SELECT COUNT(*) FROM leaders WHERE $pub") : 0,
        'issues' => section_available('latest_issue') ? $c("SELECT COUNT(*) FROM issues WHERE status = 'published'") : 0,
        'episodes' => section_available('latest_episodes') ? $c("SELECT COUNT(*) FROM podcast_episodes WHERE $pub") : 0,
        'hours' => section_available('hours') ? $c('SELECT COUNT(*) FROM opening_hours') : 0,
        'about' => trim((string) setting('site.footer_about', '')) !== '' ? 1 : 0,
        'tagline' => trim((string) setting('site.tagline', '')) !== '' ? 1 : 0,
        'newsletter' => newsletter_on() ? 1 : 0,
        'membership' => feature_on('membership') ? 1 : 0,
        // A real photograph for heroes that need one: the first photo of a published, public album.
        'hero_media' => (int) q_val("SELECT p.media_id FROM album_photos p JOIN albums a ON a.id = p.album_id WHERE " . published_sql('a') . " AND a.visibility = 'public' ORDER BY a.id, p.sort, p.id LIMIT 1"),
    ];
    // Stat-Led only with real figures: the counted numbers that are above zero.
    $figures = [];
    foreach (['members' => "SELECT COUNT(*) FROM members m JOIN users u ON u.id = m.user_id WHERE u.status = 'active'", 'events' => "SELECT COUNT(*) FROM events WHERE $pub",
        'posts' => "SELECT COUNT(*) FROM posts WHERE $pub", 'photos' => 'SELECT COUNT(*) FROM album_photos', 'groups' => "SELECT COUNT(*) FROM groups_orgs WHERE status = 'active'"] as $k => $sql) {
        if ($c($sql) > 0) {
            $figures[] = $k;
        }
    }
    $has['figures'] = $figures;
    return $has;
}

/** A section with an explicit composition (and the classic settings it stands for). */
function structure_section(string $type, string $variant, array $settings = [], array $style = []): array
{
    $set = layout_section_variants($type)[$variant]['set'] ?? [];
    return builder_make($type, array_merge($settings, $set, ['variant' => $variant]), $style);
}

/** The site's own words for text sections (never placeholder copy). */
function structure_words(): array
{
    return [
        'name' => (string) setting('site.name', 'Gather'),
        'tagline' => trim((string) setting('site.tagline', '')),
        'about' => trim((string) setting('site.footer_about', '')),
    ];
}

/**
 * The structures: key => name, description, the content it needs (all of
 * them, or one of each "any" group) and its sections.
 * @return array<string, array{name:string, description:string, needs:list<string>, any:list<string>, build:callable}>
 */
function page_structures(): array
{
    $w = structure_words();
    $about = static fn (string $variant, array $style = []): array => structure_section('rich_text', $variant, ['heading' => 'About ' . $w['name'], 'body' => '<p>' . e($w['about']) . '</p>'], $style);
    $hero = static function (string $posture, array $s = []) use ($w): array {
        $photo = (int) structure_content()['hero_media'];
        // Postures built on a photograph fall back to the text-led corridor when the site has none.
        if ($photo === 0 && in_array($posture, ['settled', 'stage', 'banner', 'ledge', 'poster'], true)) {
            $posture = 'corridor';
        }
        return structure_section('hero', $posture, array_merge(['heading' => $w['name'], 'text' => $w['tagline'] !== '' ? $w['tagline'] : $w['about'], 'eyebrow' => '', 'media_id' => $photo ?: null, 'slides' => []], $s));
    };
    $soft = ['background' => 'soft'];
    $contactBand = static fn (): array => structure_section('contact', 'form', [], ['background' => 'soft']);
    return [
        'photographic' => ['name' => 'Photographic', 'description' => 'Pictures lead: a full-bleed opening photo, one wide picture and a mosaic, with short text and lists between them.',
            'needs' => ['photos'], 'any' => [], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('poster'),
                $h['about'] ? $about('statement') : null,
                structure_section('gallery', 'showcase', ['count' => 1]),
                $h['posts'] ? structure_section('latest_posts', 'index', ['count' => 5]) : null,
                structure_section('gallery', 'bento', ['count' => 6], $soft),
                $h['events'] ? structure_section('upcoming_events', 'schedule', ['count' => 4]) : null,
                $h['faqs'] ? structure_section('faq', 'grid', ['count' => 4], $soft) : null,
                structure_section('cta', 'statement', ['heading' => 'Come and see it for yourself']),
            ]))],
        'index_first' => ['name' => 'Index-first', 'description' => 'The opening is a list of what is coming up or new, then the details in rows and a schedule.',
            'needs' => [], 'any' => ['events', 'posts'], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('index', ['index_source' => $h['events'] ? 'events' : 'posts']),
                $h['events'] ? structure_section('upcoming_events', 'schedule', ['count' => 6]) : null,
                $h['posts'] ? structure_section('latest_posts', 'lead', ['count' => 4], $soft) : null,
                $h['downloads'] ? structure_section('downloads', 'table', ['count' => 5]) : null,
                $h['faqs'] ? structure_section('faq', 'rows', ['count' => 5], $soft) : null,
                $h['newsletter'] ? structure_section('subscribe', 'band') : null,
                $contactBand(),
            ]))],
        'portfolio_grid' => ['name' => 'Portfolio grid', 'description' => 'The work first in a bento of projects, then an index of the rest, a quote and a way to get in touch.',
            'needs' => ['projects'], 'any' => [], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('settled'),
                structure_section('portfolio', 'bento', ['count' => 5]),
                $h['about'] ? $about('split', $soft) : null,
                structure_section('portfolio', 'index', ['count' => 8]),
                $h['testimonials'] ? structure_section('testimonials', 'statement', [], $soft) : null,
                $h['posts'] ? structure_section('latest_posts', 'rail', ['count' => 6]) : null,
                $contactBand(),
            ]))],
        'long_document' => ['name' => 'Long document', 'description' => 'A quiet page for reading: one column of text with documents, questions and a contact close.',
            'needs' => ['about'], 'any' => ['faqs', 'downloads', 'posts'], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('corridor'),
                $about('prose'),
                $h['downloads'] ? structure_section('downloads', 'table', ['count' => 8], $soft) : null,
                $h['posts'] ? structure_section('latest_posts', 'index', ['count' => 6]) : null,
                $h['faqs'] ? structure_section('faq', 'rows', ['count' => 8], $soft) : null,
                structure_section('spacer', 'rule'),
                $contactBand(),
            ]))],
        'quote_led' => ['name' => 'Quote-led', 'description' => 'What people say carries the page: one quote large, then the services or work it is about, and more voices.',
            'needs' => ['testimonials'], 'any' => ['services', 'projects', 'events'], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('stage'),
                structure_section('testimonials', 'statement'),
                $h['services'] ? structure_section('services', 'rows', ['count' => 4], $soft) : null,
                $h['projects'] && !$h['services'] ? structure_section('portfolio', 'grid', ['count' => 3], $soft) : null,
                $h['events'] && !$h['services'] && !$h['projects'] ? structure_section('upcoming_events', 'index', ['count' => 4], $soft) : null,
                $h['about'] ? $about('split') : null,
                structure_section('testimonials', 'rail', [], $soft),
                $h['faqs'] ? structure_section('faq', 'grid', ['count' => 4]) : null,
                structure_section('cta', 'band', ['heading' => 'Get in touch', 'button1_label' => 'Contact us', 'button1_url' => '/contact', 'button2_label' => '']),
            ]))],
        'catalogue' => ['name' => 'Catalogue', 'description' => 'Everything on offer in a table with prices, the hours, the team and a booking close.',
            'needs' => ['services'], 'any' => [], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('counter'),
                structure_section('services', 'table', ['count' => 12]),
                section_available('price_list') ? structure_section('price_list', 'rows', [], $soft) : null,
                $h['hours'] ? structure_section('hours', 'split') : null,
                $h['leaders'] ? structure_section('leaders', 'rail', ['count' => 6], $soft) : null,
                $h['testimonials'] ? structure_section('testimonials', 'grid') : null,
                $h['faqs'] ? structure_section('faq', 'rows', ['count' => 5], $soft) : null,
                structure_section('cta', 'statement', ['heading' => 'Book a time that suits you', 'button1_label' => 'Send a booking request', 'button1_url' => '/book', 'button2_label' => '']),
            ]))],
        'narrative' => ['name' => 'Narrative workflow', 'description' => 'How it works, step by step: the story pinned beside the steps, then what happens next.',
            'needs' => ['about', 'membership'], 'any' => ['events', 'services', 'posts'], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('ledge'),
                $about('statement'),
                structure_section('process', 'pinned', ['heading' => 'How joining works', 'intro' => '']),
                $h['services'] ? structure_section('services', 'grid', ['count' => 3], $soft) : null,
                $h['events'] ? structure_section('upcoming_events', 'rail', ['count' => 6], $soft) : null,
                $h['posts'] ? structure_section('latest_posts', 'index', ['count' => 4]) : null,
                $h['faqs'] ? structure_section('faq', 'rows', ['count' => 4], $soft) : null,
                structure_section('cta', 'band'),
            ]))],
        'stat_led' => ['name' => 'Stat-led', 'description' => 'Real counted figures open the page (members, events, posts, photos), then what they add up to.',
            'needs' => [], 'any' => [], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('banner'),
                structure_section('stats', 'figures', ['heading' => 'In numbers', 'items' => array_map(static fn (string $m): array => ['metric' => $m, 'value' => '', 'label' => match ($m) {
                    'members' => 'Members', 'events' => 'Events organised', 'posts' => 'News posts', 'photos' => 'Photos', default => 'Groups'}, 'icon' => ''], array_slice($h['figures'], 0, 4))]),
                $h['about'] ? $about('split', $soft) : null,
                $h['events'] ? structure_section('upcoming_events', 'grid', ['count' => 3]) : null,
                $h['posts'] ? structure_section('latest_posts', 'index', ['count' => 5], $soft) : null,
                $h['photos'] ? structure_section('gallery', 'rail', ['count' => 8]) : null,
                structure_section('cta', 'statement', ['heading' => 'Be part of the next number']),
            ]))],
        'manifesto' => ['name' => 'Manifesto', 'description' => 'Big statements in sequence: what you believe, what you do about it, and how to join in.',
            'needs' => ['about'], 'any' => [], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('corridor'),
                $about('statement'),
                structure_section('spacer', 'rule'),
                $h['events'] ? structure_section('upcoming_events', 'index', ['count' => 4], $soft) : null,
                $h['posts'] ? structure_section('latest_posts', 'lead', ['count' => 4]) : null,
                $h['testimonials'] ? structure_section('testimonials', 'statement', [], $soft) : null,
                $h['newsletter'] ? structure_section('subscribe', 'form') : null,
                structure_section('cta', 'statement', ['heading' => 'Join in']),
            ]))],
        'split_studio' => ['name' => 'Split studio', 'description' => 'Two columns throughout: text on one side, the work or the photos on the other, alternating.',
            'needs' => [], 'any' => ['projects', 'photos', 'services'], 'build' => static fn (array $h): array => array_values(array_filter([
                $hero('settled'),
                $h['about'] ? $about('split') : null,
                $h['projects'] ? structure_section('portfolio', 'grid', ['count' => 3], $soft) : null,
                $h['services'] ? structure_section('services', 'rows', ['count' => 4]) : null,
                $h['photos'] ? structure_section('gallery', 'showcase', ['count' => 5], $soft) : null,
                $h['posts'] ? structure_section('latest_posts', 'index', ['count' => 4]) : null,
                $h['hours'] ? structure_section('hours', 'split', [], $soft) : null,
                $contactBand(),
            ]))],
    ];
}

/** The structures this site can build now (the content each needs exists), with their sections. */
function page_structures_available(): array
{
    $h = structure_content();
    $out = [];
    foreach (page_structures() as $key => $st) {
        $ok = true;
        foreach ($st['needs'] as $n) {
            $ok = $ok && !empty($h[$n]);
        }
        if ($st['any'] !== []) {
            $ok = $ok && array_filter($st['any'], static fn (string $n): bool => !empty($h[$n])) !== [];
        }
        if ($key === 'stat_led') {
            $ok = count($h['figures']) >= 2; // only with real figures
        }
        if (!$ok) {
            continue;
        }
        $sections = array_values(array_filter(($st['build'])($h), static fn (array $s): bool => section_available((string) $s['type'])));
        // 6 to 9 sections: too little content means the structure is not offered; a long build keeps its close.
        if (count($sections) < 6) {
            continue;
        }
        if (count($sections) > 9) {
            $sections = array_merge(array_slice($sections, 0, 8), [end($sections)]);
        }
        $out[$key] = ['name' => $st['name'], 'description' => $st['description'], 'sections' => $sections];
    }
    return $out;
}

/** Create a new draft page in a structure; returns its id. Never changes an existing page. */
function page_structure_create(string $key, string $title, ?int $userId): ?int
{
    $st = page_structures_available()[$key] ?? null;
    if ($st === null) {
        return null;
    }
    $title = trim($title) !== '' ? mb_substr(trim($title), 0, 200) : $st['name'] . ' page';
    $slug = unique_slug('pages', slugify($title) !== '' ? slugify($title) : 'page');
    $id = db_insert('pages', ['title' => $title, 'slug' => $slug, 'status' => 'draft', 'visibility' => 'public', 'template' => 'structure:' . $key, 'author_id' => $userId, 'updated_by' => $userId]);
    builder_initialise($id, builder_fresh_ids($st['sections']), $userId);
    return $id;
}
