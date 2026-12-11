<?php
declare(strict_types=1);

/*
 * Audiences for campaigns and notices (§5): all active members, a
 * membership type, a region, a custom field value, birthdays this month,
 * event registrants, groups, admins; H8: chapter coordinators (and chapter
 * admins), approved volunteers (optionally one area) and Officers, each for
 * the whole site or one chapter and the chapters below it.
 * Bulk email honours preferences: members only receive it with
 * "newsletters" switched on, and unsubscribed addresses are always skipped.
 */

function audience_types(): array
{
    return [
        'all_members' => 'All active members',
        'membership_type' => 'Members of one membership type',
        'location' => 'Members by location (where they live, origin, nationality…)',
        // G4: a chapter and the chapters below it (while chapters are on).
        'chapter' => 'Members of a chapter (and its local chapters)',
        'region' => 'Members in a region (as typed before the location lists)',
        'custom_field' => 'Members with a custom field value',
        'birthday_month' => 'Members with a birthday this month',
        'event' => 'People registered for an event',
        'groups' => 'Group accounts',
        'admins' => 'Admins',
        // H8: optionally limited to one chapter (and its local chapters); chapter admins must choose one of theirs.
        'coordinators' => 'Chapter coordinators and chapter admins',
        'volunteers' => 'Approved volunteers',
        'officers' => 'Officers',
        // E3: newsletter subscribers (not members), all or one topic. Campaigns only.
        'subscribers' => 'Newsletter subscribers',
    ];
}

function audience_default(): array
{
    return ['type' => 'all_members', 'value' => '', 'field_id' => 0];
}

/** @return array{0:array,1:array<string,string>} */
function audience_validate(array $in): array
{
    $type = (string) ($in['audience_type'] ?? $in['type'] ?? 'all_members');
    $a = ['type' => $type, 'value' => '', 'field_id' => 0];
    $errors = [];
    $s = member_settings();
    switch ($type) {
        case 'membership_type':
            $a['value'] = (string) ($in['audience_membership_type'] ?? $in['value'] ?? '');
            if (!in_array($a['value'], $s['types'], true)) {
                $errors['audience'] = 'Choose a membership type.';
            }
            break;
        case 'location':
            // C4: "slot|CC|admin1|admin2", e.g. members whose state of origin is Ekiti.
            $a['value'] = isset($in['audience_loc_slot'])
                ? geo_filter_encode((string) $in['audience_loc_slot'], strtoupper(trim((string) ($in['aud_loc_country'] ?? ''))), trim((string) ($in['aud_loc_state'] ?? '')), trim((string) ($in['aud_loc_area'] ?? '')))
                : (string) ($in['value'] ?? '');
            if (geo_filter_decode($a['value']) === null) {
                $errors['audience'] = 'Choose which location and at least a country from the lists.';
            }
            break;
        case 'chapter':
            $a['value'] = (string) (int) ($in['audience_chapter'] ?? $in['value'] ?? 0);
            if (chapter_find((int) $a['value']) === null) {
                $errors['audience'] = 'Choose a ' . chapter_word(false, true) . '.';
            }
            break;
        case 'region':
            // Older audiences: the region name members typed (members.region keeps it as a snapshot).
            $a['value'] = (string) ($in['audience_region'] ?? $in['value'] ?? '');
            if ($a['value'] === '' || q_val('SELECT 1 FROM members WHERE region = ? LIMIT 1', [$a['value']]) === null) {
                $errors['audience'] = 'Choose a region.';
            }
            break;
        case 'custom_field':
            $a['field_id'] = (int) ($in['audience_field_id'] ?? $in['field_id'] ?? 0);
            $a['value'] = trim((string) ($in['audience_field_value'] ?? $in['value'] ?? ''));
            if (q_val("SELECT id FROM custom_fields WHERE id = ? AND applies_to = 'member'", [$a['field_id']]) === null) {
                $errors['audience'] = 'Choose a custom field.';
            } elseif ($a['value'] === '' || mb_strlen($a['value']) > 200) {
                $errors['audience'] = 'Enter the field value to match.';
            }
            break;
        case 'subscribers':
            $a['value'] = (string) ($in['audience_topic'] ?? $in['value'] ?? '');
            if ($a['value'] !== '' && !array_key_exists($a['value'], newsletter_topic_options())) {
                $errors['audience'] = 'Choose a newsletter topic.';
            }
            break;
        case 'event':
            $a['value'] = (string) (int) ($in['audience_event_id'] ?? $in['value'] ?? 0);
            if (q_val('SELECT id FROM events WHERE id = ?', [(int) $a['value']]) === null) {
                $errors['audience'] = 'Choose an event.';
            }
            break;
        case 'coordinators':
        case 'volunteers':
        case 'officers':
            // H8: '' = the whole site; otherwise a chapter (with the chapters below it).
            $raw = (string) ($in['audience_scope_chapter'] ?? $in['value'] ?? '');
            $a['value'] = $raw === '' || $raw === '0' ? '' : (string) (int) $raw;
            if ($a['value'] !== '' && chapter_find((int) $a['value']) === null) {
                $errors['audience'] = 'Choose a ' . chapter_word(false, true) . '.';
            }
            if ($type === 'volunteers') {
                $a['field_id'] = (int) ($in['audience_area'] ?? $in['field_id'] ?? 0);
                if ($a['field_id'] > 0 && volunteer_area($a['field_id']) === null) {
                    $errors['audience'] = 'Choose a volunteering area.';
                }
                if (!feature_on('volunteering')) {
                    $errors['audience'] = 'Choose who should receive this.';
                }
            }
            if ($type === 'coordinators' && !feature_on('branches')) {
                $errors['audience'] = 'Choose who should receive this.';
            }
            break;
        case 'all_members':
        case 'birthday_month':
        case 'groups':
        case 'admins':
            break;
        default:
            $a = audience_default();
            $errors['audience'] = 'Choose who should receive this.';
    }
    return [$a, $errors];
}

