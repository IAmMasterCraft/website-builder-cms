<?php
declare(strict_types=1);

/*
 * Site packs: one organisation's content (settings, theme, pages, menus,
 * people) kept in its own project, outside Gather, and applied to an empty
 * Gather site from the command line (bin/site-pack). Gather itself only ever
 * ships its own demo content.
 *
 * A pack is a folder with a pack.php that returns
 *     static function (int $adminId, string $packDir): string
 * which builds the site with Gather's own functions (demo_save, builder_make,
 * setting_set, theme_switch, demo_menus ...) and returns a one-line summary.
 * Its other files (images, JSON) are read from $packDir.
 *
 * "Preview" applies the pack the way demo content is applied: every row and
 * setting it creates is recorded, so Settings → Demo content → Remove takes
 * the site back to how it was. Without preview the content is permanent.
 */

const SITE_PACK_KIND = 'pack';

/** The callable a pack folder provides. Throws when the folder is not a pack. */
function site_pack_load(string $dir): callable
{
    $file = rtrim($dir, '/') . '/pack.php';
    if (!is_file($file)) {
        throw new InvalidArgumentException('Not a site pack: ' . $dir . ' has no pack.php.');
    }
    $build = require $file;
    if (!is_callable($build)) {
        throw new InvalidArgumentException('pack.php must return a function (int $adminId, string $packDir): string.');
    }
    return $build;
}

/**
 * Apply a pack. Refuses a site that already has content or demo content,
 * unless $requireEmpty is false (tests only).
 */
function site_pack_apply(string $dir, int $adminId, bool $preview, bool $requireEmpty = true): string
{
    $dir = realpath($dir) ?: $dir;
    $build = site_pack_load($dir);
    if ($requireEmpty && (demo_present() || !demo_site_empty())) {
        throw new DomainException('This site already has content. A site pack is only applied to an empty site.');
    }
    $summary = '';
    $run = static function () use ($build, $adminId, $dir, &$summary): void {
        $summary = (string) $build($adminId, $dir);
    };
    if ($preview) {
        demo_tracked(SITE_PACK_KIND, $run);
    } else {
        $run();
    }
    audit('create', 'site', null, 'Site pack applied: ' . basename($dir) . ($preview ? ' (preview, removable)' : ''));
    return $summary;
}
