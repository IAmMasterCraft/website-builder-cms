<?php
declare(strict_types=1);

/** Installed themes: themes/<key>/theme.json. */
function theme_list(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $out = [];
    foreach (glob(BASE . '/themes/*/theme.json') ?: [] as $file) {
        $key = basename(dirname($file));
        if (!preg_match('/^[a-z0-9-]+$/', $key)) {
            continue;
        }
        $meta = json_decode((string) file_get_contents($file), true);
        if (is_array($meta)) {
            $out[$key] = $meta + ['name' => $key, 'description' => '', 'swatches' => []];
            $out[$key]['has_preview'] = is_file(BASE . '/themes/' . $key . '/preview.webp');
            // The gallery card line: Hallmark themes carry a short summary; Gather's own use the description up to its colon.
            $out[$key]['summary'] = (string) ($out[$key]['summary'] ?? strtok((string) $out[$key]['description'], ':'));
        }
    }
    // Civic first (the default), then Gather's own themes, then the Hallmark themes (E4), each alphabetical.
    uksort($out, static fn (string $a, string $b): int => [$a !== 'civic', ($out[$a]['source'] ?? '') === 'hallmark', $a] <=> [$b !== 'civic', ($out[$b]['source'] ?? '') === 'hallmark', $b]);
    return $cache = $out;
}

function active_theme(): string
{
    $key = (string) setting('site.theme', 'civic');
    return array_key_exists($key, theme_list()) ? $key : 'civic';
}

/**
 * Theme for this request: staff may preview another theme with ?theme_preview=
 * (used by the Design screen's live preview).
 */
function request_theme(): array
{
    $preview = (string) ($_GET['theme_preview'] ?? '');
    if ($preview !== '' && array_key_exists($preview, theme_list()) && is_staff(current_user())) {
        return [$preview, true];
    }
    return [active_theme(), false];
}

/**
 * The theme's CSS: self-hosted font faces, theme tokens, overrides, then the
 * super admin's customisations (unless $custom is false: plain theme for previews).
 */
function theme_css(?string $key = null, bool $custom = true): string
{
    $key ??= active_theme();
    $dir = BASE . '/themes/' . $key;
    $design = $custom ? design_effective($key) : theme_design_defaults($key);
    // E4: only the faces this design uses; a plain preview (Design screen, theme
    // gallery) declares every font so the owner can try any of them live.
    $css = '/* theme: ' . $key . " */\n" . design_font_faces($custom ? design_font_keys($design) : null);
    $css .= (string) file_get_contents(BASE . '/themes/base.css') . "\n";
    foreach (['tokens.css', 'overrides.css'] as $f) {
        if (is_file($dir . '/' . $f)) {
            $css .= (string) file_get_contents($dir . '/' . $f) . "\n";
        }
    }
    $css .= "/* design */\n" . design_tokens_css(design_tokens($design));
    // F6: themes that set display heads in capitals size them by the capitals' width.
    $css .= ':root{--fit-display:var(' . (theme_display_upper($key) ? '--fit-upper' : '--fit-mixed') . ")}\n";
    return $css;
}

/** Does the theme set its display heads (hero title, page and section heads) in capitals? */
function theme_display_upper(string $key): bool
{
    $file = BASE . '/themes/' . $key . '/overrides.css';
    if (!preg_match('/^[a-z0-9-]+$/', $key) || !is_file($file)) {
        return false;
    }
    $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
    foreach ($m as [, $selector, $body]) {
        if (preg_match('/text-transform\s*:\s*uppercase/i', $body) && preg_match('/hero-title|page-hero|blk-head|\bh1\b|\bh2\b|stat-value|display/', $selector)) {
            return true;
        }
    }
    return false;
}

function theme_css_url(?string $key = null, bool $custom = true): string
{
    $key ??= active_theme();
    $v = max((int) filemtime(BASE . '/src/lib/design.php'), (int) filemtime(BASE . '/themes/base.css'), is_file(BASE . '/themes/fonts.json') ? (int) filemtime(BASE . '/themes/fonts.json') : 0);
    foreach (['tokens.css', 'overrides.css', 'theme.json'] as $f) {
        $file = BASE . '/themes/' . $key . '/' . $f;
        $v = max($v, is_file($file) ? (int) filemtime($file) : 0);
    }
    $hash = substr(sha1(json_encode($custom ? design_effective($key) : theme_design_defaults($key), JSON_THROW_ON_ERROR)), 0, 8);
    return '/theme.css?t=' . $key . ($custom ? '' : '&plain=1') . '&v=' . $v . '-' . $hash;
}