function audience_decode(?string $json): array
{
    $a = json_decode((string) $json, true);
    if (!is_array($a) || !array_key_exists((string) ($a['type'] ?? ''), audience_types())) {
        return audience_default();
    }
    return ['type' => (string) $a['type'], 'value' => (string) ($a['value'] ?? ''), 'field_id' => (int) ($a['field_id'] ?? 0)];
}

function audience_label(array $a): string
{
    return match ($a['type']) {
        'membership_type' => 'Members: ' . $a['value'],
        'region' => 'Members in ' . $a['value'],
        'chapter' => ($c = chapter_find((int) $a['value'])) !== null ? 'Members of ' . $c['name'] . ' (and its local ' . chapter_word(true, true) . ')' : 'Members of a ' . chapter_word(false, true),
        'location' => ($f = geo_filter_decode($a['value'])) !== null ? 'Members by ' . geo_filter_label($f) : 'Members by location',
        'custom_field' => 'Members where ' . (string) (q_val('SELECT label FROM custom_fields WHERE id = ?', [$a['field_id']]) ?? 'field') . ' = ' . $a['value'],
        'event' => 'Registered for ' . (string) (q_val('SELECT title FROM events WHERE id = ?', [(int) $a['value']]) ?? 'an event'),
        'subscribers' => $a['value'] === '' ? 'All newsletter subscribers' : 'Newsletter subscribers: ' . (string) (q_val('SELECT name FROM newsletter_topics WHERE id = ?', [(int) $a['value']]) ?? 'a topic'),
        'coordinators' => 'Chapter coordinators and chapter admins' . audience_chapter_suffix($a),
        'volunteers' => 'Approved volunteers' . ($a['field_id'] > 0 ? ' in ' . (string) (q_val('SELECT name FROM volunteer_areas WHERE id = ?', [$a['field_id']]) ?? 'an area') : '') . audience_chapter_suffix($a),
        'officers' => 'Officers' . audience_chapter_suffix($a),
        default => audience_types()[$a['type']] ?? 'Unknown audience',
    };
}

