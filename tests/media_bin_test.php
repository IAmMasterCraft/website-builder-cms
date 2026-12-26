<?php
declare(strict_types=1);

// The bin of the media library, and replacing a file everywhere, by hand and by the assistant.

use Agent\Changes;
use Agent\Diff;
use Agent\Proposals;
use Core\UploadException;

/** Every file of uploads, with its content. @return array<string,string> */
function bin_disk(): array
{
    $out = [];
    foreach (backup_upload_files() as $name => $path) {
        $out[$name] = hash_file('sha256', $path);
    }
    ksort($out);
    return $out;
}

/** @return array{0:string, 1:string} disk without the preview copies, and the rows */
function bin_state(): array
{
    return [json_encode(array_filter(bin_disk(), static fn (string $n): bool => !str_ends_with($n, '-share.jpg'), ARRAY_FILTER_USE_KEY)), json_encode([q_all('SELECT id, path, title, alt, folder, visibility, variants, focal_x FROM media ORDER BY id'), q_all('SELECT media_id FROM media_bin ORDER BY media_id')])];
}

/** @return list<string> the files of an item in the library */
function bin_live(array $m): array
{
    return array_values(array_filter(array_column(media_bin_places($m), 0), is_file(...)));
}

/** @return list<string> */
function bin_binned(array $m): array
{
    return array_values(array_filter(array_column(media_bin_places($m), 1), is_file(...)));
}

function bin_picture(int $w, int $h, string $visibility = 'public'): int
{
    $f = fixture_jpeg($w, $h);
    return media_store($f, "p$w.jpg", (int) filesize($f), null, false, ['visibility' => $visibility]);
}

test('bin: a deleted file leaves the site, comes back whole, and is erased after 30 days', function (): void {
    foreach (['public', 'members'] as $visibility) {
        $id = bin_picture(1000, 700, $visibility);
        $m = media_find($id);
        media_share_url($m);
        $n = count(media_bin_places($m));
        ok($n >= 3);
        $before = bin_state();
        media_bin_put($id);
        same(null, media_find($id));
        same([0, $n], [count(bin_live($m)), count(bin_binned($m))], $visibility);
        ok(!is_file((string) media_share_file($m)), 'the preview copy is gone too');
        foreach (bin_binned($m) as $f) {
            ok(str_starts_with($f, BASE . '/storage/bin/'), 'outside the public folder');
        }
        same($id, (int) media_bin_find($id)['id']);
        media_bin_restore($id);
        same($before, bin_state(), $visibility);
        same(null, media_bin_find($id));
    }
    media_bin_put($id);
    $in = static fn (string $when): string => (new DateTimeImmutable('now', utc()))->modify($when)->format('Y-m-d H:i:s');
    media_bin_purge($in('+29 days'));
    ok(media_bin_find($id) !== null, 'still there after 29 days');
    media_bin_purge($in('+31 days'));
    same([null, 0], [media_bin_find($id), count(bin_binned($m))]);
    throws(UploadException::class, static fn () => media_bin_restore($id));
    ok(isset(cron_jobs_all()['media_bin']));
});

test('bin: private files are erased at once, and files in use stay', function (): void {
    $private = bin_picture(500, 400, 'private');
    $photo = bin_picture(500, 400);
    q("UPDATE media SET folder = 'member-photos' WHERE id = ?", [$photo]);
    $receipt = fixture_pdf_media();
    q("UPDATE media SET folder = 'receipts' WHERE id = ?", [$receipt]);
    foreach ([$private, $photo, $receipt] as $id) {
        media_forget($id);
        $m = media_find($id);
        media_bin_put($id);
        same([null, null, 0, 0], [media_find($id), media_bin_find($id), count(bin_live($m)), count(bin_binned($m))]);
    }
    $id = bin_picture(500, 400);
    $f = db_insert('faqs', ['question' => 'Where?', 'answer' => '<img src="' . media_url(media_find($id), 400) . '" alt="">']);
    $before = bin_state();
    throws(UploadException::class, static fn () => media_bin_put($id));
    same($before, bin_state());
    q('DELETE FROM faqs WHERE id = ?', [$f]);
});

