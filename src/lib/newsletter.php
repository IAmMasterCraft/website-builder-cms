<?php
declare(strict_types=1);

/*
 * Addendum E3 (DE2): newsletter subscribers who are not members. Email only,
 * double opt-in: a sign-up is pending until the link in the confirmation
 * email is opened. Subscribers choose topics; campaigns go to "Newsletter
 * subscribers" (all, or one topic) through the existing campaign queue, with
 * the same one-click unsubscribe headers, suppression list and bounce and
 * complaint handling as every bulk email. A signed link opens the preference
 * centre (topics, unsubscribe, download or delete their data); no account.
 *
 * Part of the "Campaigns and newsletter" feature.
 */

const NEWSLETTER_CONFIRM_DAYS = 7;

function newsletter_on(): bool
{
    return feature_on('campaigns');
}

/** @return list<array> */
function newsletter_topics(): array
{
    return q_all('SELECT * FROM newsletter_topics ORDER BY sort, name');
}

/** Audience picker options: '' = every subscriber, else a topic id. @return array<string,string> */
function newsletter_topic_options(): array
{
    $out = ['' => 'All subscribers'];
    foreach (newsletter_topics() as $t) {
        $out[(string) $t['id']] = 'Topic: ' . $t['name'];
    }
    return $out;
}

/** Topic ids from a form, limited to real topics. @return list<int> */
function newsletter_topic_ids(mixed $raw): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? array_filter($raw, 'is_string') : []), static fn (int $i): bool => $i > 0)));
    if ($ids === []) {
        return [];
    }
    return array_map('intval', array_column(q_all('SELECT id FROM newsletter_topics WHERE id IN (' . db_placeholders(count($ids)) . ')', $ids), 'id'));
}

function subscriber_find_by_email(string $email): ?array
{
    return q_one('SELECT * FROM subscribers WHERE email = ?', [strtolower(trim($email))]);
}

/** @return list<int> */
function subscriber_topic_ids(int $subscriberId): array
{
    return array_map('intval', array_column(q_all('SELECT topic_id FROM subscriber_topics WHERE subscriber_id = ?', [$subscriberId]), 'topic_id'));
}

function subscriber_set_topics(int $subscriberId, array $topicIds): void
{
    q('DELETE FROM subscriber_topics WHERE subscriber_id = ?', [$subscriberId]);
    foreach ($topicIds as $tid) {
        q('INSERT IGNORE INTO subscriber_topics (subscriber_id, topic_id) VALUES (?, ?)', [$subscriberId, (int) $tid]);
    }
}

/** Names of topics, "General news and Events". */
function newsletter_topic_names(array $topicIds): string
{
    if ($topicIds === []) {
        return 'all our news';
    }
    $names = array_column(q_all('SELECT name FROM newsletter_topics WHERE id IN (' . db_placeholders(count($topicIds)) . ') ORDER BY sort, name', array_values($topicIds)), 'name');
    return byline_names(array_map(static fn (string $n): array => ['name' => $n], $names));
}

/**
 * Validate a sign-up. @return array{0:array{email:string, first_name:string, topics:list<int>}, 1:array<string,string>}
 */
function newsletter_validate(array $in): array
{
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $first = trim(preg_replace('/\s+/u', ' ', (string) ($in['first_name'] ?? '')) ?? '');
    $errors = [];
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (mb_strlen($first) > 80) {
        $errors['first_name'] = 'Use at most 80 characters.';
    }
    $topics = newsletter_topic_ids($in['topics'] ?? []);
    if ($topics === [] && isset($in['topics_present']) && newsletter_topics() !== []) {
        $errors['topics'] = 'Choose at least one topic.';
    }
    return [['email' => $email, 'first_name' => $first, 'topics' => $topics], $errors];
}

/**
 * Record a sign-up and send the confirmation (or, when the address is already
 * subscribed, a link to its preferences). The answer to the visitor is the same
 * either way, so the form never tells whether an address is on the list.
 * Returns what was done: 'confirm', 'manage' or 'limited' (no email sent).
 */
