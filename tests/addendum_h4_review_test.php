<?php
declare(strict_types=1);

// Fixes from the review of Addendum H stage 3 (made in stage 4). Uses helpers
// of addendum_h4_test.php (h4_on, h4_clean, h4_member, h4_member_row),
// addendum_h2_test.php (h2_on, h2_clean, h2_proposal, h2_report),
// addendum_h1_test.php (h1_member) and addendum_e_test.php (e_reset).

/** A second and third connection to the test database (mysqli: its async queries let one wait while the other goes on). */
function h4r_conn(): mysqli
{
    $c = (array) config('db');
    $m = new mysqli((string) $c['host'], (string) $c['user'], (string) $c['pass'], (string) $c['name'], (int) ($c['port'] ?? 3306));
    $m->set_charset('utf8mb4');
    $m->query('SET SESSION innodb_lock_wait_timeout = 5');
    return $m;
}

/** Inline the parameters of a db_counter_sql() statement for mysqli (test values only). */
function h4r_sql(mysqli $m, string $sql, array $params): string
{
    foreach ($params as $v) {
        $pos = strpos($sql, '?');
        $sql = substr_replace($sql, is_int($v) ? (string) $v : "'" . $m->real_escape_string((string) $v) . "'", (int) $pos, 1);
    }
    return $sql;
}

/** Wait for an async query on $m; returns the MySQL error number (0 = it worked). */
function h4r_reap(mysqli $m): int
{
    $links = $errors = $rejects = [$m];
    mysqli::poll($links, $errors, $rejects, 10);
    try {
        $r = $m->reap_async_query();
        if ($r instanceof mysqli_result) {
            $r->free();
        }
        return 0;
    } catch (mysqli_sql_exception $e) {
        return (int) $e->getCode();
    }
}

test('H4 review 1: the old INSERT IGNORE + FOR UPDATE pattern deadlocks two transactions; db_counter_lock() makes the second wait instead', function (): void {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    q("DELETE FROM number_sequences WHERE scope = 'h4r'");
    q("INSERT INTO number_sequences (scope, period, `last_value`) VALUES ('h4r', '2026', 0)");
    $a = h4r_conn();
    $b = h4r_conn();
    try {
        // Before the fix: both take a shared lock, then both ask for an exclusive one.
        $a->begin_transaction();
        $b->begin_transaction();
        $a->query("INSERT IGNORE INTO number_sequences (scope, period, `last_value`) VALUES ('h4r', '2026', 0)");
        $b->query("INSERT IGNORE INTO number_sequences (scope, period, `last_value`) VALUES ('h4r', '2026', 0)");
        $a->query("SELECT `last_value` FROM number_sequences WHERE scope = 'h4r' AND period = '2026' FOR UPDATE", MYSQLI_ASYNC);
        usleep(200_000);
        $bErr = 0;
        try {
            $b->query("SELECT `last_value` FROM number_sequences WHERE scope = 'h4r' AND period = '2026' FOR UPDATE");
        } catch (mysqli_sql_exception $e) {
            $bErr = (int) $e->getCode();
        }
        if ($bErr === 0) {
            $b->rollback(); // B went first after A was chosen as the victim
        }
        $aErr = h4r_reap($a);
        same(true, in_array(1213, [$aErr, $bErr], true), 'the old pattern deadlocks (errors ' . $aErr . ', ' . $bErr . ')');
        $a->rollback();
        $b->rollback();

        // After the fix: A locks exclusively at once, B waits and then gets the next number.
        [$insert, $select] = db_counter_sql('number_sequences', ['scope', 'period'], '`last_value`');
        $a->begin_transaction();
        $b->begin_transaction();
        $a->query(h4r_sql($a, $insert, ['h4r', '2026', 0]));
        $b->query(h4r_sql($b, $insert, ['h4r', '2026', 0]), MYSQLI_ASYNC);
        usleep(200_000);
        $res = $a->query(h4r_sql($a, $select, ['h4r', '2026']));
        same(0, (int) $res->fetch_row()[0]);
        $a->query("UPDATE number_sequences SET `last_value` = 1 WHERE scope = 'h4r' AND period = '2026'");
        $a->commit();
        same(0, h4r_reap($b), 'B waited and went on');
        $res = $b->query(h4r_sql($b, $select, ['h4r', '2026']));
        same(1, (int) $res->fetch_row()[0], 'B sees A’s number');
        $b->query("UPDATE number_sequences SET `last_value` = 2 WHERE scope = 'h4r' AND period = '2026'");
        $b->commit();
        same(2, (int) q_val("SELECT `last_value` FROM number_sequences WHERE scope = 'h4r'"));
    } finally {
        $a->close();
        $b->close();
        mysqli_report(MYSQLI_REPORT_OFF);
        q("DELETE FROM number_sequences WHERE scope = 'h4r'");
    }
});

