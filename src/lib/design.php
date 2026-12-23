<?php
declare(strict_types=1);

/*
 * Design system controls (§8): curated fonts, colour maths, WCAG contrast,
 * and the CSS custom properties generated from the super admin's choices.
 * The same derivation runs in the browser (assets/js/design.js) for the live
 * preview; tests pin both to the same numbers.
 */

/**
 * Curated fonts. Self-hosted families come from themes/fonts.json (built by
 * dev-tools/build-fonts.mjs from the Google Fonts repository: woff2 subsets in
 * public/assets/fonts, Latin + Latin Extended + Latin Extended Additional, and
 * the published .ttf, unmodified, for families with a Reserved Font Name);
 * system stacks download nothing.
 * @return array<string, array{label:string, stack:string, files:?string, kind:string, family?:string, faces?:list<array>, licence?:string}>
 */
function design_fonts(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $sans = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
    $serif = '"Iowan Old Style", "Palatino Linotype", Palatino, Georgia, "Times New Roman", serif';
    $mono = 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    // Labels Gather used before the theme gallery (kept so owners recognise them).
    $labels = [
        'bricolage-grotesque' => 'Bricolage Grotesque (bold display grotesk)',
        'instrument-sans' => 'Instrument Sans (crisp text sans)',
        'newsreader' => 'Newsreader (editorial serif)',
        'inter' => 'Inter (clean sans)',
        'manrope' => 'Manrope (modern sans)',
        'nunito' => 'Nunito (friendly rounded)',
        'source-serif-4' => 'Source Serif 4 (readable serif)',
        'lora' => 'Lora (warm serif)',
        'fraunces' => 'Fraunces (characterful serif)',
        'playfair-display' => 'Playfair Display (editorial serif)',
    ];
    $kinds = ['SANS_SERIF' => ['sans', 'sans'], 'SERIF' => ['serif', 'serif'], 'DISPLAY' => ['display', 'display'], 'MONOSPACE' => ['mono', 'monospace'], 'HANDWRITING' => ['display', 'script']];
    $out = [];
    $file = BASE . '/themes/fonts.json';
    $registry = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    foreach ((array) ($registry['families'] ?? []) as $key => $f) {
        if (!is_string($key) || !preg_match('/^[a-z0-9-]+$/', $key) || !is_array($f) || !is_array($f['faces'] ?? null) || $f['faces'] === []) {
            continue;
        }
        [$kind, $word] = $kinds[$f['category'] ?? ''] ?? ['sans', 'sans'];
        $variable = (bool) ($f['faces'][0]['variable'] ?? false);
        $family = $f['family'] . ($variable ? ' Variable' : ' Web');
        $fallback = match ($kind) { 'serif' => $serif, 'mono' => $mono, default => $sans };
        $out[$key] = [
            'label' => $labels[$key] ?? $f['family'] . ' (' . $word . ')',
            'stack' => '"' . $family . '", ' . $fallback,
            'files' => $key,
            'kind' => $kind,
            'family' => $family,
            'faces' => $f['faces'],
            'licence' => (string) ($f['licence'] ?? ''),
            'width' => (float) ($f['width'] ?? 0.5),
            'fit' => is_array($f['fit'] ?? null) ? $f['fit'] : null,
        ];
    }
    uasort($out, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));
    $out += [
        'system-sans'    => ['label' => 'System sans (no download)', 'stack' => $sans, 'files' => null, 'kind' => 'sans'],
        'system-serif'   => ['label' => 'System serif (no download)', 'stack' => $serif, 'files' => null, 'kind' => 'serif'],
        'system-rounded' => ['label' => 'System rounded (no download)', 'stack' => 'ui-rounded, "SF Pro Rounded", "Arial Rounded MT Bold", ' . $sans, 'files' => null, 'kind' => 'rounded'],
        'system-mono'    => ['label' => 'System monospace (no download)', 'stack' => $mono, 'files' => null, 'kind' => 'mono'],
    ];
    return $cache = $out;
}

/**
 * How much a heading face scales display text: faces wider than the ones the layout
 * was tuned with (advance per character over 0.54 em, measured at weight 700 by
 * dev-tools/measure-font-widths.mjs) step down in proportion, never below 0.72.
 */
/**
 * F6: how wide a font sets long words and figures, in em per character
 * (measured by dev-tools/font-metrics.mjs; system fonts and unmeasured faces
 * get a generous default). layout.css divides a column's width by the longest
 * word's length times this to size a display head so no word ever breaks.
 *
 * @return array{upper: float, mixed: float, figures: float}
 */
