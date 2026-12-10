<?php
declare(strict_types=1);

test('design: an owner accent also replaces the theme highlight and glow', function (): void {
    $theme = 'newsprint';
    $d = design_effective($theme, ['accent' => '#18765c']);
    same(true, $d['accent_own']);
    $t = design_tokens($d);
    same('#18765c', $t['--c-highlight']);
    same('#18765c', $t['--c-glow']);
});

test('design: the theme keeps its own highlight when the owner keeps its colours', function (): void {
    $t = design_tokens(design_effective('newsprint', []));
    same(false, isset($t['--c-highlight']));
    same(false, isset($t['--photo-filter']));
});

test('design: a dark owner brand becomes the dark bands; full-colour photos drop the filter', function (): void {
    $t = design_tokens(design_effective('newsprint', ['brand' => '#0e2f24', 'photos' => 'colour']));
    same('#0e2f24', $t['--c-dark']);
    same('none', $t['--photo-filter']);
});

test('design: the photos choice is validated, and missing means the theme look', function (): void {
    $base = ['brand' => '#111111', 'accent' => '#222222', 'heading_font' => array_key_first(design_fonts()), 'body_font' => array_key_first(design_fonts()), 'radius' => array_key_first(design_radius_scales()), 'button' => array_key_first(design_button_styles())];
    [$out, $errors] = design_validate($base);
    same('theme', $out['photos']);
    same(false, isset($errors['photos']));
    [, $errors] = design_validate($base + ['photos' => 'sepia']);
    same(true, isset($errors['photos']));
});
