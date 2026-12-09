<?php
declare(strict_types=1);

/*
 * Addendum E4: converts the 50 Hallmark themes (MIT, copied with their
 * LICENSE into dev-tools/hallmark-themes/ from the vendored skill at commit
 * 04977e15f3df, Hallmark v2.0.0) into Gather theme folders themes/<slug>/:
 *
 *   theme.json   name, material line, genre, keywords, swatches, "design"
 *                defaults (brand, accent, surface, fonts, radius, button)
 *   tokens.css   the theme's OKLCH palette converted to sRGB hex and mapped
 *                onto Gather's --c-* tokens, plus type, rule and shadow tokens
 *   overrides.css the theme's Type, Surfaces, Controls, Motion and photo
 *                treatment translated onto Gather's own classes (tokens only)
 *
 * It also writes dev-tools/hallmark-themes/fonts-plan.json (the families,
 * weights and styles every theme uses) for dev-tools/build-fonts.mjs, and
 * dev-tools/hallmark-themes/conversion.json (what each theme kept, lost or
 * had adjusted for contrast).
 *
 * Usage (dev only, never deployed):
 *   php dev-tools/build-hallmark-themes.php            # plan + themes
 *   php dev-tools/build-hallmark-themes.php --plan     # fonts plan only
 *
 * Re-run after changing a mapping, then render the previews with
 * `node dev-tools/theme-previews.mjs`. Colours are checked with the same
 * WCAG maths as the Design screen (src/lib/design.php).
 */

const BASE = __DIR__ . '/..';
const SRC = __DIR__ . '/hallmark-themes';
require BASE . '/src/lib/design.php';

/** Hallmark families that are not in the Google Fonts repository (Fontshare), and the
 *  Google Fonts family set in their place. Only fonts from github.com/google/fonts ship. */
const FONT_SUBSTITUTES = [
    'Switzer' => 'Hanken Grotesk',
    'Sentient' => 'Newsreader',
    'Ranade' => 'Figtree',
    'General Sans' => 'Albert Sans',
    'Gambarino' => 'Young Serif',
    'Chillax' => 'Nunito',
    'Cabinet Grotesk' => 'Bricolage Grotesque',
    'Boska' => 'Fraunces',
];

/** Families Gather already offered on the Design screen (kept, now from the same source). */
const CURATED_FAMILIES = ['Bricolage Grotesque', 'Instrument Sans', 'Newsreader', 'Inter', 'Manrope', 'Nunito', 'Source Serif 4', 'Lora', 'Fraunces', 'Playfair Display'];

const GENRE_LABELS = ['editorial' => 'Editorial', 'modern-minimal' => 'Modern minimal', 'atmospheric' => 'Atmospheric', 'playful' => 'Playful'];

// ---------------------------------------------------------------------------------
// Parsing

/** @return array<string,mixed> */
function hm_parse(string $file): array
{
    $src = (string) file_get_contents($file);
    if (!preg_match('/^---\n(.*?)\n---\n/s', $src, $m)) {
        throw new RuntimeException("$file: no header");
    }
    $header = [];
    foreach (explode("\n", $m[1]) as $line) {
        if (preg_match('/^([a-z]+):\s*(.*)$/', $line, $h)) {
            $header[$h[1]] = trim($h[2]);
        }
    }
    $body = substr($src, strlen($m[0]));
    $sections = [];
    foreach (preg_split('/^## /m', $body) ?: [] as $chunk) {
        $nl = strpos($chunk, "\n");
        if ($nl === false) {
            continue;
        }
        $sections[trim(substr($chunk, 0, $nl))] = substr($chunk, $nl + 1);
    }
    if (!preg_match('/```css\n:root \{(.*?)\n\}\n```/s', $sections['Tokens'] ?? '', $t)) {
        throw new RuntimeException("$file: no token block");
    }
    $tokens = [];
    foreach (preg_split('/;(?![^()]*\))(?=(?:[^"]*"[^"]*")*[^"]*$)/', $t[1]) ?: [] as $decl) {
        if (preg_match('/^\s*(--[a-z0-9-]+)\s*:\s*(.+?)\s*$/s', $decl, $d)) {
            $tokens[$d[1]] = preg_replace('/\s+/', ' ', $d[2]);
        }
    }
    $links = [];
    if (preg_match_all('/<link href="([^"]+)"/', $sections['Build hint'] ?? '', $lm)) {
        $links = $lm[1];
    }
    return ['file' => basename($file), 'header' => $header, 'sections' => $sections, 'tokens' => $tokens, 'links' => $links];
}