function design_font_fit(string $fontKey): array
{
    $fit = design_fonts()[$fontKey]['fit'] ?? null;
    $num = static fn (mixed $v, float $d): float => is_numeric($v) && (float) $v > 0.1 && (float) $v < 2 ? round((float) $v, 3) : $d;
    return [
        'upper' => $num($fit['upper'] ?? null, 0.8),
        'mixed' => $num($fit['mixed'] ?? null, 0.68),
        'figures' => $num($fit['figures'] ?? null, 0.68),
    ];
}

function design_display_scale(string $fontKey): float
{
    $w = (float) (design_fonts()[$fontKey]['width'] ?? 0.5);
    $scale = $w > 0 ? 0.54 / $w : 1.0;
    return $scale >= 0.97 ? 1.0 : round(max(0.72, $scale), 3);
}

/** Corner radius scales: [s, m, l, xl]. */
function design_radius_scales(): array
{
    return [
        'none'    => ['label' => 'Square', 'values' => [0, 0, 0, 0]],
        'sharp'   => ['label' => 'Sharp', 'values' => [0, 2, 4, 6]],
        'soft'    => ['label' => 'Soft', 'values' => [4, 6, 10, 14]],
        'rounded' => ['label' => 'Rounded', 'values' => [6, 10, 16, 24]],
        'round'   => ['label' => 'Extra round', 'values' => [10, 16, 24, 32]],
    ];
}

function design_button_styles(): array
{
    return ['pill' => 'Pill', 'rounded' => 'Rounded corners', 'square' => 'Square'];
}

/** Header logo heights: a wide or detailed logo reads better larger. @return array<string, array{label:string, px:int}> */
/** How photos on the public site are treated: the theme's own look (some print themes turn them black and white) or full colour. */
function design_photo_styles(): array
{
    return ['theme' => ['label' => 'As the theme shows them'], 'colour' => ['label' => 'Always in full colour']];
}

function design_logo_sizes(): array
{
    return ['standard' => ['label' => 'Standard', 'px' => 44], 'large' => ['label' => 'Large', 'px' => 60], 'xlarge' => ['label' => 'Extra large', 'px' => 76]];
}

/** Unicode coverage of every self-hosted file (one file per face). */
const FONT_UNICODE_RANGE = 'U+0000-024F,U+0250-02FF,U+0300-036F,U+1D00-1DBF,U+1E00-1EFF,U+2000-206F,U+20A0-20C0,U+2100-2122,U+2190-2193,U+2212,U+2215,U+2C60-2C7F,U+A720-A7FF,U+FB00-FB06,U+FEFF,U+FFFD';

/**
 * @font-face rules for the given font keys (null = every self-hosted font,
 * used by the Design screen's previews, where any font may be tried).
 * @param list<string>|null $keys
 */
function design_font_faces(?array $keys = null): string
{
    $css = '';
    foreach (design_fonts() as $key => $f) {
        if ($f['files'] === null || ($keys !== null && !in_array($key, $keys, true))) {
            continue;
        }
        foreach ($f['faces'] as $face) {
            $file = (string) $face['file'];
            if (!preg_match('/^[a-z0-9-]+\.(woff2|ttf)$/', $file, $ext)) {
                continue;
            }
            // Reserved-font-name families are served unmodified as TrueType.
            $format = $ext[1] === 'ttf' ? 'truetype' : 'woff2';
            $weight = preg_match('/^\d{3}( \d{3})?$/', (string) $face['weight']) ? (string) $face['weight'] : '400';
            $style = $face['style'] === 'italic' ? 'italic' : 'normal';
            $src = !empty($face['variable'])
                ? sprintf('url(/assets/fonts/%1$s) format("%2$s-variations"),url(/assets/fonts/%1$s) format("%2$s")', $file, $format)
                : sprintf('url(/assets/fonts/%s) format("%s")', $file, $format);
            $css .= sprintf("@font-face{font-family:\"%s\";font-style:%s;font-display:swap;font-weight:%s;src:%s;unicode-range:%s}\n", $f['family'], $style, $weight, $src, FONT_UNICODE_RANGE);
        }
    }
    return $css;
}

/** Font keys a design uses (heading, body and the theme's figure face). @return list<string> */
function design_font_keys(array $d): array
{
    return array_values(array_unique(array_filter([$d['heading_font'] ?? '', $d['body_font'] ?? '', $d['outlier_font'] ?? ''], static fn (string $k): bool => $k !== '')));
}

