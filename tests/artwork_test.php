<?php
declare(strict_types=1);

// Your own artwork behind certificates and member cards. Uses helpers of
// addendum_h4_test.php (h4_on, h4_clean, h4_member, h4_issue), g5_* and h1_*.

/** Save a design with a generated picture of the given size. @return int media id */
function artwork_save(string $design, array $items, int $w = 1600, int $h = 1000): int
{
    $tmp = tempnam(sys_get_temp_dir(), 'gart') . '.png';
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, random_int(0, 255), 240, 240));
    imagepng($img, $tmp);
    $d = ARTWORK_DESIGNS[$design];
    $id = media_store($tmp, 'artwork.png', (int) filesize($tmp), null, false, ['visibility' => $d['visibility'], 'folder' => $d['folder'], 'title' => 'Art']);
    is_file($tmp) && unlink($tmp);
    setting_set('artwork', [$design => ['media_id' => $id, 'items' => $items]] + (array) setting('artwork', []));
    return $id;
}

test('Artwork: without a picture every design keeps Gather’s own look', function (): void {
    h4_clean();
    h4_on();
    setting_set('artwork', []);
    [, $mid] = h4_member();
    $m = h4_member_row($mid);
    $card = card_data($m);
    same(null, $card['front_art']);
    same(null, $card['back_art']);
    contains('card-top', view('partials/id_card', ['card' => $card, 'side' => 'front']));
    $html = view('partials/certificate', ['cert' => certificate_member_data($m, certificate_for_member($m))]);
    contains('cert-frame', $html);
    not_contains('class="artwork"', $html);
    setting_set('artwork', ['front' => ['media_id' => 999999, 'items' => []]]);
    same(null, card_data($m)['front_art'], 'a deleted picture falls back too');
    setting_set('artwork', []);
});

test('Artwork: the membership certificate prints the values on the picture, escaped, with its QR code', function (): void {
    h4_clean();
    h4_on();
    $id = artwork_save('membership', [
        ['text' => '{NAME}', 'x' => 10, 'y' => 50, 'w' => 80, 'size' => 4, 'align' => 'center', 'weight' => 'bold'],
        ['text' => 'UIN: {member_number}', 'x' => 5, 'y' => 70, 'w' => 40, 'size' => 2, 'align' => 'left'],
        ['text' => 'Chapter: {chapter}', 'x' => 5, 'y' => 75, 'w' => 40, 'size' => 2, 'align' => 'right'],
        ['text' => '{qr}', 'x' => 45, 'y' => 80, 'w' => 10],
    ]);
    [, $mid] = h4_member(null, '<b>Ada</b>', 'Obi');
    $m = h4_member_row($mid);
    $cert = certificate_for_member($m);
    $html = view('partials/certificate', ['cert' => certificate_member_data($m, $cert)]);
    contains('viewBox="0 0 1000 625"', $html);
    contains('/media/' . $id . '/', $html);
    contains('&lt;B&gt;ADA&lt;/B&gt; OBI', $html, 'in capitals and escaped');
    contains('x="500" y="326.5" font-size="40"', $html, 'centred in its box, on the middle of the line');
    contains('UIN: ' . $m['member_number'], $html);
    not_contains('Chapter:', $html, 'no chapter: the line is left out');
    contains('data-qr="' . e(certificate_verify_url($cert)) . '"', $html);
    not_contains('cert-frame', $html);
    not_contains('style=', $html, 'no inline styles: the CSP blocks them');
    setting_set('artwork', []);
});

test('Artwork: a long text shrinks to its width; numbers are kept in range', function (): void {
    artwork_save('membership', [['text' => '{name}', 'x' => 10, 'y' => 50, 'w' => 30, 'size' => 5]]);
    $short = artwork_fill('membership', ['name' => 'Ada Obi'])['items'][0];
    $long = artwork_fill('membership', ['name' => str_repeat('Oluwaseun ', 8)])['items'][0];
    same(50.0, (float) $short['size']);
    ok($long['size'] < 10 && $long['size'] * artwork_text_width($long['text'], false) <= 301, 'fits 300 units');
    $i = artwork_item(['text' => " a \n b ", 'x' => '-4', 'y' => '900', 'w' => 'abc', 'size' => '99', 'align' => 'x', 'colour' => 'red']);
    same(['a b', 0.0, 100.0, 80.0, 20.0, 'center', 'dark'], [$i['text'], $i['x'], $i['y'], $i['w'], $i['size'], $i['align'], $i['colour']]);
    setting_set('artwork', []);
});