test('bin: when a step fails, rows and files are as before', function (): void {
    $id = bin_picture(1000, 700);
    $m = media_find($id);
    $places = media_bin_places($m);
    $before = bin_state();
    // The last file cannot be moved: its place is taken.
    $last = end($places)[1];
    is_dir(dirname($last)) || mkdir(dirname($last), 0775, true);
    file_put_contents($last, 'x');
    throws(RuntimeException::class, static fn () => media_bin_put($id));
    unlink($last);
    same($before, bin_state());
    ok(media_find($id) !== null);
    // Something after the move fails.
    throws(DomainException::class, static fn () => media_tx(static function () use ($id): void {
        media_bin_put($id);
        throw new DomainException('x');
    }));
    same($before, bin_state());
    // A rehearsal shows the change to the code inside it, and moves nothing.
    db_rehearse(static function () use ($id): void {
        media_bin_put($id);
        same([null, true], [media_find($id), media_bin_find($id) !== null]);
    });
    same($before, bin_state());
    // A file that is missing from the bin is not put back as an empty shell.
    media_bin_put($id);
    unlink($places[0][1]);
    throws(UploadException::class, static fn () => media_bin_restore($id));
    same(null, media_find($id));
    media_bin_erase($id);
    same(0, count(bin_binned($m)));
});

test('replace: every text shows the new picture, and swapping back restores each letter', function (): void {
    assistant_kit();
    $old = bin_picture(1700, 900);
    $new = bin_picture(700, 500); // smaller: it has no 1600 copy
    media_find($old)['variants'] !== [] || throw new RuntimeException('no copies');
    db_update('media', $old, ['title' => 'Hall', 'alt' => 'The hall', 'folder' => 'photos']);
    media_forget($old);
    $m = media_find($old);
    $n = media_find($new);
    $abs = 'https://example.org';
    $text = '<p><img src="' . media_url($m, 1600) . '" alt=""><img src="' . media_url($m, 400) . '"><img src="' . $abs . media_url($m, 800) . '"> <a href="' . media_original_url($m) . '">file</a> <img src="/media/' . $old . '/w/1600"> /media/' . $old . '1/w/1600</p>';
    $faq = db_insert('faqs', ['question' => 'Hall?', 'answer' => $text]);
    $page = assistant_page('Hall', '<img src="' . media_url($m, 800) . '" alt="">');
    builder_save_draft($page, [['id' => 's1', 'type' => 'rich_text', 'settings' => ['body' => '<p>Draft <img src="' . media_url($m, 400) . '" alt=""></p>'], 'style' => []]], $rev = (int) q_val('SELECT revision FROM pages WHERE id = ?', [$page]), null);
    $open = (int) q_val('SELECT revision FROM pages WHERE id = ?', [$page]);
    $camp = db_insert('campaigns', ['subject' => 'News', 'blocks' => json_encode([['type' => 'text', 'html' => '<img src="' . $abs . media_url($m, 800) . '">']]), 'audience' => '{}']);
    setting_set('site.test_note', ['x' => '<img src="' . media_url($m, 400) . '">']);
    $words = static fn (): string => json_encode([q_val('SELECT answer FROM faqs WHERE id = ?', [$faq]), q_all('SELECT sections, body FROM page_revisions WHERE page_id = ? ORDER BY id', [$page]), q_one('SELECT sections, body FROM pages WHERE id = ?', [$page]), q_val('SELECT blocks FROM campaigns WHERE id = ?', [$camp]), setting('site.test_note')]);
    [$was, $state] = [$words(), bin_state()];

    $was0 = media_take_place($old, $new);
    $now = $words();
    $name = pathinfo((string) $m['path'], PATHINFO_FILENAME);
    ok(!str_contains($now, $name), 'the old name is nowhere');
    preg_match_all('~uploads[\\\\/]+[\w\\\\/-]+\.webp~', $now, $all);
    ok(count($all[0]) >= 8, (string) count($all[0]));
    foreach ($all[0] as $u) {
        ok(is_file(BASE . '/public/' . str_replace('\\', '', $u)), "exists: $u");
    }
    $answer = (string) q_val('SELECT answer FROM faqs WHERE id = ?', [$faq]);
    contains("/media/$old/w/" . array_key_last($n['variants']) . '"', $answer);
    contains("/media/{$old}1/w/1600", $answer, 'another number is left alone');
    contains($abs . '/uploads/', $answer);
    $x = media_find($old);
    same([$n['path'], 'Hall', 'The hall', 'photos', 700], [$x['path'], $x['title'], $x['alt'], $x['folder'], (int) $x['width']]);
    same([null, $m['path']], [media_find($new), media_bin_find($new)['path']]);
    same(['Hall', 'The hall'], [media_bin_find($new)['title'], media_bin_find($new)['alt']], 'the bin shows the old file under its own title');
    throws(Core\ConflictException::class, static fn () => builder_save_draft($page, [], $open, null));

    media_swap_back($old, $new, $was0);
    same($was, $words());
    same($state, bin_state());
    q('DELETE FROM faqs WHERE id = ?', [$faq]);
    q('DELETE FROM campaigns WHERE id = ?', [$camp]);
    q('DELETE FROM pages WHERE id = ?', [$page]);
    q("DELETE FROM settings WHERE `key` = 'site.test_note'");
    settings_all([]);
});

