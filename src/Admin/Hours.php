<?php
declare(strict_types=1);

namespace Admin;

/**
 * E2: locations with their weekly opening hours and exceptions (holidays,
 * special hours). Shown by the "Hours and location" section, the booking
 * form and the LocalBusiness data in the page head. Content permission.
 */
final class Hours
{
    private static function find(int $id): array
    {
        $l = q_one('SELECT * FROM business_locations WHERE id = ?', [$id]);
        if ($l === null) {
            abort(404);
        }
        return $l;
    }

    public static function index(array $p): void
    {
        require_permission('content');
        $rows = [];
        foreach (q_all('SELECT * FROM business_locations ORDER BY sort, id') as $l) {
            $rows[] = ['location' => $l, 'status' => location_status((int) $l['id']), 'week' => location_week_rows((int) $l['id']), 'exceptions' => location_upcoming_exceptions((int) $l['id'], 60)];
        }
        render('admin/hours_index', ['title' => 'Opening hours', 'rows' => $rows], 'admin');
    }

    public static function create(array $p): void
    {
        require_permission('content');
        $old = take_old_input();
        render('admin/hours_form', ['title' => 'New location', 'l' => null, 'values' => $old['values'], 'errors' => $old['errors'], 'week' => [], 'exceptions' => []], 'admin');
    }

    public static function edit(array $p): void
    {
        require_permission('content');
        $l = self::find((int) $p['id']);
        $old = take_old_input();
        $today = (new \DateTimeImmutable('now', site_tz()))->format('Y-m-d');
        render('admin/hours_form', [
            'title' => $l['name'], 'l' => $l, 'values' => $old['values'], 'errors' => $old['errors'], 'week' => location_week((int) $l['id']),
            'exceptions' => q_all('SELECT * FROM hours_exceptions WHERE location_id = ? AND end_date >= ? ORDER BY start_date, id', [(int) $l['id'], $today]),
        ], 'admin');
    }

    /** @return array{0:array,1:array<string,string>,2:list<array>} details, errors, weekly rows */
    private static function fromInput(): array
    {
        $v = [
            'name' => input('name'), 'address' => mb_substr(trim(str_replace("\r\n", "\n", is_string($_POST['address'] ?? null) ? $_POST['address'] : '')), 0, 400),
            'phone' => input('phone'), 'email' => strtolower(input('email')), 'map_url' => input('map_url'), 'sort' => input('sort', '0'),
        ];
        $errors = [];
        if ($v['name'] === '' || mb_strlen($v['name']) > 160) {
            $errors['name'] = 'Enter a name, such as “Main shop” (up to 160 characters).';
        }
        if (mb_strlen($v['address']) > 300) {
            $errors['address'] = 'Keep the address under 300 characters.';
        }
        if (mb_strlen($v['phone']) > 40) {
            $errors['phone'] = 'Keep the phone number under 40 characters.';
        }
        if ($v['email'] !== '' && (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 190)) {
            $errors['email'] = 'Enter a valid email address, or leave it empty.';
        }
        if ($v['map_url'] !== '' && (safe_url($v['map_url']) === '' || !str_starts_with($v['map_url'], 'https://') || mb_strlen($v['map_url']) > 500)) {
            $errors['map_url'] = 'Enter a map link starting with https://, or leave it empty.';
        }
        $v['sort'] = (int) (preg_match('/^-?\d{1,6}$/', $v['sort']) ? $v['sort'] : 0);
        [$hourErrors, $rows] = location_hours_from_input($_POST);
        return [$v, $errors + $hourErrors, $rows];
    }

    /** Values to show again after an error: the details and the raw weekly inputs. */
    private static function remember(array $v, array $errors): void
    {
        foreach (array_keys(WEEKDAYS) as $wd) {
            foreach (['closed_' . $wd, 'opens_' . $wd . '_1', 'closes_' . $wd . '_1', 'opens_' . $wd . '_2', 'closes_' . $wd . '_2'] as $k) {
                $v[$k] = input($k);
            }
        }
        $v['_week_posted'] = '1';
        remember_input($v, $errors);
    }

    private static function saveWeek(int $id, array $rows): void
    {
        q('DELETE FROM opening_hours WHERE location_id = ?', [$id]);
        foreach ($rows as [$wd, $o, $c]) {
            db_insert('opening_hours', ['location_id' => $id, 'weekday' => $wd, 'opens' => $o, 'closes' => $c]);
        }
    }

