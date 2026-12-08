<?php
declare(strict_types=1);

/*
 * Addendum E2 data upgrade: the quotes typed into Testimonials sections become
 * testimonial entries (Content → Testimonials); the section now shows entries.
 *
 * - Quotes on a site whose footer still says "(Demo content", and the two
 *   quotes Gather put into new sections by default, are demo content: they
 *   become sample entries, which visitors never see.
 * - Every other quote keeps its text, name, role, photo and rating, but has no
 *   permission tick yet, so it stays off the site until an admin confirms
 *   permission (the dashboard and the Testimonials list say so).
 * Each quote is added once, however many pages or revisions repeat it. The
 * old "items" stay in the stored sections (unused) so nothing is lost.
 */
return static function (PDO $pdo): void {
    $footer = (string) $pdo->query("SELECT `value` FROM settings WHERE `key` = 'site.footer_about'")->fetchColumn();
    $demoSite = str_contains($footer, '(Demo content');
    $defaults = [
        'I moved here knowing nobody. Within a month I had friends, a garden plot and a reason to get up on Saturdays.',
        'Professional, warm and always ready to help. Working with the association is a pleasure.',
    ];
    $seen = [];
    $insert = $pdo->prepare('INSERT INTO testimonials (quote, name, role, photo_media_id, rating, permission, is_sample, status, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $mediaOk = $pdo->prepare('SELECT id FROM media WHERE id = ?');
    $sort = 0;
    $sources = [];
    foreach ($pdo->query("SELECT sections FROM pages WHERE sections LIKE '%\"testimonials\"%' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $sources[] = $json;
    }
    foreach ($pdo->query("SELECT sections FROM page_revisions WHERE sections LIKE '%\"testimonials\"%' ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $sources[] = $json;
    }
    foreach ($sources as $json) {
        $sections = json_decode((string) $json, true);
        foreach (is_array($sections) ? $sections : [] as $sec) {
            if (!is_array($sec) || ($sec['type'] ?? '') !== 'testimonials' || !is_array($sec['settings']['items'] ?? null)) {
                continue;
            }
            foreach ($sec['settings']['items'] as $it) {
                $quote = trim((string) ($it['quote'] ?? ''));
                $name = trim((string) ($it['name'] ?? ''));
                if ($quote === '' || $name === '') {
                    continue;
                }
                $key = mb_strtolower($quote . '|' . $name);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $sample = $demoSite || in_array($quote, $defaults, true);
                $media = (int) ($it['media_id'] ?? 0);
                if ($media > 0) {
                    $mediaOk->execute([$media]);
                    $media = $mediaOk->fetchColumn() !== false ? $media : 0;
                }
                $rating = in_array((string) ($it['rating'] ?? ''), ['3', '4', '5'], true) ? (int) $it['rating'] : null;
                $insert->execute([mb_substr($quote, 0, 1000), mb_substr($name, 0, 120), mb_substr(trim((string) ($it['role'] ?? '')), 0, 120), $media > 0 ? $media : null, $rating, $sample ? 1 : 0, $sample ? 1 : 0, 'published', $sort++]);
            }
        }
    }
};
