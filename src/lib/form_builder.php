<?php
declare(strict_types=1);

/*
 * Addendum J1: the form builder. A form is a list of questions kept as JSON
 * in `forms`; every question has a permanent id, so renaming or moving it
 * never changes what was answered before. An entry (form_entries) keeps the
 * wording of each question as it was when it was sent. What a visitor sends
 * is checked against the saved form, never against the post. Files are
 * private attachments of the entry (record type form_entry).
 */

/** Question types: key => label in the editor. 'info' asks nothing. */
const FORM_FIELD_TYPES = [
    'text' => 'Short text', 'textarea' => 'Long text', 'email' => 'Email', 'tel' => 'Phone', 'number' => 'Number', 'date' => 'Date',
    'select' => 'Dropdown', 'radio' => 'One choice', 'checks' => 'Several choices', 'tick' => 'Tick box', 'file' => 'File upload', 'info' => 'Heading and text',
];
const FORM_CHOICE_TYPES = ['select', 'radio', 'checks'];
const FORM_MAX_FIELDS = 40;
const FORM_MAX_FILES = ATTACHMENT_MAX_FILES;
const FORM_MAX_OPTIONS = 60;
/** Longest answers. */
const FORM_TEXT_MAX = 300;
const FORM_LONG_MAX = 5000;
/** Answers one network address may send to one form per hour, and files the whole site takes per day. */
const FORM_ANSWERS_PER_HOUR = 10;
const FORM_FILES_PER_DAY = 200;
const FORM_FILES_PER_ADDRESS = 30; // a day, so that one visitor cannot use up everyone's
const FORM_TRIES_PER_HOUR = 60; // per network address, all forms, wrong ones included
/** Emails about new answers per form and hour: the rest wait in the admin area, marked unread. */
const FORM_NOTICES_PER_HOUR = 30;
const FORM_RETENTION_CHOICES = [3 => '3 months', 6 => '6 months', 12 => '1 year', 24 => '2 years', 36 => '3 years', 60 => '5 years', 84 => '7 years', 0 => 'Until I delete them'];

// ---- Forms ------------------------------------------------------------------

function form_find(int $id): ?array
{
    return $id > 0 ? q_one('SELECT * FROM forms WHERE id = ?', [$id]) : null;
}

function form_find_slug(string $slug): ?array
{
    return q_one('SELECT * FROM forms WHERE slug = ?', [$slug]);
}

function form_url(array $form): string
{
    return '/forms/' . $form['slug'];
}

/** The questions of a stored form; anything that is not a known question is skipped. @return list<array{id:string,type:string,label:string,hint:string,required:bool,options:list<string>}> */
function form_questions(array $form): array
{
    $list = json_decode((string) $form['fields'], true);
    $out = [];
    foreach (is_array($list) ? $list : [] as $f) {
        if (!is_array($f) || !isset(FORM_FIELD_TYPES[$f['type'] ?? '']) || !is_string($f['id'] ?? null)) {
            continue;
        }
        $out[] = ['id' => $f['id'], 'type' => $f['type'], 'label' => (string) ($f['label'] ?? ''), 'hint' => (string) ($f['hint'] ?? ''),
            'required' => !empty($f['required']), 'options' => array_values(array_filter((array) ($f['options'] ?? []), 'is_string'))];
    }
    return $out;
}

function form_question_id(): string
{
    return 'q' . bin2hex(random_bytes(4));
}

/** What a new form starts with. */
function form_starter_questions(): array
{
    $q = static fn (string $type, string $label): array => ['id' => form_question_id(), 'type' => $type, 'label' => $label, 'hint' => '', 'required' => true, 'options' => []];
    return [$q('text', 'Your name'), $q('email', 'Email'), $q('textarea', 'Your message')];
}

/** For the page section's list of forms. @return array<string,string> */
function form_options(): array
{
    $out = ['' => 'Choose a form'];
    foreach (q_all('SELECT id, title, status FROM forms ORDER BY title, id') as $f) {
        $out[(string) $f['id']] = $f['title'] . ($f['status'] === 'closed' ? ' (closed)' : '');
    }
    return $out;
}

/** May this user build forms and read answers? Not for chapter admins: forms belong to the whole site. */
function form_can_manage(?array $user): bool
{
    return feature_on('forms') && user_can($user, 'communications') && !admin_is_scoped($user);
}

