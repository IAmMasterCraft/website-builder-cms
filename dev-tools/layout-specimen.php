<?php
declare(strict_types=1);

/*
 * Addendum F6: specimen pages for the render checks. Writes hidden draft
 * pages /layout-specimen-1 .. -N (staff only) to the database in config.php:
 * every section type, page N set to each type's composition number N (it
 * wraps), so together they show every composition. Section content comes
 * from the site's own pages where a section of that type exists, else from
 * the type's defaults. Headings and figures are swapped for long words
 * ("Photography", "Neighbours", "1,200+") so the checks see the worst case.
 *
 *   php dev-tools/layout-specimen.php            write or refresh the pages
 *   php dev-tools/layout-specimen.php --remove   delete them again
 *
 * Dev only (not packaged). Never run it against a live site.
 */
require dirname(__DIR__) . '/src/load.php';

$slugs = static fn (): array => q_all("SELECT id, slug FROM pages WHERE slug LIKE 'layout-specimen-%'");
if (in_array('--remove', $argv, true)) {
    foreach ($slugs() as $p) {
        db()->prepare('DELETE FROM pages WHERE id = ?')->execute([$p['id']]);
    }
    echo "removed\n";
    exit(0);
}

// One real sample of each type from the site's pages (the home first).
$samples = [];
$homeId = (int) setting('home.page_id', 0);
foreach (q_all("SELECT id, sections FROM pages WHERE sections IS NOT NULL AND slug NOT LIKE 'layout-specimen-%' ORDER BY id = ? DESC, id", [$homeId]) as $p) {
    foreach (json_decode((string) $p['sections'], true) ?: [] as $s) {
        $samples[$s['type']] ??= $s;
    }
}
$types = builder_section_types();
// Long words for the word-break check (layout-check.mjs): every display head and figure.
$longHeads = ['Photography for the Community', 'Neighbours helping neighbours', 'Membership and Volunteering', 'Harbourside Association news', 'Programmes and Workshops'];
$longFigures = ['1,200+', '£12,500', '24/7', '3,450'];
$hi = 0;
$max = max(array_map(static fn (string $t): int => count(layout_section_variants($t)), array_keys($types)));
$pages = max(4, min($max, 8));
for ($n = 1; $n <= $pages; $n++) {
    $sections = [];
    foreach ($types as $type => $class) {
        if ($type !== 'hero' && $n > 4) {
            continue; // pages 5+ exist for the remaining hero postures only
        }
        $variants = array_keys(layout_section_variants($type));
        $s = $samples[$type] ?? ['type' => $type, 'settings' => $class::defaults(), 'style' => $class::defaultStyle()];
        $s['id'] = 's' . $n . '-' . $type;
        $s['hidden'] = false;
        $s['settings'] = (array) ($s['settings'] ?? []);
        $s['settings']['variant'] = $variants[($n - 1) % count($variants)];
        $s['settings'] = array_merge($s['settings'], layout_section_variants($type)[$s['settings']['variant']]['set']);
        $s['type'] = $type;
        if (isset($s['settings']['heading']) && $s['settings']['heading'] !== '') {
            $s['settings']['heading'] = $longHeads[$hi++ % count($longHeads)];
        }
        foreach (['items', 'metrics'] as $rk) {
            foreach ((array) ($s['settings'][$rk] ?? []) as $i => $it) {
                if (is_array($it) && array_key_exists('value', $it)) {
                    $s['settings'][$rk][$i]['value'] = $longFigures[$i % count($longFigures)];
                    if (array_key_exists('metric', $it)) {
                        $s['settings'][$rk][$i]['metric'] = 'custom';
                    }
                }
            }
        }
        if ($type === 'points') {
            // Long single-word titles, most without a description (a values list): never broken mid-word.
            $s['settings']['points'] = [
                ['title' => 'Determination', 'text' => ''], ['title' => 'Effectiveness', 'text' => ''],
                ['title' => 'Responsibility', 'text' => ''], ['title' => 'Accountability', 'text' => 'Every level answers to the members.'],
            ];
        }
        if ($type === 'hero') {
            array_unshift($sections, $s);
        } else {
            $sections[] = $s;
        }
    }
    $slug = 'layout-specimen-' . $n;
    $json = json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $id = q_val('SELECT id FROM pages WHERE slug = ?', [$slug]);
    if ($id === null) {
        db()->prepare("INSERT INTO pages (title, slug, sections, status, visibility) VALUES (?, ?, ?, 'draft', 'hidden')")->execute(['Layout specimen ' . $n, $slug, $json]);
    } else {
        db()->prepare('UPDATE pages SET sections = ? WHERE id = ?')->execute([$json, $id]);
    }
    echo "/$slug: " . count($sections) . " sections\n";
}