// ---- Colour maths -------------------------------------------------------------

function hex_valid(string $hex): bool
{
    return (bool) preg_match('/^#[0-9a-f]{6}$/i', $hex);
}

/** @return array{0:int,1:int,2:int} */
function hex_to_rgb(string $hex): array
{
    if (!hex_valid($hex)) {
        throw new InvalidArgumentException('Bad colour ' . $hex);
    }
    return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
}

/** @param array{0:int|float,1:int|float,2:int|float} $rgb */
function rgb_to_hex(array $rgb): string
{
    return sprintf('#%02x%02x%02x', ...array_map(static fn ($c): int => max(0, min(255, (int) round($c))), $rgb));
}

/** Mix $a towards $b by $t (0 = a, 1 = b) in sRGB. */
function color_mix(string $a, string $b, float $t): string
{
    $x = hex_to_rgb($a);
    $y = hex_to_rgb($b);
    return rgb_to_hex([$x[0] + ($y[0] - $x[0]) * $t, $x[1] + ($y[1] - $x[1]) * $t, $x[2] + ($y[2] - $x[2]) * $t]);
}

/** WCAG 2.x relative luminance. */
function relative_luminance(string $hex): float
{
    $out = 0.0;
    foreach (hex_to_rgb($hex) as $i => $c) {
        $s = $c / 255;
        $lin = $s <= 0.04045 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        $out += [0.2126, 0.7152, 0.0722][$i] * $lin;
    }
    return $out;
}