/** Start of the ids in a form's markup, with its number on this page: ids stay unique when a page shows one form twice. @return array{0:string,1:int} */
function form_dom_prefix(int $formId): array
{
    static $shown = [];
    $n = $shown[$formId] = ($shown[$formId] ?? 0) + 1;
    return ['fm' . $formId . ($n > 1 ? '-' . $n : ''), $n];
}

/** Attachment check: who may open a file sent with an answer. */
function form_entry_can_view_id(int $entryId, ?array $user): bool
{
    return form_can_manage($user) && q_val('SELECT 1 FROM form_entries WHERE id = ?', [$entryId]) !== null;
}

/** Answers nobody has opened yet (0 for people who may not read them). */
function form_unread_count(?array $user): int
{
    return form_can_manage($user) ? (int) q_val('SELECT COUNT(*) FROM form_entries WHERE read_at IS NULL') : 0;
}

/**
 * Questions from the editor's rows, in the order of their position numbers.
 * Rows left empty are ignored, ticked ones removed. Ids are kept only when
 * they look like ours and are used once.
 * @return array{0:list<array>, 1:array<string,string>} questions; errors by "row index.field"
 */
function form_questions_from_input(mixed $rows): array
{
    $errors = [];
    $found = [];
    $seen = [];
    $text = static fn (array $r, string $k): string => is_string($r[$k] ?? null) ? trim($r[$k]) : '';
    $n = 0;
    foreach (is_array($rows) ? $rows : [] as $i => $r) {
        if (!is_array($r) || $text($r, 'remove') === '1') {
            continue;
        }
        $type = $text($r, 'type');
        [$label, $hint, $optionText] = [$text($r, 'label'), $text($r, 'hint'), $text($r, 'options')];
        if ($label === '' && $hint === '' && $optionText === '') {
            continue;
        }
        $i = (string) $i;
        if (!isset(FORM_FIELD_TYPES[$type])) {
            $errors[$i . '.type'] = 'Choose the kind of question.';
            continue;
        }
        if ($label === '' || mb_strlen($label) > 200) {
            $errors[$i . '.label'] = 'Write the question (up to 200 characters).';
        }
        if (mb_strlen($hint) > ($type === 'info' ? 1000 : 300)) {
            $errors[$i . '.hint'] = 'Keep this under ' . ($type === 'info' ? '1,000' : '300') . ' characters.';
        }
        $options = [];
        if (in_array($type, FORM_CHOICE_TYPES, true)) {
            $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $optionText) ?: []), static fn (string $l): bool => $l !== '')));
            if (count($lines) < 2 && $type !== 'checks' || $lines === []) {
                $errors[$i . '.options'] = $type === 'checks' ? 'Write at least one choice.' : 'Write at least two choices, one per line.';
            } elseif (count($lines) > FORM_MAX_OPTIONS || max(array_map('mb_strlen', $lines)) > 150) {
                $errors[$i . '.options'] = 'At most ' . FORM_MAX_OPTIONS . ' choices, each up to 150 characters.';
            }
            $options = $lines;
        }
        $id = $text($r, 'id');
        if (!preg_match('/^q[a-f0-9]{8}$/', $id) || isset($seen[$id])) {
            $id = form_question_id();
        }
        $seen[$id] = true;
        $pos = $text($r, 'pos');
        $found[] = [is_numeric($pos) ? (float) $pos : 1000.0 + $n, $n++, ['id' => $id, 'type' => $type, 'label' => $label, 'hint' => $hint, 'required' => $type !== 'info' && $text($r, 'required') === '1', 'options' => $options]];
    }
    usort($found, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    $questions = array_column($found, 2);
    if ($errors === []) {
        if (count($questions) > FORM_MAX_FIELDS) {
            $errors['questions'] = 'A form can have up to ' . FORM_MAX_FIELDS . ' questions.';
        } elseif (count(array_filter($questions, static fn (array $q): bool => $q['type'] === 'file')) > FORM_MAX_FILES) {
            $errors['questions'] = 'A form can ask for up to ' . FORM_MAX_FILES . ' files.';
        } elseif (array_filter($questions, static fn (array $q): bool => $q['type'] !== 'info') === []) {
            $errors['questions'] = 'Add at least one question.';
        }
    }
    return [$questions, $errors];
}

