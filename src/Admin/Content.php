<?php
declare(strict_types=1);

namespace Admin;

use Core\UploadException;

/** Generic list/create/edit/delete for every type in content_types(). */
final class Content
{
    private static function type(array $p): array
    {
        $types = content_types();
        if (!isset($types[$p['type']])) {
            abort(404);
        }
        return $types[$p['type']];
    }

    /** An item by id; 404 when missing or (G5) outside a chapter admin's chapters. */
    private static function find(array $type, int $id): array
    {
        $row = content_find($type, $id);
        if ($row === null) {
            abort(404);
        }
        scope_require_row($type, $row);
        return $row;
    }

    public static function index(array $p): void
    {
        $type = self::type($p);
        require_permission($type['permission']);
        self::list($type);
    }

    /** The introduction of a public list page (events, services, FAQ). It may be empty. */
    public static function saveIntro(array $p): void
    {
        csrf_check();
        $type = self::type($p);
        require_permission($type['permission']);
        // Site-wide wording: not for chapter admins (their routes exclude it too).
        if (!isset(list_intro_defaults()[$type['key']]) || admin_is_scoped(current_user())) {
            abort(404);
        }
        $text = (string) preg_replace('/\s+/u', ' ', input('introduction'));
        if (mb_strlen($text) > 300) {
            self::list($type, $text, 'Keep the introduction under 300 characters.', 422);
            return;
        }
        setting_set('lists.' . $type['key'] . '_intro', $text);
        audit('update', 'settings', null, 'introduction of ' . list_intro_defaults()[$type['key']][0]);
        flash($text === '' ? 'Introduction removed.' : 'Introduction saved.');
        redirect('/admin/' . $type['key']);
    }

    private static function list(array $type, ?string $intro = null, ?string $introError = null, int $status = 200): void
    {
        if ($type['key'] === 'groups' && feature_on('partner_tools')) {
            $type['columns']['referrals'] = 'Referrals'; // H7: verified groups that registered through this group's share link
        }
        $filters = ['q' => mb_substr(query_param('q'), 0, 100)];
        foreach (array_keys($type['filters']) as $k) {
            $filters[$k] = query_param($k);
        }
        $page = max(1, input_int('page', 1, true));
        $list = content_admin_list($type, $filters, $page, 25);
        self::preloadListMedia($type, $list['rows']);
        render('admin/content_index', [
            'title' => $type['plural'],
            'type' => $type,
            'rows' => $list['rows'],
            'cells' => admin_list_cells($type, $list['rows']),
            'filter_options' => array_map(static fn ($o): array => is_string($o) ? field_options(['options' => $o]) : $o, $type['filters']),
            'total' => $list['total'],
            'page' => $page,
            'per' => 25,
            'filters' => $filters,
            'intro' => isset(list_intro_defaults()[$type['key']]) && !admin_is_scoped(current_user()) ? $intro ?? list_intro($type['key']) : null,
            'intro_error' => $introError,
        ], 'admin', $status);
    }

    private static function preloadListMedia(array $type, array $rows): void
    {
        foreach (['cover_media_id', 'photo_media_id', 'logo_media_id'] as $col) {
            if (content_field($type, $col) !== null) {
                media_preload(array_column($rows, $col));
            }
        }
    }

    public static function create(array $p): void
    {
        $type = self::type($p);
        require_permission($type['permission']);
        $values = [];
        foreach ($type['fields'] as $f) {
            $values[$f['name']] = field_default($f);
        }
        if ($type['key'] === 'leaders' && query_param('group') !== '') {
            $values['group_id'] = query_param('group');
        }
        if ($type['key'] === 'episodes' && query_param('show') !== '') {
            $values['show_id'] = query_param('show');
        }
        self::form($type, $values, [], null);
    }