test('replace: a public file never takes a members-only place in the open, and wrong pairs are refused', function (): void {
    $old = bin_picture(900, 600, 'members');
    $new = bin_picture(800, 500);
    $m = media_find($old);
    $n = media_find($new);
    $state = bin_state();
    $was0 = media_take_place($old, $new);
    $x = media_find($old);
    same('members', $x['visibility']);
    foreach (media_bin_places($x) as [$live]) {
        ok(is_file($live) && !str_starts_with($live, BASE . '/public/'), $live);
    }
    same([], array_filter(bin_live($n), static fn (string $f): bool => str_starts_with($f, BASE . '/public/')), 'no copy left in public');
    ok(!media_can_view($x, null));
    media_swap_back($old, $new, $was0);
    same($state, bin_state());

    $pdf = fixture_pdf_media();
    throws(UploadException::class, static fn () => media_take_place($old, $pdf));
    throws(UploadException::class, static fn () => media_take_place($old, $old));
    throws(UploadException::class, static fn () => media_take_place($old, 99999999));
    $f = db_insert('faqs', ['question' => 'Used', 'answer' => '<img src="' . media_url($n, 400) . '">']);
    throws(UploadException::class, static fn () => media_take_place($old, $new)); // the new one is used itself
    q('DELETE FROM faqs WHERE id = ?', [$f]);
    same($m['path'], media_find($old)['path']);
});

test('bin: the assistant deletes as a proposal, refuses what is used or private, and undo puts all back', function (): void {
    [$r] = assistant_kit('Delete the old files.');
    $user = (int) current_user()['id'];
    $pic = bin_picture(900, 600);
    $pdf = files_pdf('Old rota.pdf', 200);
    $used = files_pdf('Rules.pdf', 210);
    $f = db_insert('faqs', ['question' => 'Rules?', 'answer' => '<a href="' . media_original_url(media_find($used)) . '">Rules</a>']);
    $private = fixture_image_media($user, 'private');
    $state = bin_state();
    agent_refused('in use', static fn () => $r->call('media_delete', ['ids' => [$pdf, $used]]));
    agent_refused('no file', static fn () => $r->call('media_delete', ['ids' => [$private]]));
    throws(Agent\ToolError::class, static fn () => $r->call('media_delete', ['ids' => range(1, 21)]));
    $p = $r->call('media_delete', ['ids' => [$pdf, $pic]])->data;
    same(['waiting', 'delete 2 files'], [$p['status'], $p['what']]);
    same($state, bin_state(), 'nothing moved');
    $x = Proposals::find($p['proposal']);
    $rows = Diff::rows('bin', 'media', json_decode($x['before_json'], true), json_decode($x['after_json'], true));
    same([$pic, null], [(int) $rows[0]['picture']['id'], $rows[1]['picture']]);
    contains('Old rota.pdf', $rows[1]['before']);
    contains('In the bin', $rows[1]['after']);

    // Used since: not applied, and nothing is half done.
    $g = db_insert('faqs', ['question' => 'Rota?', 'answer' => '<a href="' . media_original_url(media_find($pdf)) . '">Rota</a>']);
    agent_refused('in use', static fn () => Proposals::approve($p['proposal']));
    same($state, bin_state());
    q('DELETE FROM faqs WHERE id = ?', [$g]);
    $change = Proposals::approve($r->call('media_delete', ['ids' => [$pic, $pdf]])->data['proposal']);
    same([null, null], [media_find($pic), media_find($pdf)]);
    same($user, (int) media_bin_find($pdf)['binned_by']);
    foreach (['media_list' => [], 'media_report' => ['report' => 'unused']] as $tool => $in) {
        same([], array_intersect([$pic, $pdf], files_ids($r->call($tool, $in)->data['files'])));
    }
    files_undo($change);
    same($state, bin_state());
    // One file put back by hand: the rest is not undone behind the person's back.
    $change = Proposals::approve($r->call('media_delete', ['ids' => [$pic, $pdf]])->data['proposal']);
    media_bin_restore($pic);
    agent_refused('Bin on the Media screen', static fn () => files_undo($change));
    media_bin_restore($pdf);
    q('DELETE FROM faqs WHERE id = ?', [$f]);
    // No tool empties the bin, and it needs the permission.
    same([], array_filter(array_keys(array_column(array_map(static fn (Agent\Tool $t): array => ['n' => $t->name], Agent\Tools\Media::tools()), null, 'n')), static fn (string $n): bool => (bool) preg_match('/erase|purge|empty/', $n)));
    [$r2] = assistant_kit('', fixture_admin('admin', ['content']));
    throws(Agent\ToolError::class, static fn () => $r2->call('media_delete', ['ids' => [$pdf]]));
    throws(Agent\ToolError::class, static fn () => $r2->call('media_replace', ['id' => $pdf, 'with' => $used]));
});