/** Delete a form with its answers and their files. */
function form_delete(int $id): int
{
    $media = [];
    $n = db_tx(static function () use ($id, &$media): int {
        $ids = array_map('intval', array_column(q_all('SELECT id FROM form_entries WHERE form_id = ? FOR UPDATE', [$id]), 'id'));
        form_entries_remove($ids, $media);
        q('DELETE FROM forms WHERE id = ?', [$id]);
        return count($ids);
    });
    attachments_purge_media($media);
    return $n;
}

// ---- Taking answers -----------------------------------------------------------

/** Why a form takes no answers from this visitor: null, 'closed' or 'members'. */
function form_closed_to(array $form, ?array $viewer, ?DateTimeImmutable $now = null): ?string
{
    $today = ($now ?? new DateTimeImmutable('now'))->setTimezone(site_tz())->format('Y-m-d');
    if ($form['status'] !== 'open' || ($form['closes_on'] !== null && $form['closes_on'] < $today)) {
        return 'closed';
    }
    return $form['access'] === 'members' && !viewer_is_member($viewer) ? 'members' : null;
}

/**
 * Check what was sent against the saved questions.
 * $isUpload: false for local files (tests).
 * @return array{errors:array<string,string>, old:array<string,mixed>, answers:list<array>, uploads:array<string,array>}
 */
function form_check_answers(array $questions, array $post, array $files, bool $isUpload = true): array
{
    $errors = $old = $answers = $uploads = [];
    foreach ($questions as $q) {
        $id = $q['id'];
        if ($q['type'] === 'info') {
            continue;
        }
        if ($q['type'] === 'file') {
            $list = is_array($files[$id] ?? null) ? media_files_list($files[$id]) : [];
            if ($list === []) {
                if ($q['required']) {
                    $errors[$id] = 'Choose a file.';
                }
                continue;
            }
            [$checked, $problem] = attachments_validate(array_slice($list, 0, 1), 0, $isUpload);
            if ($problem !== null) {
                $errors[$id] = $problem;
                continue;
            }
            $uploads[$id] = $checked[0];
            $answers[] = ['id' => $id, 'type' => 'file', 'label' => $q['label'], 'value' => mb_substr(basename((string) $checked[0]['name']), 0, 200)];
            continue;
        }
        if ($q['type'] === 'checks') {
            $sent = array_values(array_filter((array) ($post[$id] ?? []), 'is_string'));
            $value = array_values(array_intersect($q['options'], $sent));
            $old[$id] = $value;
            if (count($value) !== count(array_unique($sent))) {
                $errors[$id] = 'Choose from the answers shown.';
            } elseif ($value === [] && $q['required']) {
                $errors[$id] = 'Choose at least one answer.';
            } elseif ($value !== []) {
                $answers[] = ['id' => $id, 'type' => 'checks', 'label' => $q['label'], 'value' => $value];
            }
            continue;
        }
        $v = is_string($post[$id] ?? null) ? trim(str_replace("\r\n", "\n", $post[$id])) : '';
        $v = mb_check_encoding($v, 'UTF-8') ? $v : '';
        $old[$id] = mb_substr($v, 0, FORM_LONG_MAX);
        if ($v === '') {
            if ($q['required']) {
                $errors[$id] = match ($q['type']) {
                    'select', 'radio' => 'Choose an answer.', 'tick' => 'Tick this box to go on.', 'date' => 'Enter a date.', 'number' => 'Enter a number.', default => 'Please answer this.',
                };
            }
            continue;
        }
        $problem = match ($q['type']) {
            'text' => mb_strlen($v) > FORM_TEXT_MAX ? 'Keep this under ' . FORM_TEXT_MAX . ' characters.' : null,
            'textarea' => mb_strlen($v) > FORM_LONG_MAX ? 'Keep this under ' . number_format(FORM_LONG_MAX) . ' characters.' : null,
            'email' => !filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 190 ? 'Enter a valid email address.' : null,
            'tel' => !preg_match('/^[0-9+()\-.\s\/x]{5,40}$/i', $v) ? 'Enter a phone number.' : null,
            'number' => !preg_match('/^-?\d{1,15}([.,]\d{1,6})?$/', $v) ? 'Enter a number, without words or spaces.' : null,
            'date' => !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? 'Enter a date.' : null,
            'select', 'radio' => !in_array($v, $q['options'], true) ? 'Choose from the answers shown.' : null,
            'tick' => $v !== '1' ? 'Tick the box or leave it empty.' : null,
            default => 'This question cannot be answered.',
        };
        if ($problem !== null) {
            $errors[$id] = $problem;
            continue;
        }
        $answers[] = ['id' => $id, 'type' => $q['type'], 'label' => $q['label'], 'value' => $q['type'] === 'tick' ? 'Yes' : $v];
    }
    return ['errors' => $errors, 'old' => $old, 'answers' => $answers, 'uploads' => $uploads];
}