/** OKLCH (L 0..1, C, H degrees) to linear-free sRGB 0..1 (unclamped). */
function oklch_to_srgb(float $L, float $C, float $H): array
{
    $h = deg2rad($H);
    $a = $C * cos($h);
    $b = $C * sin($h);
    $l = ($L + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($L - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($L - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
    $lin = [
        4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
    return array_map(static fn (float $c): float => $c <= 0.0031308 ? 12.92 * $c : 1.055 * (abs($c) ** (1 / 2.4)) * ($c < 0 ? -1 : 1) - 0.055, $lin);
}

/** OKLCH to hex; out-of-gamut colours lose chroma (hue and lightness kept). */
function oklch_hex(float $L, float $C, float $H): string
{
    $inGamut = static fn (array $rgb): bool => min($rgb) >= -0.0005 && max($rgb) <= 1.0005;
    $rgb = oklch_to_srgb($L, $C, $H);
    if (!$inGamut($rgb)) {
        [$lo, $hi] = [0.0, $C];
        for ($i = 0; $i < 24; $i++) {
            $mid = ($lo + $hi) / 2;
            $inGamut(oklch_to_srgb($L, $mid, $H)) ? $lo = $mid : $hi = $mid;
        }
        $rgb = oklch_to_srgb($L, $lo, $H);
    }
    return rgb_to_hex(array_map(static fn (float $c): float => max(0, min(1, $c)) * 255, $rgb));
}

/** @return array{0:float,1:float,2:float}|null [L 0..1, C, H] */
function parse_oklch(string $v): ?array
{
    if (preg_match('/^oklch\(\s*([\d.]+)%\s+([\d.]+)\s+([\d.]+)\s*\)$/', trim($v), $m)) {
        return [(float) $m[1] / 100, (float) $m[2], (float) $m[3]];
    }
    return null;
}

/** Resolve a token value to hex (oklch literal or var(--color-x)). */
function token_hex(array $tokens, string $name, int $depth = 0): ?string
{
    $v = $tokens[$name] ?? null;
    if ($v === null || $depth > 4) {
        return null;
    }
    if (($o = parse_oklch($v)) !== null) {
        return oklch_hex(...$o);
    }
    if (preg_match('/^var\((--[a-z0-9-]+)\)$/', trim($v), $m)) {
        return token_hex($tokens, $m[1], $depth + 1);
    }
    return null;
}

/** First family name in a font stack value. */
function stack_family(?string $stack): ?string
{
    if ($stack === null || !preg_match('/^\s*"([^"]+)"/', $stack, $m)) {
        return null;
    }
    return $m[1];
}

/** A font token's stack, following var(--font-x) references. */
function token_stack(array $tokens, string $name, int $depth = 0): ?string
{
    $v = $tokens[$name] ?? null;
    if ($v !== null && $depth < 4 && preg_match('/^var\((--font-[a-z0-9-]+)\)/', trim($v), $m)) {
        return token_stack($tokens, $m[1], $depth + 1);
    }
    return $v;
}

function font_key(string $family): string
{
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($family)), '-');
}

function real_family(string $family): string
{
    return FONT_SUBSTITUTES[$family] ?? $family;
}

/**
 * Parse a Google Fonts css2 (or Fontshare) URL into family => [normal => weights[], italic => weights[]].
 * @return array<string, array{normal: list<int>, italic: list<int>}>
 */
function parse_font_link(string $url): array
{
    $out = [];
    $q = (string) parse_url(html_entity_decode($url), PHP_URL_QUERY);
    if (str_contains($url, 'fontshare.com')) {
        foreach (explode('&', $q) as $part) {
            if (preg_match('/^f\[\]=([a-z-]+)@([\d,]+)/', urldecode($part), $m)) {
                $name = ucwords(str_replace('-', ' ', $m[1]));
                $out[$name] = ['normal' => array_map('intval', explode(',', $m[2])), 'italic' => []];
            }
        }
        return $out;
    }
    foreach (explode('&', $q) as $part) {
        if (!str_starts_with($part, 'family=')) {
            continue;
        }
        $spec = urldecode(str_replace('+', ' ', substr($part, 7)));
        [$name, $axes] = array_pad(explode(':', $spec, 2), 2, '');
        $entry = ['normal' => [], 'italic' => []];
        if ($axes === '') {
            $entry['normal'] = [400];
        } else {
            [$names, $values] = explode('@', $axes, 2);
            $names = explode(',', $names);
            foreach (explode(';', $values) as $tuple) {
                $vals = array_combine($names, array_pad(explode(',', $tuple), count($names), ''));
                $ital = ($vals['ital'] ?? '0') === '1';
                $w = $vals['wght'] ?? '400';
                $ws = str_contains($w, '..') ? array_map('intval', explode('..', $w)) : [(int) $w];
                foreach ($ws as $wv) {
                    $entry[$ital ? 'italic' : 'normal'][] = $wv;
                }
            }
            if ($entry['normal'] === [] && $entry['italic'] !== []) {
                $entry['normal'] = [400];
            }
        }
        $out[$name] = $entry;
    }
    return $out;
}

/** "Display" bullet of the Type section (or the first bullet). */
function display_bullet(array $theme): string
{
    $type = $theme['sections']['Type'] ?? '';
    foreach (explode("\n", $type) as $line) {
        if (preg_match('/^- \*\*(Display|Every glyph)/', $line)) {
            return $line;
        }
    }
    return '';
}

function body_bullet(array $theme): string
{
    foreach (explode("\n", $theme['sections']['Type'] ?? '') as $line) {
        if (preg_match('/^- \*\*(Body|Heads and body|Text|Prose)/', $line)) {
            return $line;
        }
    }
    return '';
}

// ---------------------------------------------------------------------------------
// Fonts plan

/** @param list<array> $themes */
function fonts_plan(array $themes): array
{
    $plan = [];
    $add = static function (string $family, array $normal, array $italic, string $role, string $theme) use (&$plan): void {
        $family = real_family($family);
        $plan[$family] ??= ['family' => $family, 'key' => font_key($family), 'normal' => [], 'italic' => [], 'roles' => [], 'themes' => []];
        $plan[$family]['normal'] = array_values(array_unique(array_merge($plan[$family]['normal'], $normal)));
        $plan[$family]['italic'] = array_values(array_unique(array_merge($plan[$family]['italic'], $italic)));
        $plan[$family]['roles'][$role] = true;
        if ($theme !== '') {
            $plan[$family]['themes'][$theme] = true;
        }
    };
    foreach ($themes as $t) {
        $linked = [];
        foreach ($t['links'] as $url) {
            $linked += parse_font_link($url);
        }
        foreach (['display' => '--font-display', 'body' => '--font-body', 'outlier' => '--font-outlier'] as $role => $tok) {
            $fam = stack_family(token_stack($t['tokens'], $tok));
            if ($fam === null) {
                continue;
            }
            $w = $linked[$fam] ?? ['normal' => [(int) ($t['tokens']['--display-weight'] ?? 400)], 'italic' => []];
            $normal = $w['normal'];
            if ($role === 'display') {
                $normal[] = (int) ($t['tokens']['--display-weight'] ?? 400);
            }
            if ($role === 'body') {
                // Gather's body text needs regular, and bold for <strong>, buttons and labels.
                $normal = array_merge($normal, [400, 700]);
            }
            $add($fam, $normal, $w['italic'], $role, $t['header']['slug']);
        }
    }
    foreach (CURATED_FAMILIES as $fam) {
        $add($fam, [400, 700], $fam === 'Newsreader' ? [400] : [], 'curated', '');
    }
    ksort($plan);
    foreach ($plan as &$p) {
        sort($p['normal']);
        sort($p['italic']);
        $p['roles'] = array_keys($p['roles']);
        $p['themes'] = array_keys($p['themes']);
    }
    return array_values($plan);
}

// ---------------------------------------------------------------------------------
// Colour helpers (sRGB hex)

function lum(string $hex): float
{
    return relative_luminance($hex);
}

function is_dark(string $hex): bool
{
    return lum($hex) < 0.18;
}

/** Move $fg away from $bg (darker on light grounds, lighter on dark ones) until it reaches $target. */
function push_contrast(string $fg, string $bg, float $target): string
{
    $towards = is_dark($bg) ? '#ffffff' : '#000000';
    $c = $fg;
    for ($i = 0; $i < 40 && contrast_ratio($c, $bg) < $target; $i++) {
        $c = color_mix($c, $towards, 0.06);
    }
    return $c;
}

/** Adjust $fg in OKLCH lightness only (hue and chroma kept) until it reaches $target on every ground. */
function oklch_fit(array $lch, array $grounds, float $target): array
{
    [$L, $C, $H] = $lch;
    $dark = is_dark($grounds[0]);
    $ok = static function (float $L) use ($C, $H, $grounds, $target): bool {
        foreach ($grounds as $g) {
            if (contrast_ratio(oklch_hex($L, $C, $H), $g) < $target) {
                return false;
            }
        }
        return true;
    };
    $start = $L;
    for ($i = 0; $i < 100 && !$ok($L); $i++) {
        $L += $dark ? 0.005 : -0.005;
        if ($L <= 0.02 || $L >= 0.99) {
            break;
        }
    }
    return [$L, $C, $H, round(($L - $start) * 100, 1)];
}

function rgb_triplet(string $hex): string
{
    return implode(' ', hex_to_rgb($hex));
}

// ---------------------------------------------------------------------------------
// Theme conversion

/** @return array{json: array, tokens: string, overrides: string, notes: array} */
/** One line for the gallery card: the first clause of the material, two when the first is very short. */
function material_summary(string $material): string
{
    $parts = array_map('trim', explode(',', strtr($material, FONT_SUBSTITUTES)));
    $line = $parts[0];
    if (mb_strlen($line) < 28 && isset($parts[1])) {
        $line .= ', ' . $parts[1];
    }
    return ucfirst($line);
}

function convert_theme(array $t, array $fontKeys): array
{
    $h = $t['header'];
    $tok = $t['tokens'];
    $slug = $h['slug'];
    $notes = ['adjusted' => [], 'kept' => [], 'lost' => []];
    $lch = static fn (string $n): ?array => isset($tok[$n]) ? parse_oklch($tok[$n]) : null;
    $hex = static fn (string $n): ?string => token_hex($tok, $n);

    $paper = $hex('--color-paper');
    $paper2 = $hex('--color-paper-2') ?? $paper;
    $paper3 = $hex('--color-paper-3') ?? $paper2;
    $ink = $hex('--color-ink');
    $ink2 = $hex('--color-ink-2') ?? $ink;
    $rule = $hex('--color-rule');
    $dark = is_dark($paper);

    // Text inks: AA on every paper step they can sit on.
    $fitText = static function (string $name, string $fallback, float $target) use ($lch, $paper, $paper2, &$notes): string {
        $o = $lch($name);
        if ($o === null) {
            return push_contrast($fallback, $paper, $target);
        }
        [$L, $C, $H, $delta] = oklch_fit($o, [$paper, $paper2], $target);
        if ($delta != 0.0) {
            $notes['adjusted'][] = sprintf('%s lightness %+.1f (to %.1f%%) for %.1f:1 on the papers', substr($name, 2), $delta, $L * 100, $target);
        }
        return oklch_hex($L, $C, $H);
    };
    $ink = $fitText('--color-ink', $ink, 4.5);
    $ink2 = $fitText('--color-ink-2', $ink2, 4.5);
    $muted = $fitText('--color-muted', $ink2, 4.5);

    // Accent: Gather sets links in it on the paper (AA) and fills controls with it
    // under a near-black or near-white ink (AA). Find the smallest lightness move
    // (hue and chroma kept) that satisfies both.
    $accLch = $lch('--color-accent');
    $accentOk = static fn (string $c): bool => contrast_ratio($c, $paper) >= 4.5 && contrast_ratio(best_ink($c, '#111111', '#fcfcf8'), $c) >= 4.5;
    $fit = null;
    for ($step = 0; $step <= 120 && $fit === null; $step++) {
        foreach ($step === 0 ? [0] : [-$step, $step] as $s) {
            $L = $accLch[0] + $s * 0.005;
            if ($L > 0.02 && $L < 0.99 && $accentOk(oklch_hex($L, $accLch[1], $accLch[2]))) {
                $fit = $L;
                break;
            }
        }
    }
    $fit ??= $accLch[0];
    $accentOrig = oklch_hex(...$accLch);
    // A big move would change the material: keep the theme's accent as the fill it is
    // (under its own ink) and set links and accent text in a deeper colour.
    $themeInk = $hex('--color-accent-ink');
    $fillOnly = abs($fit - $accLch[0]) > 0.08 && $themeInk !== null && contrast_ratio($themeInk, $accentOrig) >= 4.5;
    if ($fillOnly) {
        // The theme's accent is a fill that is never type (a fluorescent, a pale wash):
        // it stays as the highlight fill; links and Gather's accent take the deeper
        // accent token, or the ink.
        $deep = null;
        foreach (['--color-accent-2', '--color-accent-deep', '--color-accent-text'] as $n) {
            $c = $hex($n);
            if ($c !== null && $accentOk($c)) {
                $deep = $c;
                break;
            }
        }
        $accent = $deep ?? (abs($fit - $accLch[0]) <= 0.25 ? oklch_hex($fit, $accLch[1], $accLch[2]) : $ink);
        $notes['adjusted'][] = sprintf('accent %s kept as the fill of the primary control under its own ink; links and accent text in %s (%s)', $accentOrig, $deep !== null ? 'the deeper accent token' : ($accent === $ink ? 'the ink' : sprintf('the accent at lightness %.1f%%', $fit * 100)), $accent);
        $highlight = $accentOrig;
    } else {
        $accent = oklch_hex($fit, $accLch[1], $accLch[2]);
        if (abs($fit - $accLch[0]) > 0.001) {
            $notes['adjusted'][] = sprintf('accent lightness %+.1f (%.1f%% to %.1f%%) for 4.5:1 as link text on the paper and under its ink', ($fit - $accLch[0]) * 100, $accLch[0] * 100, $fit * 100);
        }
        $highlight = $accent;
    }
    $accentInk = $hex('--color-accent-ink') ?? best_ink($highlight, '#111111', '#fcfcf8');
    if (contrast_ratio($accentInk, $highlight) < 4.5) {
        $alt = best_ink($highlight, '#111111', '#fcfcf8');
        $notes['adjusted'][] = 'accent-ink replaced by ' . ($alt === '#111111' ? 'near-black' : 'near-white') . ' for 4.5:1 on the accent';
        $accentInk = $alt;
    }
    $accent2 = $hex('--color-accent-2');
    $accentStrong = ($accent2 !== null && contrast_ratio($accentInk, $accent2) >= 4.5 && hue_close($accLch, $lch('--color-accent-2')))
        ? $accent2 : color_mix($highlight, $dark ? '#ffffff' : '#000000', 0.16);
    // The hover fill must keep its ink readable: step away from the ink instead when it would not.
    if (contrast_ratio($accentInk, $accentStrong) < 4.5) {
        $accentStrong = push_contrast(color_mix($highlight, lum($accentInk) < 0.2 ? '#ffffff' : '#000000', 0.12), $accentInk, 4.5);
    }

    // Brand: Gather's default control, brand bands and (deepened) the footer. On a
    // light paper the ink, the material's darkest colour; on a dark paper the accent
    // (Hallmark's dark materials fill their controls and their one field with it),
    // else the light ink. The first candidate whose Design-screen contrast checks all
    // pass wins.
    $candidates = $dark ? [$accent, $ink, color_mix($ink, '#ffffff', 0.5)] : [$ink, push_contrast($ink, '#ffffff', 15)];
    $brand = $candidates[0];
    foreach ($candidates as $i => $cand) {
        $report = design_contrast_report(['brand' => $cand, 'accent' => $accent, 'surface' => $paper, 'heading_font' => 'system-sans', 'body_font' => 'system-sans', 'radius' => 'soft', 'button' => 'pill']);
        if (!array_filter($report, static fn (array $r): bool => !$r['ok'])) {
            $brand = $cand;
            if ($i > 0) {
                $notes['adjusted'][] = 'brand (controls and bands) set to candidate ' . ($i + 1) . ' (' . $cand . ') for the footer contrast checks';
            }
            break;
        }
    }
    $brandInk = best_ink($brand, '#111111', '#fcfcf8');
    // Light ink over photographs and dark bands, tinted toward the paper.
    $light = $dark ? $ink : (lum($paper) > 0.8 ? $paper : color_mix($paper, '#ffffff', 0.75));
    // Dark band: the ink on a light paper (one ink band), a deeper paper on a dark one.
    $band = $dark ? color_mix($paper, '#000000', 0.3) : (lum($ink) < 0.03 ? $ink : push_contrast($ink, '#ffffff', 15));
    $scrim = $dark ? color_mix($paper, '#000000', 0.6) : color_mix($band, '#000000', 0.4);
    $bandAccent = push_contrast($accent, $band, 4.5);
    $line = $rule ?? color_mix($paper, $ink, 0.18);
    // A field edge reads at 3:1 on the paper and on the second surface (hover fill, panels).
    $inputBorder = push_contrast(push_contrast(color_mix($line, $ink, 0.35), $paper, 3.0), $paper2, 3.0);

    // Status colours, readable on the paper and on their soft fills.
    $status = [];
    foreach (['success' => ['#17663a', '#6fd19a'], 'warn' => ['#8a5a00', '#f0c060'], 'danger' => ['#b42318', '#ff8a7a']] as $k => [$l, $d]) {
        $c = $dark ? $d : $l;
        $soft = color_mix($c, $paper, $dark ? 0.82 : 0.88);
        $c = push_contrast(push_contrast($c, $soft, 4.5), $paper, 4.5);
        $status[$k] = [$c, $soft];
    }

    // Type
    $display = display_bullet($t);
    $bodyLine = body_bullet($t);
    $weight = (int) ($tok['--display-weight'] ?? 600);
    $tracking = trim($tok['--tracking-display'] ?? '-0.02em');
    if ($tracking === '0') {
        $tracking = '0em';
    }
    $leading = preg_match('/line-height ([01]\.\d+)/', $display, $lm) ? $lm[1] : '1.05';
    $heroLeading = preg_match('/(?:tightens to|hero[^;.]*?) ?(-?0\.\d+em)? at line-height (0\.\d+)/', $display, $hm) ? $hm[2] : (preg_match('/line-height (0\.\d+) at hero/', $display, $hm2) ? $hm2[1] : $leading);
    $heroTracking = preg_match('/tightens to (-0\.\d+em)/', $display, $tm) ? $tm[1] : $tracking;
    // "line-height 1.55" (not the size: "at 1.0625rem"); running text never below 1.4.
    $bodyLeading = preg_match('/line-height (1\.\d+)/', $bodyLine, $bm) && (float) $bm[1] >= 1.4 ? $bm[1] : '1.6';
    $case = null;
    if (preg_match('/\b(uppercase|capitals|caps only|all caps)\b/i', $display) && !preg_match('/sentence case|h3 in sentence/i', $display)) {
        $case = 'uppercase';
    } elseif (preg_match('/\blowercase\b/i', $display)) {
        $case = 'lowercase';
    }
    $variation = [];
    if (preg_match_all('/"(wdth|opsz|SHRP|SOFT|WONK|CRSV)" (\d+)/', $display, $vm, PREG_SET_ORDER)) {
        foreach ($vm as $v) {
            $variation[$v[1]] = $v[2];
        }
    }
    if (isset($tok['--display-stretch'])) {
        $notes['kept'][] = 'wide display stretch';
    }

    $fam = static fn (string $tokName): ?string => ($f = stack_family(token_stack($tok, $tokName))) !== null ? real_family($f) : null;
    $displayFam = $fam('--font-display');
    $bodyFam = $fam('--font-body');
    $bodyFam ??= $displayFam; // a theme set in one face (terminal) points its body at the display token
    $outlierFam = $fam('--font-outlier');
    foreach (['--font-display', '--font-body', '--font-outlier'] as $n) {
        $orig = stack_family($tok[$n] ?? null);
        if ($orig !== null && isset(FONT_SUBSTITUTES[$orig])) {
            $notes['lost'][] = "$orig (not in the Google Fonts repository) set in " . FONT_SUBSTITUTES[$orig];
        }
    }

    // Shape
    $radiusCard = (float) preg_replace('/[^\d.]/', '', $tok['--radius-card'] ?? '8');
    $pillRaw = trim($tok['--radius-pill'] ?? '999px');
    $pill = (float) preg_replace('/[^\d.]/', '', $pillRaw);
    $radius = match (true) {
        $radiusCard <= 0 => 'none',
        $radiusCard <= 4 => 'sharp',
        $radiusCard <= 10 => 'soft',
        $radiusCard <= 18 => 'rounded',
        default => 'round',
    };
    $scale = design_radius_scales()[$radius]['values'];
    $button = $pill >= 100 ? 'pill' : (abs($pill - $scale[1]) < abs($pill - $scale[0]) ? 'rounded' : 'square');

    // Shadow: none, or the theme's card shadow with its colours resolved.
    $shadowRaw = trim($tok['--shadow-card'] ?? 'none');
    $shadow = $shadowRaw === 'none' || $shadowRaw === '' ? 'none' : resolve_shadow($shadowRaw, $tok);
    $hardShadow = $shadow !== 'none' && preg_match('/^\S+ \S+ 0(px)? /', $shadow);

    $photo = trim($h['photo'] ?? 'natural');
    [$filter, $photoNote] = photo_filter($photo);
    if ($photoNote !== '') {
        $notes['lost'][] = $photoNote;
    }

    $surfaces = $t['sections']['Surfaces'] ?? '';
    $controls = $t['sections']['Controls'] ?? '';
    $motion = $t['sections']['Motion'] ?? '';
    if (preg_match('/texture\.md|grain|halftone|scanline|screen \(/i', $surfaces)) {
        $notes['lost'][] = 'texture layer (grain, halftone or screen) not drawn';
    }
    $still = (bool) preg_match('/^(Nothing moves|No motion|Almost nothing moves|Still)/i', trim($motion)) || preg_match('/no reveal/i', $motion);

    $design = [
        'brand' => $brand,
        'accent' => $accent,
        'surface' => $paper,
        'heading_font' => $fontKeys[$displayFam] ?? 'system-sans',
        'body_font' => $fontKeys[$bodyFam] ?? 'system-sans',
        'radius' => $radius,
        'button' => $button,
    ];
    if ($outlierFam !== null && isset($fontKeys[$outlierFam])) {
        $design['outlier_font'] = $fontKeys[$outlierFam];
    }

    $json = [
        'name' => $h['name'],
        // The material line names the faces Gather actually ships (Fontshare faces are substituted).
        'description' => ucfirst(strtr($h['material'], FONT_SUBSTITUTES)),
        'summary' => material_summary($h['material']),
        'source' => 'hallmark',
        'genre' => $h['genre'],
        'keywords' => array_values(array_filter(array_map('trim', explode(',', $h['keywords'])))),
        'heading_weight' => $weight,
        'paper' => $dark ? 'dark' : (lum($paper) > 0.7 ? 'light' : 'mid'),
        'swatches' => [$paper, $ink, $highlight, $paper3],
        'design' => $design,
        // Addendum F: the theme's own layout (header, footer, hero posture, motion, composition preferences).
        'layout' => theme_layout($slug, (string) $h['genre'], $motion, $still),
    ];

    // tokens.css
    $L = [];
    $L[] = '/* Hallmark · ' . $h['name'] . ' (MIT, see dev-tools/hallmark-themes/LICENSE), converted by';
    $L[] = '   dev-tools/build-hallmark-themes.php. Generated: edit the script, not this file. */';
    $L[] = ':root {';
    $set = static function (string $k, string $v) use (&$L): void {
        $L[] = "  $k: $v;";
    };
    $set('--c-brand', $brand);
    $set('--c-accent', $accent);
    $set('--c-highlight', $highlight);
    $set('--c-highlight-strong', $accentStrong);
    $set('--c-highlight-ink', $accentInk);
    $set('--c-ink', $ink);
    $set('--c-ink-soft', $ink2);
    $set('--c-muted', $muted);
    $set('--c-surface', $paper);
    $set('--c-surface-2', $paper2);
    $set('--c-surface-3', $paper3);
    $set('--c-line', $line);
    $set('--c-input-border', $inputBorder);
    $set('--c-field-edge', $inputBorder);
    $set('--c-header-bg', 'color-mix(in srgb, var(--c-surface) 94%, transparent)');
    foreach ($status as $k => [$c, $soft]) {
        $set("--c-$k", $c);
        $set("--c-$k-soft", $soft);
    }
    $set('--c-dark', $band);
    $set('--c-dark-2', color_mix($band, $light, 0.1));
    $set('--c-dark-accent-text', $bandAccent);
    $set('--c-glow', $accent);
    $set('--c-light', $light);
    $set('--light-rgb', rgb_triplet($light));
    $set('--scrim-rgb', rgb_triplet($scrim));
    $set('--glass-dark-solid', color_mix($band, $light, 0.08));
    if ($dark) {
        // On a dark paper the ink is light, so the "light glass" (floating chips, the scrolled header) is the paper itself.
        $set('--glass-light', 'color-mix(in srgb, var(--c-surface) 82%, transparent)');
        $set('--glass-light-solid', $paper2);
        $set('--glass-light-line', 'rgb(var(--light-rgb) / 0.16)');
    }
    $set('--shadow-rgb', rgb_triplet($dark ? color_mix($paper, '#000000', 0.7) : $ink));
    $set('--heading-weight', (string) $weight);
    $set('--heading-tracking', $tracking);
    $set('--heading-leading', $leading);
    $set('--display-weight', (string) $weight);
    $set('--display-tracking', $heroTracking);
    $set('--display-leading', $heroLeading);
    $set('--body-leading', $bodyLeading);
    $set('--hairline', $line);
    $set('--rule-bar', ($tok['--rule-bar'] ?? '2px'));
    $set('--c-rule-strong', $hex('--color-rule-2') ?? $ink);
    if ($outlierFam !== null) {
        $set('--font-outlier', 'var(--font-outlier-face, var(--font-body))');
    }
    $set('--photo-filter', $filter);
    if ($shadow === 'none') {
        foreach (['--shadow-1', '--shadow-2', '--shadow-3'] as $s) {
            $set($s, 'none');
        }
        $set('--shadow-4', '0 12px 32px -16px rgb(var(--shadow-rgb) / 0.3)');
    } else {
        $set('--shadow-2', $shadow);
        $set('--shadow-3', $shadow);
        if ($hardShadow) {
            $set('--shadow-1', 'none');
            $set('--shadow-4', $shadow);
        }
    }
    if ($dark) {
        $set('color-scheme', 'dark');
    }
    $L[] = '}';
    $tokensCss = implode("\n", $L) . "\n";

    // overrides.css: the material on Gather's classes. Tokens only.
    $O = [];
    $O[] = '/* Hallmark · ' . $h['name'] . ': ' . $h['material'] . '.';
    $O[] = '   Generated by dev-tools/build-hallmark-themes.php from the theme\'s Type,';
    $O[] = '   Surfaces, Controls, Motion and photo lines; Gather\'s layouts stay. */';
    $heads = '.hero-title, .page-hero h1, .article-head h1, .blk-head h2, .prose h2, h1, h2, h3';
    $O[] = ":where($heads) { font-weight: var(--heading-weight); letter-spacing: var(--heading-tracking); line-height: var(--heading-leading); }";
    $O[] = '.hero-title, .page-hero h1 { letter-spacing: var(--display-tracking); line-height: var(--display-leading); }';
    if ($case !== null) {
        $O[] = ":is(.hero-title, .page-hero h1, .article-head h1, .blk-head h2, .wordmark) { text-transform: $case; }";
        $notes['kept'][] = "$case display heads";
    }
    if ($variation) {
        $parts = [];
        foreach ($variation as $axis => $val) {
            $parts[] = '"' . $axis . '" ' . $val;
        }
        $O[] = ':is(h1, h2, .hero-title) { font-variation-settings: ' . implode(', ', $parts) . '; }';
        $notes['kept'][] = 'display axes ' . implode(', ', array_keys($variation));
    }
    if ($outlierFam !== null) {
        $O[] = ':is(.stat-value, .metric-value, .tier-price, .date-badge, .date-tile, .countdown, .step-badge, .tabular, code, kbd) { font-family: var(--font-outlier); font-variant-numeric: tabular-nums; }';
        $notes['kept'][] = 'outlier face ' . $outlierFam . ' on figures, dates and prices';
    }
    $O[] = 'body { line-height: var(--body-leading); }';
    // Surfaces
    if ($shadow === 'none') {
        $O[] = ':is(.card, .feature, .tier, .dir-item, .faq, .event-row, .file-row, .form-card, .auth-card) { box-shadow: none; border: 1px solid var(--c-line); }';
        $O[] = ':is(.card, .feature, .tier, .dir-item, .event-row, .person-card, .album-tile, .point):is(:hover, :focus-within) { transform: none; box-shadow: none; border-color: var(--c-rule-strong); }';
        $notes['kept'][] = 'flat surfaces: rules instead of shadows';
    } elseif ($hardShadow) {
        $O[] = ':is(.card, .feature, .tier, .dir-item, .faq) { box-shadow: var(--shadow-2); border: var(--rule-bar) solid var(--c-ink); }';
        $O[] = ':is(.card, .feature, .tier, .dir-item):is(:hover, :focus-within) { transform: translate(-2px, -2px); }';
        $notes['kept'][] = 'hard offset shadows on cards';
    }
    if (preg_match('/rule-bar|firm line|heavy rule|2px (ink )?rule/i', $surfaces)) {
        $O[] = '.blk-head { border-bottom: var(--rule-bar) solid var(--c-rule-strong); padding-bottom: var(--s-4); }';
        $notes['kept'][] = 'firm rule under section heads';
    }
    if ($radius === 'none') {
        $O[] = ':is(.card, .feature, .tier, .dir-item, .faq, .person-card, .sc-card, .ab-media, .sm-media, .cta-band, .album-tile, .hero-media, .split-media, .article-cover, .profile-photo, .form-card, .auth-card, .icon-tile, .date-badge) { border-radius: 0; }';
    }
    // Controls
    if ($fillOnly || preg_match('/accent-ink` on `--color-accent`|accent[- ]filled|filled (in|with) the accent|accent fill/i', $controls)) {
        $O[] = '.btn:not(.ghost, .light, .glass, .on-dark) { --btn-bg: var(--c-highlight); --btn-ink: var(--c-highlight-ink); }';
        $notes['kept'][] = 'accent-filled primary control';
    }
    if (preg_match('/hairline-outlined|outlined control|outline control/i', $controls)) {
        $O[] = '.btn.ghost { --btn-line: var(--c-ink); }';
    }
    if (preg_match('/underline/i', $controls)) {
        $O[] = '.prose a, .rich a { color: var(--c-ink); text-decoration-color: var(--c-accent); text-underline-offset: 0.15em; }';
        $O[] = '.prose a:hover, .rich a:hover { text-decoration-thickness: 2px; }';
    }
    if (preg_match('/inputs? (are )?square|square inputs?|inputs square/i', $controls)) {
        $O[] = ':is(input:not([type=checkbox], [type=radio]), select, textarea) { border-radius: 0; }';
    }
    $O[] = 'main img[srcset]:not(.blk-logos img, .avatar-stack img) { filter: var(--photo-filter); }';
    if ($still) {
        // Addendum F: only under the classic motion; a chosen motion preset (html[data-motion]) decides otherwise.
        $O[] = '.js.reveal-ready:not([data-motion]) [data-reveal] { opacity: 1; transform: none; transition: none; }';
        $notes['kept'][] = 'still pages: no scroll reveal or hover lift';
    }
    if ($dark) {
        $O[] = '.site-header.is-scrolled { background: var(--c-surface-2); }';
    }
    $overrides = implode("\n", $O) . "\n";

    // What Gather does not draw
    if (preg_match('/split|RGB|halftone|registration|misregist/i', $display . $surfaces)) {
        $notes['lost'][] = 'print or screen effects on display type';
    }
    return ['json' => $json, 'tokens' => $tokensCss, 'overrides' => $overrides, 'notes' => $notes];
}

/**
 * Addendum F: a layout that suits the theme. The genre sets the pools (editorial
 * themes lean to mastheads, colophons, corridors and rows; atmospheric ones to
 * banners, posters and showcases; playful ones to slabs, statements and bentos;
 * modern-minimal ones to edge bars, settled heroes and splits); a hash of the
 * theme's name picks within them, so two themes of one genre rarely share all
 * four. Motion follows the theme's Motion line (still, one reveal, or alive).
 */
function theme_layout(string $slug, string $genre, string $motionLine, bool $still): array
{
    $pools = [
        'editorial' => [['masthead', 'edge', 'banner', 'search'], ['colophon', 'mast', 'letter', 'statement'], ['corridor', 'index', 'ledge', 'settled'],
            ['rows', 'index', 'table', 'statement', 'split', 'showcase', 'schedule', 'figures', 'steps', 'grid', 'form', 'band', 'rail', 'bento', 'pinned', 'offer']],
        'modern-minimal' => [['edge', 'pill', 'search', 'rail', 'slab'], ['columns', 'statement', 'colophon'], ['settled', 'banner', 'counter', 'stage'],
            ['split', 'grid', 'rows', 'table', 'figures', 'steps', 'band', 'form', 'index', 'schedule', 'showcase', 'bento', 'statement', 'rail', 'pinned', 'offer']],
        'atmospheric' => [['banner', 'pill', 'masthead', 'slab'], ['mast', 'statement', 'letter'], ['poster', 'ledge', 'banner', 'stage'],
            ['showcase', 'pinned', 'rail', 'statement', 'split', 'schedule', 'index', 'rows', 'band', 'bento', 'grid', 'figures', 'steps', 'form', 'table', 'offer']],
        'playful' => [['slab', 'pill', 'edge', 'masthead'], ['statement', 'mast', 'columns'], ['stage', 'counter', 'poster', 'settled'],
            ['bento', 'grid', 'rail', 'band', 'statement', 'steps', 'figures', 'split', 'offer', 'rows', 'showcase', 'index', 'schedule', 'form', 'table', 'pinned']],
    ];
    [$headers, $footers, $heroes, $prefer] = $pools[$genre] ?? $pools['modern-minimal'];
    $pick = static fn (array $pool, string $salt): string => $pool[crc32($slug . '|' . $salt) % count($pool)];
    // Rotate the three most wanted compositions so themes of one genre differ.
    $r = crc32($slug . '|prefer') % 3;
    $head = array_slice($prefer, 0, 3);
    $prefer = array_merge(array_slice($head, $r), array_slice($head, 0, $r), array_slice($prefer, 3));
    $line = trim($motionLine);
    $motion = match (true) {
        $still || (bool) preg_match('/^(State only|Static|Quiet|Concrete does not move|Printed, so still|The press does not tween|Paper physics|Departure-board|Mostly still|Nothing glides|Still)/i', $line) => 'still',
        (bool) preg_match('/drift|turns slowly|field runs|unfurl|plays on|pins land|rise in|resolves|Water moves|breathing|Sticker physics|spring posture|Guides draw|draws in|in view/i', $line) => 'lively',
        default => 'subtle',
    };
    // Density: editorial and atmospheric themes breathe; playful ones pack tighter.
    $density = match ($genre) { 'editorial', 'atmospheric' => 'airy', 'playful' => 'compact', default => 'standard' };
    return ['header' => $pick($headers, 'header'), 'footer' => $pick($footers, 'footer'), 'hero' => $pick($heroes, 'hero'), 'motion' => $motion, 'density' => $density, 'prefer' => $prefer];
}

function hue_close(?array $a, ?array $b): bool
{
    if ($a === null || $b === null) {
        return false;
    }
    $d = abs(fmod($a[2] - $b[2] + 360, 360));
    return min($d, 360 - $d) < 30;
}

function resolve_shadow(string $raw, array $tok): string
{
    $out = (string) preg_replace_callback('/var\((--color-[a-z0-9-]+)\)/', static fn (array $m): string => token_hex($tok, $m[1]) ?? '#000000', $raw);
    $out = (string) preg_replace_callback('/oklch\(\s*([\d.]+)%\s+([\d.]+)\s+([\d.]+)\s*\/\s*([\d.]+%?)\s*\)/', static function (array $m): string {
        $hx = oklch_hex((float) $m[1] / 100, (float) $m[2], (float) $m[3]);
        $a = str_ends_with($m[4], '%') ? (float) $m[4] / 100 : (float) $m[4];
        return 'rgb(' . rgb_triplet($hx) . ' / ' . $a . ')';
    }, $out);
    $out = (string) preg_replace_callback('/oklch\(\s*([\d.]+)%\s+([\d.]+)\s+([\d.]+)\s*\)/', static fn (array $m): string => oklch_hex((float) $m[1] / 100, (float) $m[2], (float) $m[3]), $out);
    if (preg_match('/var\(|color-mix|oklch/i', $out)) {
        return '0 1px 2px rgb(var(--shadow-rgb) / 0.08), 0 8px 24px -12px rgb(var(--shadow-rgb) / 0.18)';
    }
    return $out;
}

/** Hallmark photo line to a CSS filter (as theme.mjs does); plates for duotone/tint are not drawn. */
function photo_filter(string $spec): array
{
    $treat = ['natural' => [], 'warm' => ['sepia' => 0.28, 'saturate' => 0.94], 'muted' => ['saturate' => 0.65, 'contrast' => 0.97], 'mono' => ['grayscale' => 1, 'contrast' => 1.18]];
    $adjust = ['con' => ['contrast', static fn (int $n): float => 1 + $n / 100], 'sat' => ['saturate', static fn (int $n): float => max(0, 1 + $n / 100)], 'vib' => ['saturate', static fn (int $n): float => 1 + $n / 200], 'exp' => ['brightness', static fn (int $n): float => 1 + $n / 100], 'high' => ['brightness', static fn (int $n): float => 1 + $n / 300], 'shad' => ['brightness', static fn (int $n): float => 1 + $n / 400], 'sepia' => ['sepia', static fn (int $n): float => $n / 100]];
    $f = [];
    $note = '';
    $parts = preg_split('/\s+/', $spec) ?: [];
    for ($i = 0; $i < count($parts); $i++) {
        $p = $parts[$i];
        if (isset($treat[$p])) {
            $f = $treat[$p] + $f;
            foreach ($treat[$p] as $k => $v) {
                $f[$k] = $v;
            }
        } elseif ($p === 'duotone' || $p === 'tint') {
            $f['grayscale'] = 1;
            $f['contrast'] ??= 1.08;
            $note = "photo $p plates (" . implode(' ', array_slice($parts, $i, $p === 'duotone' ? 3 : 2)) . ') drawn as a grey photograph';
            $i += $p === 'duotone' ? 2 : 1;
        } elseif (preg_match('/^([a-z]+)=(-?\d+)$/', $p, $m) && isset($adjust[$m[1]])) {
            [$fn, $calc] = $adjust[$m[1]];
            $v = $calc((int) $m[2]);
            $f[$fn] = $m[1] === 'vib' && isset($f[$fn]) ? $f[$fn] * $v : $v;
        }
    }
    if ($f === []) {
        return ['none', $note];
    }
    $css = [];
    foreach ($f as $k => $v) {
        $css[] = $k . '(' . round($v, 2) . ')';
    }
    return [implode(' ', $css), $note];
}

// ---------------------------------------------------------------------------------
// Main

$files = glob(SRC . '/*.md') ?: [];
$themes = array_map('hm_parse', $files);
if (count($themes) !== 50) {
    fwrite(STDERR, 'expected 50 themes, found ' . count($themes) . "\n");
    exit(1);
}
$plan = fonts_plan($themes);
file_put_contents(SRC . '/fonts-plan.json', json_encode(['substitutes' => FONT_SUBSTITUTES, 'families' => $plan], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo count($plan) . " font families planned\n";
if (in_array('--plan', $argv, true)) {
    exit(0);
}

$fontKeys = [];
foreach ($plan as $p) {
    $fontKeys[$p['family']] = $p['key'];
}
$conversion = [];
foreach ($themes as $t) {
    $slug = $t['header']['slug'];
    if (in_array($slug, ['bold', 'civic', 'heritage', 'harvest', 'monochrome'], true)) {
        throw new RuntimeException("$slug collides with a Gather theme");
    }
    $c = convert_theme($t, $fontKeys);
    $dir = BASE . '/themes/' . $slug;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    file_put_contents($dir . '/theme.json', json_encode($c['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    file_put_contents($dir . '/tokens.css', $c['tokens']);
    file_put_contents($dir . '/overrides.css', $c['overrides']);
    $conversion[$slug] = $c['notes'];
}
file_put_contents(SRC . '/conversion.json', json_encode($conversion, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo count($conversion) . " themes written\n";