    public static function store(array $p): void
    {
        csrf_check();
        require_permission('content');
        [$v, $errors, $rows] = self::fromInput();
        if ($errors) {
            self::remember($v, $errors);
            redirect('/admin/hours/new');
        }
        $id = db_tx(static function () use ($v, $rows): int {
            $id = db_insert('business_locations', $v);
            self::saveWeek($id, $rows);
            return $id;
        });
        audit('create', 'location', $id, $v['name']);
        flash('Location added. Add holidays and special hours below.');
        redirect('/admin/hours/' . $id);
    }

    public static function update(array $p): void
    {
        csrf_check();
        require_permission('content');
        $l = self::find((int) $p['id']);
        [$v, $errors, $rows] = self::fromInput();
        if ($errors) {
            self::remember($v, $errors);
            redirect('/admin/hours/' . $l['id']);
        }
        db_tx(static function () use ($l, $v, $rows): void {
            db_update('business_locations', (int) $l['id'], $v);
            self::saveWeek((int) $l['id'], $rows);
        });
        audit('update', 'location', (int) $l['id'], $v['name']);
        flash('Opening hours saved.');
        redirect('/admin/hours/' . $l['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('content');
        $l = self::find((int) $p['id']);
        q('DELETE FROM business_locations WHERE id = ?', [(int) $l['id']]);
        audit('delete', 'location', (int) $l['id'], (string) $l['name']);
        flash('Location deleted with its hours.');
        redirect('/admin/hours');
    }

    public static function addException(array $p): void
    {
        csrf_check();
        require_permission('content');
        $l = self::find((int) $p['id']);
        $start = input('start_date');
        $end = input('end_date') !== '' ? input('end_date') : $start;
        $label = input('label');
        $closed = input('closed', '1') !== '0';
        $opens = input('exc_opens');
        $closes = input('exc_closes');
        $errors = [];
        $valid = static fn (string $d): bool => ($x = \DateTimeImmutable::createFromFormat('!Y-m-d', $d)) !== false && $x->format('Y-m-d') === $d;
        if (!$valid($start)) {
            $errors['start_date'] = 'Enter the first day.';
        } elseif (!$valid($end) || $end < $start) {
            $errors['end_date'] = 'The last day must be on or after the first day.';
        } elseif ((new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days > 366) {
            $errors['end_date'] = 'Keep it to a year or less.';
        }
        if (mb_strlen($label) > 120) {
            $errors['label'] = 'Keep the label under 120 characters.';
        }
        if (!$closed && (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $opens) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $closes) || $opens === $closes)) {
            $errors['exc_opens'] = 'Enter the special opening and closing times (HH:MM), or choose Closed.';
        }
        if ($errors) {
            remember_input(['start_date' => $start, 'end_date' => input('end_date'), 'label' => $label, 'closed' => $closed ? '1' : '0', 'exc_opens' => $opens, 'exc_closes' => $closes], $errors);
            redirect('/admin/hours/' . $l['id'] . '#exceptions');
        }
        $id = db_insert('hours_exceptions', [
            'location_id' => (int) $l['id'], 'start_date' => $start, 'end_date' => $end, 'label' => $label, 'closed' => $closed ? 1 : 0,
            'opens' => $closed ? null : $opens . ':00', 'closes' => $closed ? null : $closes . ':00',
        ]);
        audit('create', 'hours_exception', $id, $l['name'] . ': ' . $start . ($end !== $start ? ' to ' . $end : '') . ($label !== '' ? ' ' . $label : ''));
        flash('Added. It shows on the site from today until its last day.');
        redirect('/admin/hours/' . $l['id'] . '#exceptions');
    }

    public static function deleteException(array $p): void
    {
        csrf_check();
        require_permission('content');
        $l = self::find((int) $p['id']);
        $x = q_one('SELECT * FROM hours_exceptions WHERE id = ? AND location_id = ?', [(int) $p['eid'], (int) $l['id']]);
        if ($x === null) {
            abort(404);
        }
        q('DELETE FROM hours_exceptions WHERE id = ?', [(int) $x['id']]);
        audit('delete', 'hours_exception', (int) $x['id'], $l['name'] . ': ' . $x['start_date']);
        flash('Removed.');
        redirect('/admin/hours/' . $l['id'] . '#exceptions');
    }
}