test('replace: the assistant replaces a file by proposal; undo, also after a second look, leaves the page as it was', function (): void {
    [$r] = assistant_kit('Replace the price list.');
    $old = files_pdf('Prices 2025.pdf', 300, ['title' => 'Price list']);
    $new = files_pdf('Prices 2026.pdf', 320);
    $d = db_insert('downloads', ['title' => 'Prices', 'slug' => 'prices-' . bin2hex(random_bytes(3)), 'file_media_id' => $old, 'status' => 'published']);
    $pic = bin_picture(1000, 700);
    $pic2 = bin_picture(1200, 700);
    $page = assistant_page('Hire', '<img src="' . media_url(media_find($pic), 800) . '" alt="">');
    $html = assistant_public($page);
    $state = bin_state();
    agent_refused('same kind', static fn () => $r->call('media_replace', ['id' => $old, 'with' => $pic2]));
    $p = $r->call('media_replace', ['id' => $old, 'with' => $new])->data['proposal'];
    agent_refused('Only pictures', static fn () => $r->call('media_replace', ['id' => $old, 'with' => $new, 'alt' => 'A list']));
    $q = $r->call('media_replace', ['id' => $pic, 'with' => $pic2, 'alt' => 'A plain blue field'])->data['proposal'];
    same($state, bin_state());
    $x = Proposals::find($q);
    [$b, $a] = [json_decode($x['before_json'], true), json_decode($x['after_json'], true)];
    $rows = Diff::rows('swap', 'media', $b, $a);
    same([$pic, $pic2], array_map(static fn (array $m): int => (int) $m['id'], $rows[0]['open']), 'both can be opened');
    contains('p1200.jpg', $rows[0]['after']);
    same(['Title', 'Description'], [$rows[1]['label'], $rows[2]['label']]);
    same($rows[1]['before'], $rows[1]['after'], 'a title that stays is shown too');
    same('A plain blue field', $rows[2]['after']);
    contains('text', $rows[3]['before']);

    $c1 = Proposals::approve($p);
    same('Prices 2026.pdf', media_find($old)['original_name']);
    same('Price list', media_find($old)['title']);
    same($old, (int) q_val('SELECT file_media_id FROM downloads WHERE id = ?', [$d]));
    $c2 = Proposals::approve($q);
    ok(assistant_public($page) !== $html);
    same('approved', Proposals::find($q)['status']);
    same('A plain blue field', media_find($pic)['alt']);
    files_undo($c1);
    files_undo($c2);
    same($html, assistant_public($page));
    same($state, bin_state());
    agent_refused('already undone', static fn () => files_undo($c2));
    // Erased from the bin: undo says so instead of leaving a hole.
    $c = Proposals::approve($r->call('media_replace', ['id' => $old, 'with' => $new])->data['proposal']);
    media_bin_erase($new);
    agent_refused('erased', static fn () => files_undo($c));
    same('Prices 2026.pdf', media_find($old)['original_name']);
    // The same undo as the assistant would ask for it.
    $c = Proposals::approve($r->call('media_replace', ['id' => $pic, 'with' => $pic2])->data['proposal']);
    $u = $r->call('change_undo', ['id' => $c])->data;
    same('waiting', $u['status']);
    Proposals::approve($u['proposal']);
    same($html, assistant_public($page));
    q('DELETE FROM downloads WHERE id = ?', [$d]);
    q('DELETE FROM pages WHERE id = ?', [$page]);
});