function newsletter_subscribe(array $v, string $source, ?int $now = null): string
{
    $now ??= time();
    $nowSql = gmdate('Y-m-d H:i:s', $now);
    $sub = subscriber_find_by_email($v['email']);
    $topics = $v['topics'] !== [] ? $v['topics'] : array_map('intval', array_column(q_all('SELECT id FROM newsletter_topics WHERE is_default = 1'), 'id'));
    if ($sub !== null && $sub['status'] === 'active') {
        if (!unsolicited_mail_allowed('newsletter_manage', $v['email'])) {
            return 'limited';
        }
        send_template_mail($v['email'], (string) $sub['first_name'], 'newsletter_manage', ['first_name' => $sub['first_name'] !== '' ? $sub['first_name'] : 'there', 'preferences_url' => newsletter_prefs_url($v['email'])]);
        return 'manage';
    }
    if (!unsolicited_mail_allowed('newsletter_confirm', $v['email'])) {
        return 'limited';
    }
    $token = bin2hex(random_bytes(32));
    $first = mb_substr($v['first_name'], 0, 80);
    $source = mb_substr($source, 0, 120);
    $ip = mb_substr(client_ip(), 0, 45);
    if ($sub === null) {
        $id = db_insert('subscribers', ['email' => $v['email'], 'first_name' => $first, 'status' => 'pending', 'source' => $source, 'confirm_hash' => hash('sha256', $token),
            'confirm_sent_at' => $nowSql, 'consent_ip' => $ip]);
        subscriber_set_topics($id, $topics);
    } else {
        // L6: a pending or unsubscribed address signs up again. Anyone can type
        // an address, so nothing on the record changes until the new link is
        // opened: the new name, topics and consent wait on the row.
        db_update('subscribers', (int) $sub['id'], ['confirm_hash' => hash('sha256', $token), 'confirm_sent_at' => $nowSql,
            'pending_changes' => json_encode(['first_name' => $first, 'topics' => $topics, 'source' => $source, 'consent_ip' => $ip], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }
    send_template_mail($v['email'], $v['first_name'], 'newsletter_confirm', [
        'first_name' => $v['first_name'] !== '' ? $v['first_name'] : 'there',
        'confirm_url' => base_url('/newsletter/confirm/' . $token),
        'topics' => newsletter_topic_names($topics),
        'days' => NEWSLETTER_CONFIRM_DAYS,
    ]);
    return 'confirm';
}

/** The pending subscriber a confirmation link belongs to (unexpired), or null. */
function newsletter_confirm_find(string $token, ?int $now = null): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $since = gmdate('Y-m-d H:i:s', ($now ?? time()) - NEWSLETTER_CONFIRM_DAYS * 86400);
    return q_one('SELECT * FROM subscribers WHERE confirm_hash = ? AND confirm_sent_at > ?', [hash('sha256', $token), $since]);
}

/** Opening the link: the subscriber becomes active and their own earlier opt-out is lifted. */
function newsletter_confirm(string $token, ?int $now = null): ?array
{
    $sub = newsletter_confirm_find($token, $now);
    if ($sub === null) {
        return null;
    }
    // L3: the link is spent by one conditional update, so two clicks at once confirm once.
    $spent = q("UPDATE subscribers SET status = 'active', confirm_hash = NULL, confirmed_at = ?, unsubscribed_at = NULL WHERE id = ? AND confirm_hash = ?",
        [gmdate('Y-m-d H:i:s', $now ?? time()), $sub['id'], hash('sha256', $token)])->rowCount();
    if ($spent !== 1) {
        return null;
    }
    $pending = json_decode((string) ($sub['pending_changes'] ?? ''), true);
    if (is_array($pending)) {
        $fields = ['pending_changes' => null, 'source' => (string) ($pending['source'] ?? $sub['source']), 'consent_ip' => (string) ($pending['consent_ip'] ?? $sub['consent_ip'])];
        if (($pending['first_name'] ?? '') !== '') {
            $fields['first_name'] = (string) $pending['first_name'];
        }
        db_update('subscribers', (int) $sub['id'], $fields);
        subscriber_set_topics((int) $sub['id'], newsletter_topic_ids(array_map('strval', (array) ($pending['topics'] ?? []))));
    }
    email_resubscribe((string) $sub['email']);
    // M1: links sent before this sign-up (perhaps to someone else's copy) stop working.
    email_token_rotate((string) $sub['email']);
    return q_one('SELECT * FROM subscribers WHERE id = ?', [$sub['id']]);
}

// ---- Preference centre ----------------------------------------------------------

/** The preference-centre link token: signed with the address's secret (M1), so deleting or re-confirming revokes it. */
function newsletter_prefs_token(string $email): string
{
    $email = strtolower(trim($email));
    return b64url($email) . '.' . substr(app_sign('newsletter-prefs|' . $email . '|' . email_token_secret($email)), 0, 32);
}

function newsletter_prefs_verify(string $token): ?string
{
    $parts = email_token_parts($token);
    if ($parts === null) {
        return null;
    }
    [$email, $sig] = $parts;
    $secret = email_token_secret_find($email);
    if ($secret === null) {
        return null;
    }
    return hash_equals(substr(app_sign('newsletter-prefs|' . $email . '|' . $secret['secret']), 0, 32), $sig) ? $email : null;
}

/**
 * M1: "email me a link to manage my preferences" (from the unsubscribe page).
 * Sent only to a newsletter subscriber, within the unsolicited-mail limits;
 * the visitor sees the same answer either way.
 */
function newsletter_send_manage_link(string $email): bool
{
    $sub = subscriber_find_by_email($email);
    if ($sub === null || !unsolicited_mail_allowed('newsletter_manage', $email)) {
        return false;
    }
    return send_template_mail($email, (string) $sub['first_name'], 'newsletter_manage', ['first_name' => $sub['first_name'] !== '' ? $sub['first_name'] : 'there', 'preferences_url' => newsletter_prefs_url($email)]);
}

function newsletter_prefs_url(string $email): string
{
    return base_url('/newsletter/preferences/' . newsletter_prefs_token($email));
}

/** Leaving the list: suppressed for every bulk email, and marked on the subscriber row. */
function subscriber_unsubscribe(string $email): void
{
    email_unsubscribe($email);
}

/** Called by email_unsubscribe(): keeps the subscriber row in step. */
function subscriber_mark_unsubscribed(string $email): void
{
    q("UPDATE subscribers SET status = 'unsubscribed', unsubscribed_at = UTC_TIMESTAMP(), confirm_hash = NULL WHERE email = ? AND status <> 'unsubscribed'", [strtolower($email)]);
}

/** Everything stored about a subscriber (data export). */
function subscriber_export(array $sub): array
{
    $topics = array_column(q_all('SELECT t.name FROM subscriber_topics st JOIN newsletter_topics t ON t.id = st.topic_id WHERE st.subscriber_id = ? ORDER BY t.sort, t.name', [$sub['id']]), 'name');
    $sup = email_suppression((string) $sub['email']);
    $sent = q_all('SELECT c.subject, r.status, r.sent_at FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id WHERE r.email = ? ORDER BY r.id', [$sub['email']]);
    return [
        'email' => $sub['email'], 'first_name' => $sub['first_name'], 'status' => $sub['status'], 'topics' => $topics,
        'signed_up_from' => $sub['source'], 'signed_up_at_utc' => $sub['created_at'], 'confirmed_at_utc' => $sub['confirmed_at'],
        'consent_ip' => $sub['consent_ip'], 'unsubscribed_at_utc' => $sub['unsubscribed_at'],
        'suppression' => $sup !== null ? ['reason' => $sup['reason'], 'since_utc' => $sup['created_at']] : null,
        'emails_sent' => array_map(static fn (array $r): array => ['subject' => $r['subject'], 'status' => $r['status'], 'sent_at_utc' => $r['sent_at']], $sent),
    ];
}

/**
 * Erase a subscriber: the row, their topics and their names in campaign
 * delivery rows. The address stays on the suppression list only when they had
 * unsubscribed or complained, so they are never mailed again by mistake.
 */
function subscriber_delete(int $id): void
{
    $sub = q_one('SELECT * FROM subscribers WHERE id = ?', [$id]);
    if ($sub === null) {
        return;
    }
    db_tx(static function () use ($sub): void {
        q('DELETE FROM subscribers WHERE id = ?', [$sub['id']]);
        // M1: preference and unsubscribe links already sent stop working.
        email_token_rotate((string) $sub['email']);
        if (q_val('SELECT id FROM users WHERE email = ?', [$sub['email']]) === null) {
            q("UPDATE campaign_recipients SET name = '', first_name = '' WHERE email = ? AND user_id IS NULL", [$sub['email']]);
            // Anything still waiting in the queue for them is not sent.
            q("UPDATE campaign_recipients SET status = 'suppressed', error = 'Not sent: the subscriber was deleted.' WHERE email = ? AND user_id IS NULL AND status = 'queued'", [$sub['email']]);
        }
    });
}

/** Cron: sign-ups never confirmed are removed after the link has expired. */
function newsletter_cleanup(?int $now = null): int
{
    $before = gmdate('Y-m-d H:i:s', ($now ?? time()) - (NEWSLETTER_CONFIRM_DAYS + 1) * 86400);
    // A re-sign-up never confirmed: its waiting changes and link lapse (L6).
    q("UPDATE subscribers SET confirm_hash = NULL, pending_changes = NULL WHERE status <> 'pending' AND (confirm_hash IS NOT NULL OR pending_changes IS NOT NULL) AND confirm_sent_at < ?", [$before]);
    return q("DELETE FROM subscribers WHERE status = 'pending' AND confirmed_at IS NULL AND COALESCE(confirm_sent_at, created_at) < ?", [$before])->rowCount();
}

/** @return array{pending:int, active:int, unsubscribed:int} */
function subscriber_counts(): array
{
    $out = ['pending' => 0, 'active' => 0, 'unsubscribed' => 0];
    foreach (q_all('SELECT status, COUNT(*) AS n FROM subscribers GROUP BY status') as $r) {
        $out[$r['status']] = (int) $r['n'];
    }
    return $out;
}

/** Admin list. @return array{rows:list<array>, total:int} */
function subscribers_admin_list(string $status, int $topic, string $q, int $page, int $per = 50): array
{
    $where = ['1=1'];
    $params = [];
    if (in_array($status, ['pending', 'active', 'unsubscribed'], true)) {
        $where[] = 's.status = ?';
        $params[] = $status;
    }
    if ($topic > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM subscriber_topics st WHERE st.subscriber_id = s.id AND st.topic_id = ?)';
        $params[] = $topic;
    }
    if ($q !== '') {
        $where[] = '(s.email LIKE ? OR s.first_name LIKE ?)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        array_push($params, $like, $like);
    }
    $sql = ' FROM subscribers s WHERE ' . implode(' AND ', $where);
    $total = (int) q_val('SELECT COUNT(*)' . $sql, $params);
    $rows = q_all('SELECT s.*, (SELECT GROUP_CONCAT(t.name ORDER BY t.sort, t.name SEPARATOR \', \') FROM subscriber_topics st JOIN newsletter_topics t ON t.id = st.topic_id WHERE st.subscriber_id = s.id) AS topic_names'
        . $sql . ' ORDER BY s.created_at DESC, s.id DESC LIMIT ' . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per), $params);
    return ['rows' => $rows, 'total' => $total];
}
