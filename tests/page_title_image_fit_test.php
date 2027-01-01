<?php
declare(strict_types=1);

// An owner's SEO title that already names the site is used as it is, and a picture beside text can be shown whole.

function ptf_page_html(string $title, string $seo): string
{
    $slug = 'ptf-' . bin2hex(random_bytes(4));
    $sec = builder_make('text_image', ['heading' => 'Screens', 'image_fit' => 'whole']);
    $id = db_insert('pages', ['title' => $title, 'slug' => $slug, 'body' => '', 'seo_title' => $seo, 'status' => 'published', 'visibility' => 'public', 'sections' => builder_encode([$sec])]);
    request('GET', '/' . $slug);
    ob_start();
    try {
        \Site\Pages::show(['slug' => $slug]);
    } finally {
        $html = (string) ob_get_clean();
        q('DELETE FROM pages WHERE id = ?', [$id]);
    }
    return $html;
}

test('page title: the site name is added once, never twice', function (): void {
    $site = (string) setting('site.name', '');
    ok($site !== '', 'the test site has a name');
    ok(str_contains(ptf_page_html('Courses', ''), '<title>Courses · ' . e($site) . '</title>'), 'a plain title gets the site name');
    ok(str_contains(ptf_page_html('Courses', 'Training courses | ' . $site), '<title>Training courses | ' . e($site) . '</title>'), 'an SEO title that names the site is used as it is');
    ok(str_contains(ptf_page_html('Courses', 'Training courses'), '<title>Training courses · ' . e($site) . '</title>'), 'an SEO title without it still gets it');
});

test('text and image: "show the whole image" marks the frame; the default fills it', function (): void {
    same('fill', \Sections\TextImage::defaults()['image_fit']);
    $media = (int) q_val("SELECT id FROM media WHERE kind = 'image' AND visibility = 'public' ORDER BY id LIMIT 1");
    if ($media === 0) {
        return; // no picture in the test library: the frame is not drawn
    }
    $whole = builder_render([builder_make('text_image', ['media_id' => $media, 'image_fit' => 'whole'])], []);
    $fill = builder_render([builder_make('text_image', ['media_id' => $media])], []);
    ok(str_contains($whole, 'split-media fit-whole'), 'whole');
    ok(!str_contains($fill, 'fit-whole'), 'fill');
});
