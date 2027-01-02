<?php
declare(strict_types=1);

// Small photos (old websites often kept only 300 to 400 pixel copies) are shown near
// their own size: narrower album columns, and never as the large tile on /gallery.

function small_photo_media(int $w, int $h): int
{
    $f = fixture_jpeg($w, $h);
    return media_store($f, "photo-$w.jpg", (int) filesize($f), null, false, ['visibility' => 'public']);
}

/** @param list<array{0:int,1:int}> $sizes the first one is the cover */
function small_photo_album(string $title, string $date, array $sizes): string
{
    $slug = strtolower(str_replace(' ', '-', $title));
    $media = array_map(static fn (array $s): int => small_photo_media($s[0], $s[1]), $sizes);
    $id = fixture_content('albums', ['title' => $title, 'slug' => $slug, 'album_date' => $date, 'cover_media_id' => (string) ($media[0] ?? ''), 'status' => 'published']);
    foreach ($media as $i => $m) {
        db_insert('album_photos', ['album_id' => $id, 'media_id' => $m, 'caption' => '', 'alt' => 'Photo', 'sort' => $i]);
    }
    return $slug;
}

/** @param array<string, string> $params */
function small_photo_page(string $method, array $params = []): string
{
    act_as(null);
    request('GET', '/gallery');
    ob_start();
    try {
        \Site\Gallery::$method($params);
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

/** The titles of the album tiles, the large one marked with a star. @return list<string> */
function small_photo_tiles(): array
{
    preg_match_all('~<article class="album-tile([^"]*)".*?<h2><a[^>]*>([^<]*)</a>~s', small_photo_page('index'), $m, PREG_SET_ORDER);
    return array_map(static fn (array $t): string => $t[2] . (str_contains($t[1], 'is-feature') ? '*' : ''), $m);
}

test('gallery: an album of mostly small photos gets narrower columns; large ones keep theirs', function (): void {
    $small = small_photo_album('Small prints', '2091-01-01', [[1000, 700], [400, 225], [300, 400]]);
    $large = small_photo_album('Large prints', '2091-01-02', [[1000, 700], [900, 600], [400, 225]]);
    contains('class="photo-masonry is-small"', small_photo_page('album', ['slug' => $small]));
    contains('class="photo-masonry"', small_photo_page('album', ['slug' => $large]));
    q("DELETE FROM albums WHERE slug IN (?, ?)", [$small, $large]);
});

test('gallery: the large tile is the newest album whose cover can fill it', function (): void {
    q('UPDATE albums SET status = ?', ['draft']);
    small_photo_album('Older sharp', '2090-01-01', [[1000, 700]]);
    same(['Older sharp*'], small_photo_tiles());
    not_contains('has-small', small_photo_page('index'));
    small_photo_album('Newer small', '2090-02-01', [[400, 225]]);
    same(['Newer small', 'Older sharp*'], small_photo_tiles());
    contains('albums has-small', small_photo_page('index'));
    q("DELETE FROM albums WHERE title = 'Older sharp'");
    same(['Newer small'], small_photo_tiles(), 'a small cover is never blown up');
    small_photo_album('Newest bare', '2090-03-01', []);
    same(['Newest bare*', 'Newer small'], small_photo_tiles(), 'no cover: nothing to blur');
    q("DELETE FROM albums WHERE title IN ('Newer small', 'Newest bare')");
});