/** Words of a text, lowercased and stemmed the way Hallmark's deal reads a prompt. @return list<string> */
function theme_words(string $text): array
{
    $stop = ['build', 'make', 'create', 'design', 'need', 'want', 'please', 'page', 'site', 'website', 'landing', 'called', 'for', 'and', 'the', 'with', 'that', 'this', 'our', 'your', 'are', 'from', 'who', 'all', 'you'];
    $out = [];
    foreach (preg_split('/\s+/', strtolower((string) preg_replace('/[^a-z0-9\s-]/i', ' ', $text))) ?: [] as $w) {
        if (strlen($w) <= 2 || in_array($w, $stop, true)) {
            continue;
        }
        $out[] = theme_stem($w);
    }
    return array_values(array_unique($out));
}

function theme_stem(string $w): string
{
    $x = (string) preg_replace('/(?:ing|ed)$/', '', $w);
    if (strlen($x) < 3) {
        $x = $w;
    }
    return str_ends_with($x, 'ss') ? $x : (string) preg_replace('/s$/', '', $x);
}

/** The genre a kind of site leans to (Hallmark's genres), for the suggestion score. */
function kind_genre(string $kind): string
{
    return ['business' => 'modern-minimal', 'creator' => 'editorial'][$kind] ?? 'playful';
}

/**
 * E4: three themes "suggested for this site", as Hallmark's deal picks them:
 * each Hallmark theme scores its keywords against the site kind's words and the
 * site's own name, tagline and footer text (rare keywords weigh more), +2 for the
 * kind's genre and -1 otherwise; the second pick prefers a different paper
 * (light, mid, dark) and the picks differ in genre/paper where they can. The
 * current theme is never suggested. Ties break on a hash of the site name, so a
 * site gets a stable hand.
 * @return list<array{key:string, fit:int, hits:list<string>}>
 */
function theme_suggest(?string $kind = null, ?string $text = null, ?string $current = null, int $n = 3): array
{
    $kind ??= site_kind();
    $text ??= setting('site.name', '') . ' ' . setting('site.tagline', '') . ' ' . setting('site.footer_about', '');
    $current ??= active_theme();
    $bag = array_flip(array_merge(theme_words(implode(' ', kind_theme_words($kind))), theme_words((string) $text)));
    $themes = array_filter(theme_list(), static fn (array $t, string $k): bool => ($t['source'] ?? '') === 'hallmark' && $k !== $current, ARRAY_FILTER_USE_BOTH);
    $df = [];
    foreach ($themes as $t) {
        foreach (array_unique(array_map('strtolower', (array) ($t['keywords'] ?? []))) as $kw) {
            $df[$kw] = ($df[$kw] ?? 0) + 1;
        }
    }
    $genre = kind_genre($kind);
    $salt = (string) setting('site.name', '');
    $scored = [];
    foreach ($themes as $key => $t) {
        $fit = 0;
        $hits = [];
        foreach ((array) ($t['keywords'] ?? []) as $kw) {
            $parts = array_map('theme_stem', preg_split('/\s+/', strtolower((string) $kw)) ?: []);
            if ($parts !== [] && array_diff($parts, array_keys($bag)) === []) {
                $d = $df[strtolower((string) $kw)] ?? 1;
                $fit += $d <= 2 ? 3 : ($d <= 4 ? 2 : 1);
                $hits[] = (string) $kw;
            }
        }
        $fit += ($t['genre'] ?? '') === $genre ? 2 : -1;
        $scored[] = ['key' => (string) $key, 'fit' => $fit, 'hits' => $hits, 'paper' => (string) ($t['paper'] ?? 'light'), 'genre' => (string) ($t['genre'] ?? ''), 'r' => crc32($salt . '|' . $key)];
    }
    usort($scored, static fn (array $a, array $b): int => [$b['fit'], $a['r']] <=> [$a['fit'], $b['r']]);
    $picked = [];
    if ($scored !== []) {
        $picked[] = array_shift($scored);
    }
    while (count($picked) < $n && $scored !== []) {
        $best = $scored[0];
        $idx = 0;
        foreach ($scored as $i => $s) {
            $fresh = count($picked) === 1
                ? $s['paper'] !== $picked[0]['paper']
                : !in_array($s['paper'] . $s['genre'], array_map(static fn (array $p): string => $p['paper'] . $p['genre'], $picked), true);
            if ($fresh && $s['fit'] >= $best['fit'] - 2) {
                $idx = $i;
                break;
            }
        }
        $picked[] = $scored[$idx];
        array_splice($scored, $idx, 1);
    }
    return array_map(static fn (array $p): array => ['key' => $p['key'], 'fit' => $p['fit'], 'hits' => $p['hits']], $picked);
}