/** H8: " of Lagos State (and its local chapters)" for an audience limited to a chapter, '' for the whole site. */
function audience_chapter_suffix(array $a): string
{
    if ($a['value'] === '' || (int) $a['value'] <= 0) {
        return '';
    }
    $c = chapter_find((int) $a['value']);
    return $c !== null ? ' of ' . $c['name'] . ' (and its local ' . chapter_word(true, true) . ')' : ' of a ' . chapter_word(false, true);
}

/**
 * H8: the chapters an audience covers: null = the whole site, else the
 * chosen chapter and every chapter below it ([] when it no longer exists).
 * @return list<int>|null
 */
function audience_chapter_ids(array $a): ?array
{
    if ($a['value'] === '' || (int) $a['value'] <= 0) {
        return null;
    }
    return chapter_find((int) $a['value']) !== null ? chapter_descendant_ids((int) $a['value']) : [];
}

/**
 * SELECT for an audience with columns user_id, email, first_name, last_name, prefs, is_member.
 * @return array{0:string,1:list<mixed>}
 */
function audience_sql(array $a, ?DateTimeImmutable $now = null): array
{
    $member = "SELECT u.id AS user_id, u.email, m.first_name, m.last_name, m.prefs, 1 AS is_member
                 FROM users u JOIN members m ON m.user_id = u.id WHERE u.role = 'member' AND u.status = 'active'";
    switch ($a['type']) {
        case 'membership_type':
            return [$member . ' AND m.membership_type = ?', [$a['value']]];
        case 'region':
            return [$member . ' AND m.region = ?', [$a['value']]];
        case 'chapter':
            $ids = chapter_descendant_ids((int) $a['value']);
            return $ids === [] ? [$member . ' AND 1 = 0', []] : [$member . ' AND m.chapter_id IN (' . db_placeholders(count($ids)) . ')', $ids];
        case 'location':
            $f = geo_filter_decode($a['value']);
            if ($f === null) {
                return [$member . ' AND 1 = 0', []];
            }
            [$cond, $params] = geo_filter_sql($f);
            return [$member . ' AND ' . $cond, $params];
        case 'custom_field':
            return [$member . ' AND EXISTS (SELECT 1 FROM member_field_values v WHERE v.member_id = m.id AND v.field_id = ? AND v.value = ?)', [$a['field_id'], $a['value']]];
        case 'birthday_month':
            $month = (int) ($now ?? new DateTimeImmutable('now', utc()))->setTimezone(site_tz())->format('n');
            return [$member . ' AND m.birth_month = ?', [$month]];
        case 'event':
            return ["SELECT r.user_id, r.email, r.name AS first_name, '' AS last_name, m.prefs, IF(m.id IS NULL, 0, 1) AS is_member
                       FROM event_registrations r LEFT JOIN users u ON u.id = r.user_id LEFT JOIN members m ON m.user_id = r.user_id
                      WHERE r.event_id = ? AND r.status <> 'cancelled' AND r.email <> '' AND (u.id IS NULL OR u.status = 'active')", [(int) $a['value']]];
        case 'groups':
            return ["SELECT u.id AS user_id, u.email, COALESCE(NULLIF(g.contact_person, ''), u.display_name) AS first_name, '' AS last_name, NULL AS prefs, 0 AS is_member
                       FROM users u LEFT JOIN groups_orgs g ON g.user_id = u.id WHERE u.role = 'group' AND u.status = 'active'", []];
        case 'subscribers':
            // Confirmed subscribers only (double opt-in); suppressed addresses are left out by audience_resolve().
            $sql = "SELECT NULL AS user_id, s.email, s.first_name, '' AS last_name, NULL AS prefs, 0 AS is_member FROM subscribers s WHERE s.status = 'active'";
            return $a['value'] === '' ? [$sql, []] : [$sql . ' AND EXISTS (SELECT 1 FROM subscriber_topics st WHERE st.subscriber_id = s.id AND st.topic_id = ?)', [(int) $a['value']]];
        case 'admins':
            return ["SELECT u.id AS user_id, u.email, u.display_name AS first_name, '' AS last_name, NULL AS prefs, 0 AS is_member
                       FROM users u WHERE u.role IN ('super_admin','admin') AND u.status = 'active'", []];
        case 'officers':
        case 'volunteers':
            // H8: Officers (DH1) or members with an approved volunteer application (optionally in one area), as members: their preferences apply.
            $ids = audience_chapter_ids($a);
            $sql = $member . ($a['type'] === 'officers' ? ' AND m.officer = 1' : " AND EXISTS (SELECT 1 FROM volunteer_applications va WHERE va.member_id = m.id AND va.status = 'approved'" . ($a['field_id'] > 0 ? ' AND va.area_id = ?' : '') . ')');
            $params = $a['type'] === 'volunteers' && $a['field_id'] > 0 ? [$a['field_id']] : [];
            if ($ids !== null) {
                $sql .= $ids === [] ? ' AND 1 = 0' : ' AND m.chapter_id IN (' . db_placeholders(count($ids)) . ')';
                array_push($params, ...$ids);
            }
            return [$sql, $params];
        case 'coordinators':
            return audience_coordinators_sql(audience_chapter_ids($a));
        default:
            return [$member, []];
    }
}

/**
 * H8: the coordinators named on published chapters (the email of the
 * published coordinator leader; else, when a coordinator's name is typed,
 * the chapter's email only if it is an active account's address, since a
 * chapter admin can set the chapter email to anything) and the active
 * chapter admins of those chapters. A coordinator whose email is a
 * member's account counts as that member (their email preferences apply).
 * @param list<int>|null $chapterIds null = every chapter
 * @return array{0:string,1:list<mixed>}
 */
function audience_coordinators_sql(?array $chapterIds): array
{
    if ($chapterIds === []) {
        return ["SELECT NULL AS user_id, '' AS email, '' AS first_name, '' AS last_name, NULL AS prefs, 0 AS is_member FROM DUAL WHERE 1 = 0", []];
    }
    $in = $chapterIds === null ? '' : ' IN (' . db_placeholders(count($chapterIds)) . ')';
    $ids = $chapterIds ?? [];
    $asMember = static fn (string $email, string $name): string => "SELECT u2.id AS user_id, $email AS email, $name AS first_name, '' AS last_name, m2.prefs, IF(m2.id IS NULL, 0, 1) AS is_member";
    $sql = '(' . $asMember('l.email', 'l.name') . "
               FROM branches b JOIN leaders l ON l.id = b.coordinator_leader_id
               LEFT JOIN users u2 ON u2.email = l.email LEFT JOIN members m2 ON m2.user_id = u2.id AND u2.role = 'member'
              WHERE " . published_sql('b') . ' AND ' . published_sql('l') . " AND l.email IS NOT NULL AND l.email <> '' AND (u2.id IS NULL OR u2.status = 'active')" . ($in !== '' ? ' AND b.id' . $in : '') . ')
         UNION ALL (' . $asMember('b.email', 'b.contact_person') . "
               FROM branches b
               JOIN users u2 ON u2.email = b.email AND u2.status = 'active' LEFT JOIN members m2 ON m2.user_id = u2.id AND u2.role = 'member'
              WHERE " . published_sql('b') . " AND b.coordinator_leader_id IS NULL AND b.contact_person <> '' AND b.email IS NOT NULL AND b.email <> ''" . ($in !== '' ? ' AND b.id' . $in : '') . ")
         UNION ALL (SELECT u.id AS user_id, u.email, u.display_name AS first_name, '' AS last_name, NULL AS prefs, 0 AS is_member
               FROM users u WHERE u.role = 'admin' AND u.status = 'active' AND u.scoped = 1
                AND EXISTS (SELECT 1 FROM admin_chapters ac WHERE ac.user_id = u.id" . ($in !== '' ? ' AND ac.chapter_id' . $in : '') . '))';
    return [$sql, [...$ids, ...$ids, ...$ids]];
}

/**
 * Who receives a bulk email (campaign, notice copy). Deduplicated by email.
 * $essential: an essential membership notice (members receive it whatever
 * their newsletter preference; suppressed addresses are still left out).
 * @return array{recipients:list<array{user_id:?int,email:string,name:string,first_name:string}>, excluded:int, total:int}
 */
function audience_resolve(array $a, bool $bulk = true, ?DateTimeImmutable $now = null, bool $essential = false): array
{
    [$sql, $params] = audience_sql($a, $now);
    $suppressed = array_flip(array_column(q_all('SELECT email FROM email_suppressions'), 'email'));
    $seen = [];
    $out = [];
    $excluded = 0;
    foreach (q_all($sql, $params) as $r) {
        $email = strtolower(trim((string) $r['email']));
        if ($email === '' || isset($seen[$email]) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $seen[$email] = true;
        // Essential membership notices (A2) skip the newsletter preference but never suppressed addresses.
        if ($bulk && (isset($suppressed[$email]) || (!$essential && (int) $r['is_member'] === 1 && !member_pref($r, 'newsletters')))) {
            $excluded++;
            continue;
        }
        $first = trim((string) $r['first_name']);
        $out[] = [
            'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
            'email' => $email,
            'name' => trim($first . ' ' . (string) $r['last_name']),
            'first_name' => $first !== '' ? explode(' ', $first)[0] : '',
        ];
    }
    return ['recipients' => $out, 'excluded' => $excluded, 'total' => count($seen)];
}

/** Is this user in the audience (for dashboard notices; preferences do not apply)? */
function audience_includes_user(array $a, int $userId, ?DateTimeImmutable $now = null): bool
{
    [$sql, $params] = audience_sql($a, $now);
    $params[] = $userId;
    return q_val('SELECT 1 FROM (' . $sql . ') x WHERE x.user_id = ? LIMIT 1', $params) !== null;
}

/** Options for the audience picker. Notices go to accounts, so they leave out newsletter subscribers. */
function audience_choices(bool $subscribers = true): array
{
    $s = member_settings();
    $types = audience_types();
    if (!$subscribers || !newsletter_on()) {
        unset($types['subscribers']);
    }
    if (!feature_on('branches')) {
        unset($types['chapter']);
    } else {
        $types['chapter'] = 'Members of a ' . chapter_word(false, true) . ' (and its local ' . chapter_word(true, true) . ')';
    }
    // H8: the new audiences while their features are on.
    if (!feature_on('branches')) {
        unset($types['coordinators']);
    } else {
        $types['coordinators'] = chapter_word(false) . ' coordinators and ' . chapter_word(false, true) . ' admins';
    }
    if (!feature_on('volunteering')) {
        unset($types['volunteers']);
    }
    if (!feature_on('membership')) {
        unset($types['officers']);
    }
    if (admin_is_scoped()) {
        // G5: a chapter admin sends only to the members of their chapters; H8: and to the new audiences inside them.
        $types = ['chapter' => 'Members of one of your ' . chapter_word(true, true) . ' (and its local ' . chapter_word(true, true) . ')']
            + array_intersect_key($types, ['coordinators' => 1, 'volunteers' => 1, 'officers' => 1]);
    }
    $scoped = admin_is_scoped();
    if ($scoped) {
        // The other pickers are not offered, so their lists are not sent either.
        return ['topics' => [], 'types' => $types, 'membership_types' => [], 'regions' => [], 'location_slots' => geo_filter_slots(), 'chapters' => scope_chapter_options(), 'fields' => [], 'events' => [],
            'areas' => isset($types['volunteers']) ? array_column(volunteer_areas(), 'name', 'id') : [], 'scoped' => true];
    }
    return [
        'topics' => newsletter_topic_options(),
        'types' => $types,
        'membership_types' => $s['types'],
        'regions' => array_column(q_all("SELECT DISTINCT region FROM members WHERE region IS NOT NULL AND region <> '' ORDER BY region LIMIT 200"), 'region'),
        'location_slots' => geo_filter_slots(),
        'chapters' => feature_on('branches') ? scope_chapter_options() : [],
        'fields' => q_all("SELECT id, label, type, options FROM custom_fields WHERE applies_to = 'member' ORDER BY sort, label"),
        'events' => q_all('SELECT id, title, start_at FROM events ORDER BY start_at DESC LIMIT 60'),
        'areas' => isset($types['volunteers']) ? array_column(volunteer_areas(), 'name', 'id') : [],
        'scoped' => false,
    ];
}