    public static function edit(array $p): void
    {
        $type = self::type($p);
        require_permission($type['permission']);
        $row = self::find($type, (int) $p['id']);
        // K3: what a case study keeps private is loaded here and nowhere else.
        $private = $type['key'] === 'portfolio' && feature_on('case_studies') ? portfolio_private((int) $row['id']) : [];
        self::form($type, $private + content_row_values($type, $row), [], $row);
    }

    private static function form(array $type, array $values, array $errors, ?array $row, int $status = 200): void
    {
        $options = [];
        $datalists = [];
        foreach ($type['fields'] as $f) {
            if ($f['type'] === 'select' || $f['type'] === 'checklist') {
                $options[$f['name']] = field_options($f);
            }
            if (isset($f['datalist']) && in_array($f['datalist'], ['download_categories', 'faq_categories', 'service_categories', 'listing_categories'], true)) {
                $datalists[$f['name']] = ($f['datalist'])();
            }
            if (in_array($f['type'], ['media', 'file'], true) && !empty($values[$f['name']])) {
                media_preload([(int) $values[$f['name']]]);
            }
        }
        render('admin/content_form', [
            'options' => $options,
            'datalists' => $datalists,
            'title' => ($row ? 'Edit ' : 'New ') . content_label_lower($type),
            'type' => $type,
            'values' => $values,
            'errors' => $errors,
            'row' => $row,
            'public_url' => $row ? self::publicUrl($type, $row) : null,
            // E3: an issue's contents (its posts in issue order, any status).
            'issue_posts' => $row && $type['key'] === 'issues' ? q_all('SELECT id, title, status, issue_order FROM posts WHERE issue_id = ? ORDER BY issue_order IS NULL, issue_order, publish_at, id', [(int) $row['id']]) : [],
            // B2: a group with a login account can be viewed as that account.
            'impersonate_user' => $row && $type['key'] === 'groups' && !empty($row['user_id']) && user_can(current_user(), 'impersonate') ? (int) $row['user_id'] : null,
        ], 'admin', $status);
    }

    private static function publicUrl(array $type, array $row): ?string
    {
        if (in_array($type['item'], ['category'], true) || ($type['item'] === 'listing' && $row['status'] !== 'published')) {
            return null;
        }
        return content_public_url($type['item'], $row);
    }