/**
 * Save checked answers with their files. The files are written first and
 * taken away again when the entry cannot be saved.
 */
function form_entry_store(array $form, array $checked, ?int $userId, bool $isUpload = true): int
{
    $ids = array_keys($checked['uploads']);
    $media = $ids === [] ? [] : array_combine($ids, attachments_store_media(array_values($checked['uploads']), $userId, $isUpload));
    $answers = $checked['answers'];
    foreach ($answers as &$a) {
        if (isset($media[$a['id']])) {
            $a['media'] = $media[$a['id']];
        }
    }
    unset($a);
    try {
        return db_tx(static function () use ($form, $answers, $media, $userId): int {
            $entry = db_insert('form_entries', ['form_id' => (int) $form['id'], 'user_id' => $userId, 'answers' => json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            attachments_link('form_entry', $entry, array_values($media), $userId);
            return $entry;
        });
    } catch (Throwable $e) {
        attachments_discard_media(array_values($media));
        throw $e;
    }
}

/**
 * Claim room for files sent by visitors: the day's limits (the whole site, one
 * network address) and the disk. Null: no room; else the hits, for rate_release().
 * @return ?list<int>
 */
function form_files_take(int $n, string $ip): ?array
{
    if ($n === 0) {
        return [];
    }
    $free = function_exists('disk_free_space') ? disk_free_space(BASE) : false;
    if ($free !== false && $free < ALERT_FREE_BYTES) {
        error_log('Form files refused: the server is almost full');
        return null;
    }
    $own = rate_take('form-files:' . $ip, FORM_FILES_PER_ADDRESS, 86400, $n);
    if ($own === null) {
        return null;
    }
    $all = rate_take('form-files', FORM_FILES_PER_DAY, 86400, $n);
    if ($all === null) {
        rate_release($own);
        error_log('Form files refused: the limit of ' . FORM_FILES_PER_DAY . ' a day was reached');
        return null;
    }
    return [...$own, ...$all];
}

/** Tell the organisation that an answer came. What it says stays in the admin area. */
function form_notify(array $form, int $entryId): bool
{
    $to = (string) $form['notify_email'] !== '' ? (string) $form['notify_email'] : (string) setting('contact.email', '');
    $bucket = 'form-notice:' . $form['id'];
    if ((int) $form['notify'] !== 1 || $to === '' || rate_limited($bucket, FORM_NOTICES_PER_HOUR, 3600)) {
        return false;
    }
    rate_hit($bucket);
    return send_template_mail($to, (string) setting('site.name'), 'form_answer', ['form_title' => (string) $form['title'], 'entry_url' => base_url('/admin/forms/' . $form['id'] . '/answers/' . $entryId)]);
}

// ---- Reading answers ----------------------------------------------------------

/** @return list<array{id:string,type:string,label:string,value:string|list<string>,media?:int}> */
function form_entry_answers(array $entry): array
{
    $list = json_decode((string) $entry['answers'], true);
    return array_values(array_filter(is_array($list) ? $list : [], static fn (mixed $a): bool => is_array($a) && isset($a['id'], $a['label'], $a['value'])));
}

/** One answer as plain text. */
function form_answer_text(array $a): string
{
    if (is_array($a['value'])) {
        return implode(', ', array_map('strval', $a['value']));
    }
    if (($a['type'] ?? '') === 'date' && ($d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $a['value'])) !== false) {
        return $d->format('j F Y');
    }
    return (string) $a['value'];
}

/** The first short answers, for lists. */
function form_entry_summary(array $entry): string
{
    $parts = [];
    foreach (form_entry_answers($entry) as $a) {
        if (!in_array($a['type'] ?? '', ['tick', 'file'], true)) {
            $parts[] = mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', form_answer_text($a))), 0, 60, '…');
        }
        if (count($parts) === 3) {
            break;
        }
    }
    return implode(', ', $parts);
}

/** The entry's email address, for a reply link ('' when none was asked). */
function form_entry_email(array $entry): string
{
    foreach (form_entry_answers($entry) as $a) {
        if (($a['type'] ?? '') === 'email') {
            return (string) $a['value'];
        }
    }
    return '';
}

/**
 * CSV rows, header first: one column per question, those of today first,
 * then the ones that were removed but still have answers.
 * @return Generator<list<string>>
 */
function form_csv_rows(array $form): Generator
{
    $columns = [];
    foreach (form_questions($form) as $q) {
        if ($q['type'] !== 'info') {
            $columns[$q['id']] = $q['label'];
        }
    }
    $pages = static function () use ($form): Generator {
        for ($last = 0; ; ) {
            $rows = q_all('SELECT * FROM form_entries WHERE form_id = ? AND id > ? ORDER BY id LIMIT 500', [(int) $form['id'], $last]);
            yield from $rows;
            if (count($rows) < 500) {
                return;
            }
            $last = (int) end($rows)['id'];
        }
    };
    foreach ($pages() as $row) {
        foreach (form_entry_answers($row) as $a) {
            $columns[$a['id']] ??= $a['label'] . ' (removed question)';
        }
    }
    yield ['Sent', ...array_values($columns)];
    foreach ($pages() as $row) {
        $by = [];
        foreach (form_entry_answers($row) as $a) {
            $by[$a['id']] = ($a['type'] ?? '') === 'date' ? (string) $a['value'] : form_answer_text($a);
        }
        yield [fmt_date((string) $row['created_at'], 'Y-m-d H:i'), ...array_map(static fn (string $id): string => $by[$id] ?? '', array_map('strval', array_keys($columns)))];
    }
}

// ---- Removing answers -----------------------------------------------------------

/** Delete entries inside the caller's transaction; $media collects the files to purge after the commit. @param list<int> $ids @param list<int> $media */
function form_entries_remove(array $ids, array &$media): void
{
    foreach (array_chunk($ids, 500) as $part) {
        array_push($media, ...attachments_media_of('form_entry', $part));
        $in = db_placeholders(count($part));
        q("DELETE FROM record_attachments WHERE record_type = 'form_entry' AND record_id IN ($in)", $part);
        q("DELETE FROM form_entries WHERE id IN ($in)", $part);
    }
}

/** Delete entries and their files. @param list<int> $ids */
function form_entries_delete(array $ids): void
{
    $media = [];
    db_tx(static function () use ($ids, &$media): void {
        form_entries_remove($ids, $media);
    });
    attachments_purge_media($media);
}

/** Cron, nightly: answers past their form's limit, files included. Runs even while the feature is off. */
function cron_form_retention(?int $now = null): string
{
    $n = 0;
    foreach (q_all('SELECT id, retention_months FROM forms WHERE retention_months > 0') as $f) {
        $cut = (new DateTimeImmutable('@' . ($now ?? time())))->modify('-' . (int) $f['retention_months'] . ' months')->format('Y-m-d H:i:s');
        do {
            $ids = array_map('intval', array_column(q_all('SELECT id FROM form_entries WHERE form_id = ? AND created_at < ? ORDER BY id LIMIT 200', [(int) $f['id'], $cut]), 'id'));
            form_entries_delete($ids);
            $n += count($ids);
        } while (count($ids) === 200);
    }
    return pluralise($n, 'answer') . ' removed';
}

/** What a member sent while logged in, for their data export. @return list<array> */
function form_entries_export(int $userId): array
{
    return array_map(static fn (array $r): array => ['form' => (string) $r['title'], 'sent_at' => (string) $r['created_at'],
        'answers' => array_map(static fn (array $a): array => ['question' => (string) $a['label'], 'answer' => form_answer_text($a)], form_entry_answers($r))],
        q_all('SELECT e.answers, e.created_at, f.title FROM form_entries e JOIN forms f ON f.id = e.form_id WHERE e.user_id = ? ORDER BY e.id', [$userId]));
}

/** An account is going: its answers go too (inside the caller's transaction). @return list<int> media to purge after the commit */
function form_account_purge(int $userId): array
{
    $media = [];
    form_entries_remove(array_map('intval', array_column(q_all('SELECT id FROM form_entries WHERE user_id = ?', [$userId]), 'id')), $media);
    return $media;
}
