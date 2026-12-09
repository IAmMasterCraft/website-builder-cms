<?php
declare(strict_types=1);

// Logo size (Design screen): a wide or detailed logo can be shown larger in the header.

test('logo size: standard by default, older forms without it still save, unknown sizes are refused', function (): void {
    $base = ['brand' => '#12355b', 'accent' => '#0b7577', 'heading_font' => 'bricolage-grotesque', 'body_font' => 'instrument-sans', 'radius' => 'soft', 'button' => 'pill'];
    [$out, $errors] = design_validate($base);
    same([], $errors, 'a form without the logo field validates');
    same('standard', $out['logo']);
    [$out, $errors] = design_validate($base + ['logo' => 'xlarge']);
    same([], $errors);
    same('xlarge', $out['logo']);
    [, $errors] = design_validate($base + ['logo' => 'huge']);
    ok(isset($errors['logo']), 'an unknown size is refused');
    same('standard', design_effective('civic', [])['logo'], 'themes start at the standard size');
    same('standard', design_effective('civic', ['logo' => 'huge'])['logo'], 'a bad saved value falls back');
});

test('logo size: the header height token follows the setting', function (): void {
    same('44px', design_tokens(design_effective('civic', []))['--logo-h']);
    same('60px', design_tokens(design_effective('civic', ['logo' => 'large']))['--logo-h']);
    same('76px', design_tokens(design_effective('civic', ['logo' => 'xlarge']))['--logo-h']);
    contains('height: var(--logo-h, 44px)', (string) file_get_contents(__DIR__ . '/../public/assets/css/site.css'));
});