/** WCAG contrast ratio, 1..21. */
function contrast_ratio(string $a, string $b): float
{
    $la = relative_luminance($a);
    $lb = relative_luminance($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/** White or near-black text, whichever reads better on $bg. */
function best_ink(string $bg, string $dark = '#111111', string $light = '#ffffff'): string
{
    return contrast_ratio($bg, $light) >= contrast_ratio($bg, $dark) ? $light : $dark;
}

/** Is this a dark ground (light text reads better on it)? */
function is_dark_ground(string $hex): bool
{
    return relative_luminance($hex) < 0.18;
}

/** Darken $fg (towards black; towards white on a dark ground) until it reaches $target contrast on $bg. */
function ensure_contrast(string $fg, string $bg, float $target = 4.5): string
{
    $towards = is_dark_ground($bg) ? '#ffffff' : '#000000';
    $c = $fg;
    for ($i = 0; $i < 20 && contrast_ratio($c, $bg) < $target; $i++) {
        $c = color_mix($c, $towards, 0.1);
    }
    return $c;
}

/**
 * Keyboard focus ring colour on $bg (WCAG 2.2 focus appearance, 3:1): the
 * accent when it already reaches 3:1 there, otherwise the nearest darker shade
 * (lighter on a dark ground) that does, otherwise the ground's own ink.
 * $bg2 is the page's second tone; the ring keeps 3:1 on it too.
 */
function focus_color(string $accent, string $bg, string $bg2 = ''): string
{
    $c = ensure_contrast($accent, $bg, 3.0);
    if ($bg2 !== '' && is_dark_ground($bg2) === is_dark_ground($bg)) {
        $c = ensure_contrast($c, $bg2, 3.0);
    }
    $ok = contrast_ratio($c, $bg) >= 3.0 && ($bg2 === '' || contrast_ratio($c, $bg2) >= 3.0);
    return $ok ? $c : best_ink($bg, '#111111', '#fcfcf8');
}

/** A hex colour a theme's tokens.css sets for $name ("var(--x)" followed one step), or null. */
function theme_token_hex(string $theme, string $name, int $depth = 0): ?string
{
    $file = BASE . '/themes/' . $theme . '/tokens.css';
    $css = is_file($file) ? (string) file_get_contents($file) : '';
    if (!preg_match('/(?<![\w-])' . preg_quote($name, '/') . ':\s*([^;]+);/', $css, $m)) {
        return null;
    }
    $v = strtolower(trim($m[1]));
    if (hex_valid($v)) {
        return $v;
    }
    return $depth < 2 && preg_match('/^var\((--[a-z0-9-]+)\)$/', $v, $r) ? theme_token_hex($theme, $r[1], $depth + 1) : null;
}

// ---- Tokens -------------------------------------------------------------------

/** Theme defaults from theme.json "design" (colours, fonts, radius, button). */
function theme_design_defaults(string $theme): array
{
    $meta = theme_list()[$theme] ?? [];
    $d = is_array($meta['design'] ?? null) ? $meta['design'] : [];
    return [
        'brand' => hex_valid((string) ($d['brand'] ?? '')) ? strtolower((string) $d['brand']) : '#12355b',
        'accent' => hex_valid((string) ($d['accent'] ?? '')) ? strtolower((string) $d['accent']) : '#0b7577',
        'surface' => hex_valid((string) ($d['surface'] ?? '')) ? strtolower((string) $d['surface']) : '#ffffff',
        'heading_font' => array_key_exists((string) ($d['heading_font'] ?? ''), design_fonts()) ? (string) $d['heading_font'] : 'bricolage-grotesque', // F: no Inter, Roboto or Arial as defaults
        'body_font' => array_key_exists((string) ($d['body_font'] ?? ''), design_fonts()) ? (string) $d['body_font'] : 'instrument-sans',
        'radius' => array_key_exists((string) ($d['radius'] ?? ''), design_radius_scales()) ? (string) $d['radius'] : 'rounded',
        'button' => array_key_exists((string) ($d['button'] ?? ''), design_button_styles()) ? (string) $d['button'] : 'pill',
        'logo' => 'standard',
        'photos' => 'theme',
        // E4: the theme's figure face (Hallmark "outlier"); not an owner setting.
        'outlier_font' => array_key_exists((string) ($d['outlier_font'] ?? ''), design_fonts()) ? (string) $d['outlier_font'] : '',
        // The theme's dark band and its accent there, so owner colours can keep focus rings and links readable on it.
        // The theme's second page tone (wells, quiet footers), which focus rings are also drawn over.
        'surface_2' => theme_token_hex($theme, '--c-surface-2') ?? '',
        'dark' => theme_token_hex($theme, '--c-dark') ?? '',
        'dark_accent' => theme_token_hex($theme, '--c-dark-accent-text') ?? '',
    ];
}

/** Saved customisations merged over the theme defaults. */
function design_effective(?string $theme = null, ?array $custom = null): array
{
    $theme ??= active_theme();
    $custom ??= (array) setting('design', []);
    $out = theme_design_defaults($theme);
    $themeColours = ['brand' => $out['brand'], 'accent' => $out['accent']];
    foreach (['brand', 'accent'] as $k) {
        if (isset($custom[$k]) && is_string($custom[$k]) && hex_valid($custom[$k])) {
            $out[$k] = strtolower($custom[$k]);
        }
        // The owner's own colour also replaces the theme's matching highlight and dark tones.
        $out[$k . '_own'] = $out[$k] !== $themeColours[$k];
    }
    foreach (['heading_font' => design_fonts(), 'body_font' => design_fonts(), 'radius' => design_radius_scales(), 'button' => design_button_styles(), 'logo' => design_logo_sizes(), 'photos' => design_photo_styles()] as $k => $allowed) {
        if (isset($custom[$k]) && is_string($custom[$k]) && array_key_exists($custom[$k], $allowed)) {
            $out[$k] = $custom[$k];
        }
    }
    return $out;
}

/**
 * Custom properties derived from a design: brand/accent families with
 * readable inks, font stacks, radius scale and button shape.
 * @return array<string,string> property => value
 */
function design_tokens(array $d): array
{
    $brand = $d['brand'];
    $accent = $d['accent'];
    $surface = $d['surface'] ?? '#ffffff';
    $brandStrong = color_mix($brand, '#000000', 0.28);
    // Soft tints mix toward white, or toward the page on a dark theme (E4).
    $softBase = is_dark_ground($surface) ? $surface : '#ffffff';
    $accentSoft = color_mix($accent, $softBase, 0.86);
    // Light ink is a warm near-white (never pure #fff): the same value as
    // --c-light in themes/base.css.
    $light = '#fcfcf8';
    $darkInk = best_ink($brandStrong, '#111111', $light);
    [$s, $m, $l, $xl] = design_radius_scales()[$d['radius']]['values'];
    $fonts = design_fonts();
    $outlier = (string) ($d['outlier_font'] ?? '');
    $fit = design_font_fit((string) $d['heading_font']);
    $figures = max($fit['figures'], $outlier !== '' && isset($fonts[$outlier]) ? design_font_fit($outlier)['figures'] : 0.0);
    return [
        '--c-brand' => $brand,
        '--c-brand-strong' => $brandStrong,
        '--c-brand-ink' => best_ink($brand, '#111111', $light),
        '--c-brand-soft' => color_mix($brand, $softBase, 0.9),
        '--c-on-dark-strong' => $darkInk,
        '--c-on-dark' => $darkInk === $light ? '#e9eef4' : '#1b1b1b',
        '--c-on-dark-muted' => $darkInk === $light ? color_mix('#e9eef4', $brandStrong, 0.22) : color_mix('#1b1b1b', $brandStrong, 0.25),
        '--c-accent' => $accent,
        '--c-accent-strong' => color_mix($accent, '#000000', 0.18),
        '--c-accent-ink' => best_ink($accent, '#111111', $light),
        '--c-accent-soft' => $accentSoft,
        '--c-accent-text' => ensure_contrast($accent, $accentSoft),
        '--c-link' => ensure_contrast($accent, $surface),
        // Keyboard focus outline on the page: keeps 3:1 against the surface whatever accent is picked.
        '--c-focus' => focus_color($accent, $surface, hex_valid((string) ($d['surface_2'] ?? '')) ? (string) $d['surface_2'] : ''),
        '--focus-ring' => 'color-mix(in srgb, ' . $accent . ' 30%, transparent)',
        '--font-heading' => $fonts[$d['heading_font']]['stack'],
        '--font-body' => $fonts[$d['body_font']]['stack'],
        // A wide display face sets the site name and the display sizes a step smaller (E1/E4).
        '--display-scale' => (string) design_display_scale($d['heading_font']),
        // F6: em per character of the heading face, for sizing display heads by their column.
        '--fit-upper' => (string) $fit['upper'],
        '--fit-mixed' => (string) $fit['mixed'],
        '--fit-figure' => (string) $figures,
        '--radius-s' => $s . 'px',
        '--radius-m' => $m . 'px',
        '--radius-l' => $l . 'px',
        '--radius-xl' => $xl . 'px',
        '--logo-h' => (design_logo_sizes()[(string) ($d['logo'] ?? '')]['px'] ?? 44) . 'px',
        '--button-radius' => match ($d['button']) { 'square' => $s . 'px', 'rounded' => $m . 'px', default => '999px' },
    ] + ($outlier !== '' && isset($fonts[$outlier]) ? ['--font-outlier-face' => $fonts[$outlier]['stack']] : [])
      + design_own_tokens($d);
}

/**
 * Tokens a theme sets in its own colours (highlight buttons, glows, dark bands,
 * the photo treatment) that must follow the owner's choices instead.
 * @return array<string,string>
 */
function design_own_tokens(array $d): array
{
    $out = [];
    // The dark bands: the owner's dark brand, else the theme's own dark.
    $ownDark = !empty($d['brand_own']) && is_dark_ground($d['brand']);
    $darkBand = $ownDark ? $d['brand'] : (hex_valid((string) ($d['dark'] ?? '')) ? (string) $d['dark'] : '');
    if (!empty($d['accent_own'])) {
        $a = $d['accent'];
        $darkAccent = color_mix($a, '#ffffff', 0.45);
        $out += [
            '--c-highlight' => $a,
            '--c-highlight-strong' => color_mix($a, '#000000', 0.18),
            '--c-highlight-ink' => best_ink($a, '#111111', '#fcfcf8'),
            '--c-glow' => $a,
            // Links and focus rings on the dark bands: kept at 4.5:1 there.
            '--c-dark-accent-text' => $darkBand !== '' ? ensure_contrast($darkAccent, $darkBand) : $darkAccent,
        ];
    } elseif ($ownDark && hex_valid((string) ($d['dark_accent'] ?? ''))) {
        // The theme's dark-band accent was tuned for the theme's dark, not the owner's brand.
        $out['--c-dark-accent-text'] = ensure_contrast((string) $d['dark_accent'], $darkBand);
    }
    if (!empty($d['brand_own']) && is_dark_ground($d['brand'])) {
        $b = $d['brand'];
        $out += ['--c-dark' => $b, '--c-dark-2' => color_mix($b, '#ffffff', 0.08), '--glass-dark-solid' => color_mix($b, '#ffffff', 0.06)];
        // Quiet text on the dark bands (the theme's is 68% light ink): lighter where the brand is too bright for it.
        $muted = color_mix($b, '#fcfcf8', 0.68);
        if (contrast_ratio($muted, $b) < 4.5) {
            $lifted = ensure_contrast($muted, $b);
            // The brightest dark brands (4.5 to 4.57:1 with white) leave room for white only.
            $out['--c-dark-muted'] = contrast_ratio($lifted, $b) >= 4.5 ? $lifted : '#ffffff';
        }
    }
    if (($d['photos'] ?? 'theme') === 'colour') {
        $out['--photo-filter'] = 'none';
    }
    return $out;
}

/**
 * Contrast checks shown on the Design screen (WCAG AA: 4.5:1 for text).
 * @return list<array{label:string, fg:string, bg:string, ratio:float, ok:bool}>
 */
function design_contrast_report(array $d): array
{
    $t = design_tokens($d);
    $surface = $d['surface'] ?? '#ffffff';
    $pairs = [
        ['Text on brand-coloured buttons and bands', $t['--c-brand-ink'], $d['brand']],
        ['Text on accent buttons', $t['--c-accent-ink'], $d['accent']],
        ['Accent colour as link text on the page', $d['accent'], $surface],
        ['Footer and top bar text', $t['--c-on-dark'], $t['--c-brand-strong']],
        ['Muted footer text', $t['--c-on-dark-muted'], $t['--c-brand-strong']],
        // Focus outlines are not text: WCAG 2.2 asks 3:1 against what they are drawn over.
        ['Keyboard focus outline on the page (needs 3:1)', $t['--c-focus'], $surface, 3.0],
    ];
    $out = [];
    foreach ($pairs as $pair) {
        [$label, $fg, $bg] = $pair;
        $min = $pair[3] ?? 4.5;
        $ratio = round(contrast_ratio($fg, $bg), 2);
        $out[] = ['label' => $label, 'fg' => $fg, 'bg' => $bg, 'ratio' => $ratio, 'ok' => $ratio >= $min, 'min' => $min];
    }
    return $out;
}

/**
 * Validate the Design form.
 * @return array{0:array,1:array<string,string>} [design values, errors]
 */
function design_validate(array $input): array
{
    $out = [];
    $errors = [];
    foreach (['brand' => 'Brand colour', 'accent' => 'Accent colour'] as $k => $label) {
        $v = strtolower(trim((string) ($input[$k] ?? '')));
        if (!hex_valid($v)) {
            $errors[$k] = "$label must be a colour like #12355b.";
        }
        $out[$k] = $v;
    }
    foreach (['heading_font' => design_fonts(), 'body_font' => design_fonts(), 'radius' => design_radius_scales(), 'button' => design_button_styles(), 'logo' => design_logo_sizes(), 'photos' => design_photo_styles()] as $k => $allowed) {
        $v = (string) ($input[$k] ?? ['logo' => 'standard', 'photos' => 'theme'][$k] ?? ''); // older forms post no logo size or photo choice
        if (!array_key_exists($v, $allowed)) {
            $errors[$k] = 'Choose one of the options.';
        }
        $out[$k] = $v;
    }
    return [$out, $errors];
}

function design_tokens_css(array $tokens): string
{
    $css = ":root{\n";
    foreach ($tokens as $prop => $value) {
        if (!preg_match('/^--[a-z0-9-]+$/', $prop) || preg_match('/[{};<>]/', $value)) {
            continue;
        }
        $css .= '  ' . $prop . ': ' . $value . ";\n";
    }
    return $css . "}\n";
}

/**
 * The woff2 files of the active heading and body fonts (upright face; for a
 * family of static weights, the one nearest the weight it is set in),
 * preloaded in the page head so text renders in its final face without a late swap.
 * @return list<string> URLs
 */
function design_preload_fonts(): array
{
    [$theme, $preview] = request_theme();
    $d = $preview ? theme_design_defaults($theme) : design_effective($theme);
    $fonts = design_fonts();
    $out = [];
    $headingWeight = (int) (theme_list()[$theme]['heading_weight'] ?? 600);
    foreach ([[$d['heading_font'], $headingWeight], [$d['body_font'], 400]] as [$key, $weight]) {
        if (($fonts[$key]['files'] ?? null) === null) {
            continue;
        }
        $best = null;
        foreach ($fonts[$key]['faces'] as $face) {
            if ($face['style'] !== 'normal') {
                continue;
            }
            $w = array_map('intval', explode(' ', (string) $face['weight']));
            $lo = $w[0];
            $hi = $w[count($w) - 1];
            $dist = $weight < $lo ? $lo - $weight : ($weight > $hi ? $weight - $hi : 0);
            if ($best === null || $dist < $best[0]) {
                $best = [$dist, (string) $face['file']];
            }
        }
        if ($best !== null) {
            $out[] = '/assets/fonts/' . $best[1];
        }
    }
    return array_values(array_unique($out));
}