test('H4 review 1: every number sequence uses db_counter_lock(); it creates a missing row; db_tx_retry() runs again after a deadlock', function (): void {
    foreach (['src/lib/members.php', 'src/lib/certificates.php', 'src/lib/payments.php', 'src/lib/chapters.php'] as $f) {
        $src = (string) file_get_contents(BASE . '/' . $f);
        ok(!preg_match('/INSERT IGNORE INTO (number_sequences|receipt_sequences)|INSERT IGNORE INTO settings[^;]*chapters\.recalc/', $src), "$f has no INSERT IGNORE before a FOR UPDATE");
    }
    q("DELETE FROM number_sequences WHERE scope = 'h4r2'");
    same(0, db_tx(static fn (): int => db_counter_lock('number_sequences', ['scope' => 'h4r2', 'period' => 'all'], '`last_value`')));
    same('0', (string) q_val("SELECT `last_value` FROM number_sequences WHERE scope = 'h4r2'"), 'created at 0');
    throws(LogicException::class, static fn () => db_counter_lock('number_sequences', ['scope' => 'h4r2', 'period' => 'all'], '`last_value`'));
    throws(InvalidArgumentException::class, static fn () => db_tx(static fn () => db_counter_lock('number_sequences; DROP', ['scope' => 'x'], '`last_value`')));
    q("DELETE FROM number_sequences WHERE scope = 'h4r2'");
    // Member numbers, receipt numbers and certificate numbers still count up.
    $n1 = db_tx(static fn (): string => member_issue_number('member'));
    $n2 = db_tx(static fn (): string => member_issue_number('member'));
    ok($n1 !== $n2, 'two member numbers');
    $r1 = db_tx(static fn (): string => payment_next_receipt_number(new DateTimeImmutable('2031-05-01', utc())));
    $r2 = db_tx(static fn (): string => payment_next_receipt_number(new DateTimeImmutable('2031-05-01', utc())));
    same(['RCP-2031-00001', 'RCP-2031-00002'], [$r1, $r2]);
    q('DELETE FROM receipt_sequences WHERE seq_year = 2031');
    // A retried transaction: the first try dies of a deadlock, the second commits.
    $tries = 0;
    $out = db_tx_retry(static function () use (&$tries): string {
        $tries++;
        if ($tries === 1) {
            $e = new PDOException('Deadlock found');
            $e->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];
            throw $e;
        }
        return 'done';
    });
    same(['done', 2], [$out, $tries]);
    $e = new PDOException('other');
    $e->errorInfo = ['23000', 1062, 'Duplicate'];
    $tries = 0;
    throws(PDOException::class, static function () use ($e, &$tries): void {
        db_tx_retry(static function () use ($e, &$tries): void {
            $tries++;
            throw $e;
        });
    });
    same(1, $tries, 'other errors are not retried');
    contains('db_tx_retry(', (string) file_get_contents(BASE . '/src/lib/certificates.php'), 'membership certificates are created with a retry');
});

