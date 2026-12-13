<?php
declare(strict_types=1);

// Keyboard focus outlines keep 3:1 against what they are drawn over
// (WCAG 2.2 focus appearance, Hallmark Floor 26a), whatever accent is picked.

test('focus ring: a light accent on a light page becomes a darker shade of it that reaches 3:1', function (): void {
    $d = design_effective('werkstatt', ['accent' => '#d4a843']);
    $t = design_tokens($d);
    $focus = $t['--c-focus'];
    ok($focus !== '#d4a843', 'the gold alone is 1.35:1 on the putty');
    ok(contrast_ratio($focus, $d['surface']) >= 3.0, 'reaches 3:1 on the page');
    ok(contrast_ratio($focus, $d['surface_2']) >= 3.0, 'and on the theme\'s second tone');
    ok(relative_luminance($focus) < relative_luminance('#d4a843'), 'a darker shade, not another colour');
    $rgb = hex_to_rgb($focus);
    ok($rgb[0] > $rgb[2], 'keeps the gold\'s warm hue');
});

test('focus ring: an accent that already reaches 3:1 is used unchanged', function (): void {
    $d = design_effective('werkstatt', []);
    same('#1949c5', design_tokens($d)['--c-focus']);
    same('#12355b', focus_color('#12355b', '#ffffff'));
});

test('focus ring: falls back to the page ink when no shade of the accent reaches 3:1', function (): void {
    // Mid greys either side of the light/dark line: no one shade reaches 3:1 on both tones.
    same(best_ink('#777777', '#111111', '#fcfcf8'), focus_color('#808080', '#777777', '#757575'));
    // On a dark page the shade goes lighter.
    $c = focus_color('#1a2b6c', '#0f0415');
    ok(contrast_ratio($c, '#0f0415') >= 3.0 && relative_luminance($c) > relative_luminance('#1a2b6c'));
});

test('focus ring: every theme with any owner accent and dark brand keeps 3:1 on the page and the dark bands', function (): void {
    $accents = ['#ffffff', '#ffe600', '#d4a843', '#00ffcc', '#808080', '#1949c5', '#000000', '#bb11ee'];
    foreach (array_keys(theme_list()) as $theme) {
        foreach ($accents as $a) {
            foreach ([[], ['brand' => '#bb11ee'], ['brand' => '#0a0a0a']] as $brand) {
                $d = design_effective($theme, ['accent' => $a] + $brand);
                $t = design_tokens($d);
                $where = "$theme, accent $a" . ($brand ? ', brand ' . $brand['brand'] : '');
                ok(contrast_ratio($t['--c-focus'], $d['surface']) >= 3.0, "page ring: $where");
                $dark = $d['brand_own'] && is_dark_ground($d['brand']) ? $d['brand'] : $d['dark'];
                if ($dark !== '' && isset($t['--c-dark-accent-text'])) {
                    ok(contrast_ratio($t['--c-dark-accent-text'], $dark) >= 3.0, "dark-band ring: $where");
                }
                ok(contrast_ratio($t['--c-brand-ink'], $d['brand']) >= 3.0, "brand-band ring: $where");
            }
        }
    }
});

test('focus ring: the Design screen reports the ring against 3:1, not the text threshold', function (): void {
    $report = design_contrast_report(design_effective('werkstatt', ['accent' => '#d4a843']));
    $row = $report[array_key_last($report)];
    same('Keyboard focus outline on the page (needs 3:1)', $row['label']);
    same(3.0, $row['min']);
    same(true, $row['ok']);
});

test('focus ring: site.css and layout.css draw page focus outlines with --c-focus', function (): void {
    foreach (['site.css', 'layout.css'] as $f) {
        $css = (string) file_get_contents(BASE . '/public/assets/css/' . $f);
        same(0, preg_match_all('/[^\n]*focus[^\n{]*\{[^}]*outline(?:-color)?:(?![^;]*--c-focus)[^;]*var\(--c-(?:accent|highlight)\)/', $css), "$f has no focus outline in the raw accent");
    }
});
