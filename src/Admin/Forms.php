<?php
declare(strict_types=1);

namespace Admin;

/** J1: build forms, read and export what people sent. Needs communications; not for chapter admins (see scope_route_patterns()). */
final class Forms
{
    private static function find(int $id): array
    {
        return form_find($id) ?? abort(404);
    }

    private static function findEntry(array $p): array
    {
        return q_one('SELECT e.*, u.display_name FROM form_entries e LEFT JOIN users u ON u.id = e.user_id WHERE e.id = ? AND e.form_id = ?', [(int) $p['item'], (int) $p['id']]) ?? abort(404);
    }

    public static function index(array $p): void
    {
        require_permission('communications');
        render('admin/forms', ['title' => 'Forms', 'rows' => q_all('SELECT f.*, COUNT(e.id) AS answers, COALESCE(SUM(e.id IS NOT NULL AND e.read_at IS NULL), 0) AS unread, MAX(e.created_at) AS last_at
            FROM forms f LEFT JOIN form_entries e ON e.form_id = f.id GROUP BY f.id ORDER BY f.created_at DESC, f.id DESC')], 'admin');
    }

    public static function create(array $p): void
    {
        require_permission('communications');
        self::form(null, ['status' => 'open', 'access' => 'public', 'notify' => '1', 'retention_months' => '24'], form_starter_questions(), []);
    }

    public static function edit(array $p): void
    {
        require_permission('communications');
        $form = self::find((int) $p['id']);
        self::form($form, $form, form_questions($form), []);
    }

    /** @param list<array> $questions stored questions, or the posted rows when something needs fixing */
    private static function form(?array $form, array $values, array $questions, array $errors, int $status = 200): void
    {
        foreach ($questions as &$q) {
            if (is_array($q['options'] ?? null)) {
                $q['options'] = implode("\n", $q['options']);
            }
        }
        unset($q);
        render('admin/form_edit', ['title' => $form !== null ? $form['title'] : 'New form', 'form' => $form, 'values' => $values, 'questions' => $questions, 'errors' => $errors], 'admin', $status);
    }

    public static function store(array $p): void
    {
        csrf_check();
        self::save(null, require_permission('communications'));
    }

    public static function update(array $p): void
    {
        csrf_check();
        $user = require_permission('communications');
        self::save(self::find((int) $p['id']), $user);
    }

    private static function save(?array $form, array $user): void
    {
        $v = [];
        foreach (['title', 'slug', 'intro', 'status', 'closes_on', 'closed_message', 'access', 'submit_label', 'success_message', 'privacy_note', 'notify_email', 'notify', 'retention_months'] as $k) {
            $v[$k] = str_replace("\r\n", "\n", input($k));
        }
        $errors = [];
        if ($v['title'] === '' || mb_strlen($v['title']) > 160) {
            $errors['title'] = 'Give the form a title (up to 160 characters).';
        }
        foreach (['intro' => 2000, 'closed_message' => 300, 'submit_label' => 40, 'success_message' => 500, 'privacy_note' => 500] as $k => $max) {
            if (mb_strlen($v[$k]) > $max) {
                $errors[$k] = 'Keep this under ' . number_format($max) . ' characters.';
            }
        }
        if (!in_array($v['status'], ['open', 'closed'], true)) {
            $errors['status'] = 'Choose open or closed.';
        }
        if (!in_array($v['access'], ['public', 'members'], true)) {
            $errors['access'] = 'Choose who may answer.';
        }
        if ($v['closes_on'] !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v['closes_on'], $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
            $errors['closes_on'] = 'Enter a date, or leave this empty.';
        }
        if ($v['notify_email'] !== '' && (!filter_var($v['notify_email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['notify_email']) > 190)) {
            $errors['notify_email'] = 'Enter a valid email address.';
        }
        if (!ctype_digit($v['retention_months']) || !isset(FORM_RETENTION_CHOICES[(int) $v['retention_months']])) {
            $errors['retention_months'] = 'Choose how long answers are kept.';
        }
        [$questions, $rowErrors] = form_questions_from_input($_POST['q'] ?? null);
        $errors += $rowErrors;
        if ($errors) {
            $rows = is_array($_POST['q'] ?? null) ? array_filter($_POST['q'], 'is_array') : [];
            $rows = array_filter($rows, static fn (array $r): bool => array_filter([$r['label'] ?? '', $r['hint'] ?? '', $r['options'] ?? ''], static fn (mixed $x): bool => is_string($x) && trim($x) !== '') !== []);
            $rows = array_map(static fn (array $r): array => array_map(static fn (mixed $x): string => is_string($x) ? $x : '', $r), $rows);
            self::form($form, $v, $rows, $errors, 422);
            return;
        }
        $slug = slugify($v['slug'] !== '' ? $v['slug'] : $v['title'], 100);
        $row = [
            'title' => $v['title'], 'slug' => unique_slug('forms', $slug !== '' ? $slug : 'form', $form !== null ? (int) $form['id'] : null), 'intro' => $v['intro'],
            'fields' => json_encode($questions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'status' => $v['status'], 'closes_on' => $v['closes_on'] !== '' ? $v['closes_on'] : null, 'closed_message' => $v['closed_message'], 'access' => $v['access'],
            'submit_label' => $v['submit_label'], 'success_message' => $v['success_message'], 'privacy_note' => $v['privacy_note'],
            'notify_email' => $v['notify_email'], 'notify' => $v['notify'] === '1' ? 1 : 0, 'retention_months' => (int) $v['retention_months'],
        ];
        if ($form === null) {
            $id = db_insert('forms', $row + ['created_by' => (int) $user['id']]);
            audit('create', 'form', $id, $v['title']);
            flash('Form saved. To show it on a page, add the “Form” section in the page builder and choose it there.');
        } else {
            $id = (int) $form['id'];
            db_update('forms', $id, $row);
            audit('update', 'form', $id, $v['title']);
            if ($row['slug'] !== $form['slug']) {
                redirect_save(form_url($form), form_url($row), 301, true, (int) $user['id']); // shared links keep working
            }
            flash('Form saved.');
        }
        redirect('/admin/forms/' . $id);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('communications');
        $form = self::find((int) $p['id']);
        $n = form_delete((int) $form['id']);
        audit('delete', 'form', (int) $form['id'], $form['title'] . ' (' . pluralise($n, 'answer') . ')');
        flash('Form deleted' . ($n > 0 ? ' with ' . pluralise($n, 'answer') : '') . '.');
        redirect('/admin/forms');
    }

    public static function answers(array $p): void
    {
        require_permission('communications');
        $form = self::find((int) $p['id']);
        $unread = query_param('show') === 'unread';
        $where = 'form_id = ?' . ($unread ? ' AND read_at IS NULL' : '');
        $pg = paging(30);
        $counts = q_one('SELECT COUNT(*) AS total, COALESCE(SUM(read_at IS NULL), 0) AS unread FROM form_entries WHERE form_id = ?', [$form['id']]);
        render('admin/form_answers', ['title' => 'Answers: ' . $form['title'], 'form' => $form, 'unread' => $unread, 'counts' => $counts, 'page' => $pg['page'], 'per' => $pg['per'],
            'rows' => q_all("SELECT * FROM form_entries WHERE $where ORDER BY id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", [$form['id']])], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('communications');
        $form = self::find((int) $p['id']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $form['slug'] . '-answers-' . gmdate('Ymd') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        $n = -1;
        foreach (form_csv_rows($form) as $row) {
            fputcsv($out, array_map(csv_safe(...), $row), ',', '"', '');
            $n++;
        }
        fclose($out);
        audit('export', 'form', (int) $form['id'], $form['title'] . ': ' . pluralise(max(0, $n), 'answer') . ' as CSV');
    }

    public static function answer(array $p): void
    {
        require_permission('communications');
        $form = self::find((int) $p['id']);
        $entry = self::findEntry($p);
        $files = [];
        foreach (attachments_for('form_entry', (int) $entry['id']) as $a) {
            $files[(int) $a['media_id']] = $a;
        }
        render('admin/form_answer', ['title' => 'Answer: ' . $form['title'], 'form' => $form, 'entry' => $entry, 'files' => $files], 'admin');
    }

    /** POST: mark read or unread (the page marks itself read through this with JavaScript). */
    public static function read(array $p): void
    {
        csrf_check();
        require_permission('communications');
        $entry = self::findEntry($p);
        $unread = input('unread') === '1';
        q('UPDATE form_entries SET read_at = ' . ($unread ? 'NULL' : 'COALESCE(read_at, UTC_TIMESTAMP())') . ' WHERE id = ?', [$entry['id']]);
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            json_out(['ok' => true]);
        }
        flash($unread ? 'Marked as unread.' : 'Marked as read.');
        redirect('/admin/forms/' . $entry['form_id'] . '/answers' . ($unread ? '' : '/' . $entry['id']));
    }

    public static function deleteAnswer(array $p): void
    {
        csrf_check();
        require_permission('communications');
        $entry = self::findEntry($p);
        form_entries_delete([(int) $entry['id']]);
        audit('delete', 'form_entry', (int) $entry['id'], 'answer to ' . (string) q_val('SELECT title FROM forms WHERE id = ?', [$entry['form_id']]));
        flash('Answer deleted.');
        redirect('/admin/forms/' . $entry['form_id'] . '/answers');
    }
}