test('Artwork: placeholders are checked per design', function (): void {
    same(null, artwork_text_problem('front', 'No. {member_number} / {NAME}'));
    same(null, artwork_text_problem('front', '{photo}'));
    contains('Unknown', (string) artwork_text_problem('front', '{person_1}'));
    contains('Unknown', (string) artwork_text_problem('front', '{Name}'));
    contains('Unknown', (string) artwork_text_problem('membership', '{photo}'));
    contains('of its own', (string) artwork_text_problem('back', 'Scan {qr}'));
});

test('Artwork: the card prints photo, number and QR code; an expired card says so', function (): void {
    h4_clean();
    h4_on();
    artwork_save('front', [['text' => '{photo}', 'x' => 60, 'y' => 30, 'w' => 25], ['text' => 'DIRA {name}', 'x' => 5, 'y' => 75, 'w' => 50, 'size' => 4, 'align' => 'left'], ['text' => '{valid_until}', 'x' => 5, 'y' => 85, 'w' => 50, 'size' => 3]]);
    artwork_save('back', [['text' => '{qr}', 'x' => 5, 'y' => 75, 'w' => 13]]);
    [, $mid] = h4_member(null, 'Ada', 'Obi', '2020-01-31');
    $card = card_data(h4_member_row($mid));
    same(['text', 'text'], array_column($card['front_art']['items'], 'kind'), 'no photo yet: left out');
    $front = view('partials/id_card', ['card' => $card, 'side' => 'front']);
    contains('DIRA Ada Obi', $front);
    contains('Jan 2020 (expired)', $front);
    not_contains('card-top', $front);
    not_contains('data-qr', $front);
    $back = view('partials/id_card', ['card' => $card, 'side' => 'back']);
    contains('data-qr="' . e($card['verify_url']) . '"', $back);
    not_contains('back-main', $back);
    setting_set('artwork', []);
});

test('Artwork: the inauguration certificate prints people’s names, kept as issued; signatories are not asked for', function (): void {
    h4_clean();
    h4_on();
    $w = g5_world();
    $id = artwork_save('inauguration', [['text' => '{chapter}', 'y' => 40], ['text' => '{person_1}', 'y' => 50], ['text' => '{person_2}', 'y' => 56], ['text' => '{person_3}', 'y' => 62], ['text' => '{date}', 'y' => 90]]);
    act_as($w['super']);
    $form = ['chapter_id' => (string) $w['ng'], 'level' => 'National', 'issued_on' => '2026-05-01', 'people' => "Grace Ade\r\nTunde Bello"];
    $page = g_page(Admin\Certificates::class, 'create', '/admin/certificates/new');
    contains('name="people"', $page);
    not_contains('name="sig1_name"', $page);
    $bad = certificate_issue_validate(['people' => "A\nB\nC\nD"] + $form)[1];
    contains('up to 3', $bad['people']);
    contains('80 characters', certificate_issue_validate(['people' => str_repeat('x', 90)] + $form)[1]['people'], 'a long name is refused, not dropped');
    same(303, g5_post(Admin\Certificates::class, 'store', [], $form, '/admin/certificates/new')[0]);
    $c = q_one("SELECT * FROM certificates WHERE chapter_id = ? AND status = 'current'", [$w['ng']]);
    same(['Grace Ade', 'Tunde Bello'], certificate_people($c));
    $html = view('partials/certificate', ['cert' => certificate_inauguration_data($c)]);
    contains('Grace Ade', $html);
    contains('Tunde Bello', $html);
    same(4, substr_count($html, '<text'), 'the empty third name is left out');
    same("Grace Ade\nTunde Bello", certificate_issue_defaults($c)['people'], 'kept on a reissue');
    $new = h4_issue($w['ng'], $w['super'], ['people' => 'Grace Ade'], (int) $c['id']);
    contains('REPLACED', view('partials/certificate', ['cert' => certificate_inauguration_data(q_one('SELECT * FROM certificates WHERE id = ?', [$c['id']]))]));
    not_contains('REPLACED', view('partials/certificate', ['cert' => certificate_inauguration_data(q_one('SELECT * FROM certificates WHERE id = ?', [$new]))]));
    // The signed picture is for admins with the members permission only; members may open the card's.
    $m = media_find($id);
    $member = q_one('SELECT * FROM users WHERE id = ?', [fixture_member()]);
    act_as(null);
    ok(!media_can_view($m, null) && !media_can_view($m, $member));
    $front = media_find(artwork_save('front', [['text' => '{name}']]));
    ok(!media_can_view($front, null) && media_can_view($front, $member));
    foreach ([$id, (int) $front['id']] as $used) {
        ok(media_usage($used) !== [], 'in use');
        throws(Core\UploadException::class, static fn () => media_delete($used));
    }
    setting_set('artwork', []);
    same(true, isset(certificate_issue_validate(['chapter_id' => (string) $w['gh']] + $form)[1]['sig1_name']), 'signatories are needed again without artwork');
    act_as(null);
    h4_clean();
});