test('H4 review 2: certificate signature images open only for admins with the members permission', function (): void {
    h4_on();
    $sig = fixture_image_media(null, 'private');
    q("UPDATE media SET folder = 'certificates' WHERE id = ?", [$sig]);
    media_forget($sig);
    $m = media_find($sig);
    $withMembers = fixture_admin('admin', ['members']);
    $without = fixture_admin('admin', ['content']);
    act_as($withMembers);
    ok(media_can_view($m, current_user()), 'an admin with members opens it');
    act_as($without);
    ok(!media_can_view($m, current_user()), 'an admin without members does not');
    $w = g5_world();
    act_as($w['admin']);
    ok(media_can_view($m, current_user()), 'a chapter admin with members (who prints) still does');
    act_as(fixture_member());
    ok(!media_can_view($m, current_user()), 'members never');
    act_as(null);
    e_reset();
});

test('H4 review 3: regenerating the card code also revokes the membership certificate’s QR code', function (): void {
    h4_clean();
    h4_on();
    [, $mid] = h4_member();
    $cert = certificate_for_member(h4_member_row($mid));
    $oldCode = (string) $cert['code'];
    same('valid', certificate_lookup((string) $cert['number'], $oldCode)['state']);
    $oldCard = (string) h4_member_row($mid)['card_code'];
    card_regenerate($mid);
    $new = q_one('SELECT * FROM certificates WHERE id = ?', [(int) $cert['id']]);
    ok((string) $new['code'] !== $oldCode && (string) $new['code'] !== '', 'a new certificate code');
    same((string) $cert['number'], (string) $new['number'], 'the number stays');
    ok((string) h4_member_row($mid)['card_code'] !== $oldCard, 'the card code changed too');
    ok((string) $new['code'] !== (string) h4_member_row($mid)['card_code'], 'the two codes stay separate');
    same('invalid', certificate_lookup((string) $cert['number'], $oldCode)['state'], 'the old QR code is no longer valid');
    same('valid', certificate_lookup((string) $cert['number'], (string) $new['code'])['state']);
    contains('Regenerate', (string) file_get_contents(BASE . '/docs/manager-guide/certificates.md'));
    contains('page not found', (string) file_get_contents(BASE . '/docs/manager-guide/certificates.md'));
    h4_clean();
    e_reset();
});

test('H4 review 4: the certificate seal and signature images count as used (settings:certificates)', function (): void {
    $seal = fixture_image_media();
    $sig = fixture_image_media(null, 'private');
    $loose = fixture_image_media();
    setting_set('certificates', ['seal_media_id' => $seal, 'sig2_media_id' => $sig]);
    $refs = media_references($seal);
    same(['settings:certificates'], array_column($refs, 'table'));
    same('Certificate seal', media_usage($seal)[0][0]);
    same('Certificate signature', media_usage($sig)[0][0]);
    same([], media_usage($loose));
    same(null, media_required_visibility($sig), 'a private signature never changes visibility');
    setting_set('certificates', []);
    same([], media_usage($seal));
});

test('H4 review 5: deleting a proposal or a report removes the rows in one transaction and the files after it', function (): void {
    h2_clean();
    h2_on();
    [$uid] = h1_member();
    $pid = h2_proposal($uid, [], ['pdf']);
    $file = attachments_for('proposal', $pid)[0];
    $path = (string) media_file_path(media_find((int) $file['media_id']));
    ok(is_file($path));
    // A failure after the rows are gone (a trigger refusing the delete) keeps everything.
    q('CREATE TRIGGER h4r_block BEFORE DELETE ON proposals FOR EACH ROW SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'blocked\'');
    try {
        throws(PDOException::class, static fn () => proposal_delete($pid));
    } finally {
        q('DROP TRIGGER h4r_block');
    }
    ok(is_file($path), 'the file is still there after the rollback');
    same(1, attachments_count('proposal', $pid), 'and still attached');
    proposal_delete($pid);
    media_forget((int) $file['media_id']);
    ok(!is_file($path) && media_find((int) $file['media_id']) === null, 'gone after a delete that commits');
    same(null, q_val('SELECT id FROM proposals WHERE id = ?', [$pid]));
    $w = fixture_admin('admin', ['reports']);
    $rid = h2_report($w, [], ['png']);
    $rfile = attachments_for('report', $rid)[0];
    report_delete($rid);
    media_forget((int) $rfile['media_id']);
    same(null, media_find((int) $rfile['media_id']));
    same(0, (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'report' AND record_id = ?", [$rid]));
    h2_clean();
    e_reset();
});
