<?php
declare(strict_types=1);

// The narrow-screen menu is position: fixed under the header. Anything that leaves
// a transform (or filter, perspective, contain) on .site-header makes the header
// its containing block, and the open menu shrinks to the header's own height
// (seen on DIRAi: only "About" showed). The load-in must not animate the header's transform.

test('mobile nav: the header load-in animates opacity only, never transform', function (): void {
    $css = (string) file_get_contents(BASE . '/public/assets/css/layout.css');
    ok(preg_match('~\.motion-load \.site-header \{ animation: ([a-z-]+) ~', $css, $m) === 1, 'the header has a load-in');
    $name = $m[1];
    not_contains('.motion-load .site-header { animation: load-rise', $css);
    ok(preg_match('~@keyframes ' . preg_quote($name, '~') . ' \{([^@]*?)\}\s*\}~', $css, $k) === 1, "the $name keyframes exist");
    ok(!str_contains($k[1], 'transform'), "$name moves nothing: " . trim($k[1]));
    contains('opacity', $k[1]);
});

test('mobile nav: no stylesheet puts a transform, filter or perspective on the header itself', function (): void {
    foreach (['site.css', 'layout.css'] as $file) {
        $css = (string) file_get_contents(BASE . '/public/assets/css/' . $file);
        // Rules whose selector ends at the header (not a descendant of it).
        preg_match_all('~([^{}]*\.site-header(?:\.[a-z-]+|:[a-z-]+\([^)]*\))*)\s*\{([^{}]*)\}~', $css, $rules, PREG_SET_ORDER);
        foreach ($rules as [, $sel, $body]) {
            if (preg_match('~(^|;)\s*(transform|filter|perspective|contain|will-change)\s*:\s*(?!none)~', $body) === 1) {
                ok(false, "$file: $sel { $body }");
            }
        }
    }
    ok(true);
});