test('Artwork settings: super admin only, CSRF, problems shown and nothing saved, then saved', function (): void {
    h4_clean();
    h4_on();
    setting_set('artwork', []);
    $w = g5_world();
    $url = '/admin/settings/certificates/artwork/membership';
    act_as(fixture_admin('admin', ['members']));
    same(403, g5_status(static fn () => Admin\Artwork::edit(['design' => 'x'])), 'permission first, then unknown design');
    same(403, g5_status(static fn () => Admin\Artwork::edit(['design' => 'membership'])));
    same(403, g5_post(Admin\Artwork::class, 'update', ['design' => 'membership'], [], $url)[0]);
    act_as($w['super']);
    [$status, $html] = g5_post(Admin\Artwork::class, 'update', ['design' => 'membership'], ['items' => [['text' => 'Hello {nobody}', 'x' => '5', 'y' => '5', 'w' => '20', 'size' => '2']]], $url);
    contains('Unknown placeholder {nobody}', $html);
    contains('value="Hello {nobody}"', $html, 'what was typed is kept');
    same([], setting('artwork', []));
    artwork_save('membership', [['text' => '{name}']]);
    $pic = artwork_design('membership')['media_id'];
    [$status, $loc] = g5_post(Admin\Artwork::class, 'update', ['design' => 'membership'], ['items' => [['text' => '{name}', 'x' => '5', 'y' => '42.5', 'w' => '20', 'size' => '2', 'align' => 'left', 'weight' => 'bold', 'colour' => 'brand'], ['text' => '']]], $url);
    same([303, $url], [$status, $loc]);
    $d = artwork_design('membership');
    same([$pic, 1, 42.5, 'brand'], [$d['media_id'], count($d['items']), $d['items'][0]['y'], $d['items'][0]['colour']], 'the picture stays');
    contains('Ada Example', g_page(Admin\Artwork::class, 'edit', $url, ['design' => 'membership']));
    same(303, g5_post(Admin\Artwork::class, 'update', ['design' => 'membership'], ['picture_remove' => '1', 'items' => [['text' => '{name}']]], $url)[0]);
    same(null, artwork_picture('membership'));
    same(404, g5_status(static fn () => Admin\Artwork::edit(['design' => 'x'])));
    $was = setting('features', []);
    setting_set('features', ['certificates' => false] + (array) $was);
    same(404, g5_status(static fn () => Admin\Artwork::edit(['design' => 'membership'])), 'also through the other feature’s address');
    setting_set('features', $was);
    ok(feature_for_path($url) === 'certificates' && feature_for_path('/admin/settings/membership/artwork/front') === 'membership');
    act_as(null);
    setting_set('artwork', []);
});