    /**
     * Collect form input; handle direct uploads for media/file fields.
     * @return array{0:array,1:array<string,string>}
     */
    private static function input(array $type, int $userId, bool $uploads = true): array
    {
        $input = [];
        $errors = [];
        foreach ($_POST as $k => $v) {
            if (is_string($k) && preg_match('/^[a-z0-9_]+$/', $k)) {
                $input[$k] = is_array($v) ? array_values(array_filter($v, 'is_string')) : (is_string($v) ? $v : '');
            }
        }
        foreach ($type['fields'] as $f) {
            if (!$uploads || !in_array($f['type'], ['media', 'file'], true)) {
                continue;
            }
            $name = $f['name'];
            if (($input[$name . '_remove'] ?? '') === '1') {
                $input[$name] = '';
            }
            $file = $_FILES[$name . '_upload'] ?? null;
            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $u = media_upload_from_files($file);
                    // Files of members-only (or hidden) items are written members-only from the start,
                    // so no public WebP variant of them ever exists.
                    $visibility = in_array($input['visibility'] ?? 'public', ['members', 'hidden'], true) ? 'members' : 'public';
                    $input[$name] = (string) media_store($u['tmp'], $u['name'], $u['size'], $userId, true, [
                        'kind' => $f['type'] === 'media' ? 'image' : null,
                        'visibility' => $visibility,
                        'folder' => $type['key'],
                        'alt' => $f['type'] === 'media' ? (string) ($input[$type['title']] ?? '') : '',
                    ]);
                } catch (UploadException $e) {
                    $errors[$name] = $e->getMessage();
                }
            }
        }
        return [$input, $errors];
    }

    public static function store(array $p): void
    {
        csrf_check();
        $type = self::type($p);
        $user = require_permission($type['permission']);
        if (isset($_POST['_loc_refresh'])) {
            // G1 without JavaScript: show the next location list, nothing is saved.
            self::form($type, self::input($type, (int) $user['id'], false)[0], [], null);
            return;
        }
        [$input, $uploadErrors] = self::input($type, (int) $user['id']);
        [$data, $errors] = content_validate($type, $input);
        $errors += $uploadErrors;
        $errors += scope_content_errors($type, $data, null, $user); // G5: only inside the admin's chapters
        if ($errors) {
            self::form($type, $input, $errors, null, 422);
            return;
        }
        $id = content_save($type, $data, $input, null, (int) $user['id']);
        if (admin_is_scoped($user)) {
            scope_note_chapter(scope_row_chapter($type, $data + ['id' => $id]));
        }
        audit('create', $type['item'], $id, (string) ($data[$type['title']] ?? ''));
        flash($type['label'] . ' created.');
        if ($type['key'] === 'pages' && q_val('SELECT sections FROM pages WHERE id = ?', [$id]) !== null) {
            redirect('/admin/pages/' . $id . '/builder');
        }
        redirect('/admin/' . $type['key'] . '/' . $id . '/edit');
    }

    public static function update(array $p): void
    {
        csrf_check();
        $type = self::type($p);
        $user = require_permission($type['permission']);
        $row = self::find($type, (int) $p['id']);
        // Optimistic lock for pages (§12): warn when someone else saved first.
        if ($type['key'] === 'pages' && input_int('revision', -1) !== (int) $row['revision']) {
            $by = $row['updated_by'] ? (string) q_val('SELECT display_name FROM users WHERE id = ?', [$row['updated_by']]) : 'someone';
            flash('This page was edited by ' . $by . ' at ' . fmt_date($row['updated_at'], 'H:i') . ' while you were working. Your changes were not saved: reload and try again.', 'error');
            redirect('/admin/pages/' . $row['id'] . '/edit');
        }
        if (isset($_POST['_loc_refresh'])) {
            self::form($type, self::input($type, (int) $user['id'], false)[0] + ['id' => $row['id']], [], $row);
            return;
        }
        [$input, $uploadErrors] = self::input($type, (int) $user['id']);
        [$data, $errors] = content_validate($type, $input, $row);
        $errors += $uploadErrors;
        $errors += scope_content_errors($type, $data, $row, $user); // G5: it stays inside the admin's chapters
        if ($errors) {
            self::form($type, $input + ['id' => $row['id']], $errors, $row, 422);
            return;
        }
        content_save($type, $data, $input, (int) $row['id'], (int) $user['id']);
        audit('update', $type['item'], (int) $row['id'], (string) ($data[$type['title']] ?? ''));
        flash($type['label'] . ' saved.');
        redirect('/admin/' . $type['key'] . '/' . $row['id'] . '/edit');
    }

    public static function delete(array $p): void
    {
        csrf_check();
        $type = self::type($p);
        require_permission($type['permission']);
        $row = self::find($type, (int) $p['id']);
        if (($problem = scope_delete_problem($type, $row)) !== null) {
            flash($problem, 'error');
            redirect('/admin/' . $type['key'] . '/' . $row['id'] . '/edit');
        }
        try {
            content_delete($type, (int) $row['id']);
        } catch (\DomainException $e) {
            flash($e->getMessage(), 'error');
            redirect('/admin/' . $type['key'] . '/' . $row['id'] . '/edit');
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            flash('This ' . content_label_lower($type) . ' is still used elsewhere (for example leaders in a group), so it cannot be deleted yet.', 'error');
            redirect('/admin/' . $type['key'] . '/' . $row['id'] . '/edit');
        }
        audit('delete', $type['item'], (int) $row['id'], (string) ($row[$type['title']] ?? ''));
        flash($type['label'] . ' deleted.' . (in_array($type['item'], ['page', 'post', 'event', 'album', 'leader', 'leader_group', 'download', 'listing'], true) ? ' Any menu links to it are flagged in Menus.' : ''));
        redirect('/admin/' . $type['key']);
    }
}