/** E4: the gallery's genre filter (Hallmark's four genres plus Gather's own five themes). */
function theme_genres(): array
{
    return ['editorial' => 'Editorial', 'modern-minimal' => 'Modern minimal', 'atmospheric' => 'Atmospheric', 'playful' => 'Playful', 'gather' => 'Gather originals'];
}

function theme_genre_label(array $t): string
{
    return ($t['source'] ?? '') === 'hallmark' ? (theme_genres()[(string) ($t['genre'] ?? '')] ?? '') : 'Gather original';
}

/**
 * E4: the theme gallery, filtered by genre and a search (every word must match
 * the name, material line, keywords, genre or font names).
 * @return array<string, array> theme key => theme.json metadata
 */
function theme_gallery(string $genre = '', string $search = ''): array
{
    $fonts = design_fonts();
    $words = preg_split('/\s+/', mb_strtolower(trim($search))) ?: [];
    $words = array_filter($words, static fn (string $w): bool => $w !== '');
    $out = [];
    foreach (theme_list() as $key => $t) {
        $hallmark = ($t['source'] ?? '') === 'hallmark';
        if ($genre === 'gather' ? $hallmark : ($genre !== '' && ($t['genre'] ?? '') !== $genre)) {
            continue;
        }
        if ($words !== []) {
            $d = (array) ($t['design'] ?? []);
            $hay = mb_strtolower(implode(' ', [
                $key, $t['name'], $t['description'], $t['summary'], implode(' ', (array) ($t['keywords'] ?? [])), theme_genre_label($t),
                $fonts[$d['heading_font'] ?? '']['label'] ?? '', $fonts[$d['body_font'] ?? '']['label'] ?? '',
            ]));
            foreach ($words as $w) {
                if (!str_contains($hay, $w)) {
                    continue 2;
                }
            }
        }
        $out[$key] = $t;
    }
    return $out;
}

/** The theme (and its customisations) in use before the last switch, for Revert; null when there is none. */
function theme_previous(): ?array
{
    $p = setting('site.theme_previous');
    if (!is_array($p) || !is_string($p['theme'] ?? null) || !array_key_exists($p['theme'], theme_list())
        || ($p['theme'] === active_theme() && (!is_array($p['layout'] ?? null) || layout_clean($p['layout']) === layout_saved()))) {
        return null;
    }
    return ['theme' => $p['theme'], 'design' => is_array($p['design'] ?? null) ? $p['design'] : [],
        // F5: the layout in use before the switch (older records have none: the layout is left as it is).
        'layout' => is_array($p['layout'] ?? null) ? layout_clean($p['layout']) : null];
}

/**
 * Switch the site to a theme with the given customisations. When the theme
 * changes, the one in use is kept as the previous theme so Revert brings it
 * back with its own colours and fonts.
 */
function theme_switch(string $theme, array $custom, ?array $layout = null): void
{
    $current = active_theme();
    $currentLayout = layout_saved();
    if ($theme !== $current || ($layout !== null && $layout !== $currentLayout)) {
        setting_set('site.theme_previous', ['theme' => $current, 'design' => (array) setting('design', []), 'layout' => $currentLayout]);
    }
    setting_set('site.theme', $theme);
    setting_set('design', $custom);
    if ($layout !== null) {
        setting_set('layout', layout_clean($layout)); // F5: "Look and layout"
    }
    favicon_ensure(null, true); // the letter tile follows the new colours at once
}

/**
 * Pages of this site the Design preview can show: home, then the local links
 * of the main menu (switched-off features are already left out).
 * @return array<string, string> path => label
 */
function theme_preview_pages(): array
{
    $pages = ['/' => 'Home'];
    foreach (menu_tree('main') as $item) {
        foreach (array_merge([$item], $item['children']) as $node) {
            $href = (string) $node['href'];
            if (count($pages) < 12 && str_starts_with($href, '/') && !str_starts_with($href, '//') && !isset($pages[$href]) && !preg_match('/[?#]/', $href)) {
                $pages[$href] = (string) $node['label'];
            }
        }
    }
    return $pages;
}

/** The preview frame's address: a page of the site shown in the given theme. */
function theme_preview_url(string $page, string $theme): string
{
    return $page . '?theme_preview=' . rawurlencode($theme);
}
