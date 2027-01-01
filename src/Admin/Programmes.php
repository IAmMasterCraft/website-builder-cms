<?php
declare(strict_types=1);

namespace Admin;

/**
 * H7 programmes: a site-wide list (name, web address, description,
 * published) with the groups taking part. Permission `members`; chapter
 * admins never reach it (scope route guard: 403).
 */
final class Programmes
{
    private static function guard(): array
    {
        $user = require_permission('members');
        if (admin_is_scoped($user)) {
            abort(403);
        }
        return $user;
    }

    private static function find(array $p): array
    {
        $row = programme_find((int) $p['id']);
        if ($row === null) {
            abort(404);
        }
        return $row;
    }

    public static function index(array $p): void
    {
        self::guard();
        $old = take_old_input();
        render('admin/programmes', [
            'title' => 'Programmes', 'programmes' => programmes_all(), 'groups' => programme_group_options(),
            'values' => $old['values'] + ['published' => '1'], 'errors' => $old['errors'],
        ], 'admin');
    }

    public static function store(array $p): void
    {
        csrf_check();
        self::guard();
        [$data, $errors, $groups] = programme_validate($_POST);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/programmes#new-programme');
        }
        $id = db_insert('programmes', $data);
        programme_groups_set($id, $groups);
        audit('create', 'programme', $id, mb_substr($data['name'] . ', ' . pluralise(count($groups), 'group'), 0, 250));
        flash('Programme added.');
        redirect('/admin/programmes/' . $id);
    }

    public static function edit(array $p): void
    {
        self::guard();
        $row = self::find($p);
        $old = take_old_input();
        $values = $old['values'] + ['name' => (string) $row['name'], 'slug' => (string) $row['slug'], 'description' => (string) $row['description'],
            'published' => (string) $row['published'], 'sort' => (string) $row['sort'], 'groups' => array_map('strval', programme_group_ids((int) $row['id']))];
        render('admin/programme_form', ['title' => 'Programme: ' . $row['name'], 'programme' => $row, 'groups' => programme_group_options(), 'values' => $values, 'errors' => $old['errors']], 'admin');
    }

    public static function update(array $p): void
    {
        csrf_check();
        self::guard();
        $row = self::find($p);
        [$data, $errors, $groups] = programme_validate($_POST, $row);
        if ($errors) {
            remember_input($_POST, $errors);
            redirect('/admin/programmes/' . $row['id']);
        }
        db_update('programmes', (int) $row['id'], $data);
        programme_groups_set((int) $row['id'], $groups);
        if ($data['published']) {
            try {
                redirect_moved('programme', $row['published'] ? '/programmes/' . $row['slug'] : '', '/programmes/' . ($data['slug'] ?? $row['slug']), (int) $row['id'], (int) (current_user()['id'] ?? 0) ?: null);
            } catch (\Throwable $e) {
                error_log('redirects: ' . $e->getMessage());
            }
        }
        audit('update', 'programme', (int) $row['id'], mb_substr($data['name'] . ', ' . pluralise(count($groups), 'group') . ($data['published'] ? ', published' : ', not published'), 0, 250));
        flash('Programme saved.');
        redirect('/admin/programmes/' . $row['id']);
    }

    public static function delete(array $p): void
    {
        csrf_check();
        self::guard();
        $row = self::find($p);
        q('DELETE FROM programmes WHERE id = ?', [(int) $row['id']]);
        audit('delete', 'programme', (int) $row['id'], (string) $row['name']);
        flash('Programme deleted. The groups themselves are unchanged.');
        redirect('/admin/programmes');
    }
}
