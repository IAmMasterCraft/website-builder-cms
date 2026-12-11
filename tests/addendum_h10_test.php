<?php
declare(strict_types=1);

// H10: the member CSV import takes an optional `joined` date, so members brought
// over from an old system keep their "member since" (certificate, admin, export).

test('H10 member_import_joined: past dates at local noon, bad or future dates refused', function (): void {
    same(null, member_import_joined(''));
    same(null, member_import_joined('  '));
    $utc = member_import_joined('2018-03-14');
    ok(is_string($utc), 'a past date is accepted');
    same('2018-03-14', utc_to_local((string) $utc)?->format('Y-m-d'), 'the local date is kept');
    same('12:00', utc_to_local((string) $utc)?->format('H:i'), 'noon, so no day shift');
    same('2018-03-14 09:30:00', member_import_joined('2018-03-14 09:30:00'), 'an export value (UTC with time) is kept as it is');
    same('2018-03-14 09:30:00', member_import_joined('2018-03-14 09:30'));
    foreach (['2018-02-30', '14/03/2018', '2018-3-14', '1899-12-31', 'yesterday', '2018-03-14T10:00', '2018-03-14 25:00'] as $bad) {
        same(false, member_import_joined($bad), $bad);
    }
    $tomorrow = (new DateTimeImmutable('now', site_tz()))->modify('+1 day')->format('Y-m-d');
    same(false, member_import_joined($tomorrow), 'no future dates');
    $today = (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
    ok(is_string(member_import_joined($today)), 'today is fine');
});

test('H10 import sets the join date on new members only, and refuses a bad one', function (): void {
    $tag = bin2hex(random_bytes(3));
    $old = "h10-old-$tag@example.test";
    $none = "h10-none-$tag@example.test";
    $bad = "h10-bad-$tag@example.test";
    $csv = "email,first_name,last_name,joined\n$old,Olu,Old,2018-03-14\n$none,Nne,New,\n$bad,Bad,Date,14/03/2018\n";
    $rep = members_import_csv(fixture_file($csv, 'csv'));
    same([2, 1], [$rep['created'], $rep['skipped']], json_encode($rep));
    contains('joined', implode(' ', $rep['errors']));
    same(null, q_val('SELECT id FROM users WHERE email = ?', [$bad]), 'the bad row made no account');

    $m = q_one('SELECT m.*, u.created_at AS user_created FROM members m JOIN users u ON u.id = m.user_id WHERE u.email = ?', [$old]);
    foreach (['created_at', 'verified_at', 'user_created'] as $col) {
        same('2018-03-14', utc_to_local((string) $m[$col])?->format('Y-m-d'), $col);
    }
    same('2018-03-14', certificate_join_date($m), 'the certificate shows the old date');
    $today = (new DateTimeImmutable('now', site_tz()))->format('Y-m-d');
    $n = q_one('SELECT m.* FROM members m JOIN users u ON u.id = m.user_id WHERE u.email = ?', [$none]);
    same($today, certificate_join_date($n), 'no joined value: today');

    // Update mode leaves an existing member's join date alone.
    $rep = members_import_csv(fixture_file("email,first_name,last_name,joined\n$old,Olu,Changed,2020-01-01\n", 'csv'), true);
    same(1, $rep['updated'], json_encode($rep));
    $again = q_one('SELECT m.* FROM members m JOIN users u ON u.id = m.user_id WHERE u.email = ?', [$old]);
    same('Changed', $again['last_name']);
    same('2018-03-14', certificate_join_date($again), 'join date unchanged by an update');

    // The export reads it back, so an export can be re-imported elsewhere.
    $rows = members_csv_rows([]);
    $col = array_search('joined', $rows[0], true);
    ok($col !== false, 'export has a joined column');
    $mine = array_values(array_filter($rows, static fn (array $r): bool => in_array($old, $r, true)));
    same(1, count($mine));
    ok(str_starts_with((string) $mine[0][$col], '2018-03-14'), 'export shows the old date: ' . $mine[0][$col]);
});