test('bin: details the review asked for', function (): void {
    // The item stays with whoever uploaded it.
    $owner = fixture_admin();
    $f = fixture_jpeg(700, 500);
    $id = media_store($f, 'mine.jpg', (int) filesize($f), $owner, false);
    $j = fixture_jpeg(640, 480);
    media_replace($id, $j, 'new.jpg', (int) filesize($j), false, fixture_admin());
    same($owner, (int) media_find($id)['uploaded_by']);
    // The preview copy goes when a picture becomes members-only.
    media_share_url(media_find($id));
    $share = (string) media_share_file(media_find($id));
    ok(is_file($share));
    media_set_visibility($id, 'members');
    ok(!is_file($share));
    // A leftover copy does not block making a picture public again.
    $m = media_find($id);
    $rel = reset($m['variants']);
    copy(BASE . '/storage/variants/' . $rel, BASE . '/public/uploads/' . $rel);
    media_set_visibility($id, 'public');
    same('public', media_find($id)['visibility']);
    // The nightly job looks again before it erases.
    media_bin_put($id);
    media_bin_erase($id, '2000-01-01 00:00:00');
    ok(media_bin_find($id) !== null);
    media_bin_restore($id);
    // Another website's numbers are not ours.
    $big = bin_picture(1700, 900);
    $small = bin_picture(700, 500);
    $own = base_url();
    $q = db_insert('faqs', ['question' => 'x', 'answer' => "<img src=\"https://other.example/media/$big/w/1600\"> <img src=\"$own/media/$big/w/1600\">"]);
    media_take_place($big, $small);
    same("<img src=\"https://other.example/media/$big/w/1600\"> <img src=\"$own/media/$big/w/700\">", q_val('SELECT answer FROM faqs WHERE id = ?', [$q]));
    q('DELETE FROM faqs WHERE id = ?', [$q]);
});

test('replace: several people at the same moment lose nothing', function (): void {
    $id = bin_picture(900, 600);
    $new = array_map(static fn (int $n): int => bin_picture(500 + $n, 400), range(1, 6));
    $all = [media_find($id)['path']];
    foreach ($new as $n) {
        $all[] = media_find($n)['path'];
    }
    // Each in a process of its own; they start together. Like an approval, each reads before it changes anything.
    $code = 'require $argv[1] . "/tests/bootstrap.php"; media_find((int) $argv[2]); while (microtime(true) < (float) $argv[4]) { usleep(200); } media_tx(static function () use ($argv): void { q_val("SELECT path FROM media WHERE id = ?", [(int) $argv[2]]); media_take_place((int) $argv[2], (int) $argv[3]); });';
    $at = (string) (microtime(true) + 1.5);
    $run = [];
    foreach ($new as $n) {
        $run[] = [proc_open([PHP_BINARY, '-r', $code, BASE, (string) $id, (string) $n, $at], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes), $pipes[1]];
    }
    foreach ($run as [$p, $out]) {
        $said = stream_get_contents($out);
        same(0, proc_close($p), $said);
    }
    media_forget($id);
    $there = [media_find($id)['path']];
    ok(is_file(BASE . '/storage/originals/' . $there[0]));
    foreach ($new as $n) {
        $b = media_bin_find($n);
        $there[] = $b['path'];
        same(count(media_bin_places($b)), count(bin_binned($b)), "all files of $n are in the bin");
    }
    sort($all);
    sort($there);
    same($all, $there, 'each file has one item');
});

test('replace: by hand, a failed upload changes nothing', function (): void {
    $id = bin_picture(900, 600);
    $state = bin_state();
    $pdf = fixture_file("%PDF-1.4\n%%EOF\n", 'pdf');
    throws(UploadException::class, static fn () => media_replace($id, $pdf, 'x.pdf', (int) filesize($pdf), false));
    same($state, bin_state());
    $j = fixture_jpeg(640, 480);
    $was = media_find($id)['path'];
    media_replace($id, $j, 'new.jpg', (int) filesize($j), false);
    same(640, (int) media_find($id)['width']);
    same(1, (int) q_val('SELECT COUNT(*) FROM media_bin WHERE path = ?', [$was]));
});
