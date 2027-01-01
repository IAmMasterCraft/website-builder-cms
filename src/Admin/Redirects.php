<?php
declare(strict_types=1);

namespace Admin;

/** Redirects (I2): old addresses that lead to new ones. */
final class Redirects
{
    private const PER_PAGE = 50;

    public static function index(array $p): void
    {
        require_permission('pages_menus');
        update_finished_or_abort('050_site_protection.sql');
        $q = mb_substr(query_param('q'), 0, 200);
        $where = $q !== '' ? 'WHERE from_path LIKE ? OR to_path LIKE ?' : '';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $params = $q !== '' ? [$like, $like] : [];
        $total = (int) q_val("SELECT COUNT(*) FROM redirects $where", $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, input_int('page', 1, true)));
        $old = take_old_input();
        render('admin/redirects', ['title' => 'Redirects', 'q' => $q, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'rows' => q_all("SELECT * FROM redirects $where ORDER BY id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . ($page - 1) * self::PER_PAGE, $params),
            'values' => $old['values'], 'errors' => $old['errors']], 'admin');
    }

    public static function store(array $p): void
    {
        csrf_check();
        $me = require_permission('pages_menus');
        $v = ['from' => input('from'), 'to' => input('to'), 'code' => input('code') === '302' ? '302' : '301'];
        $problem = redirect_save($v['from'], $v['to'], (int) $v['code'], false, (int) $me['id']);
        if ($problem !== null) {
            remember_input($v, [str_starts_with($problem, 'The new') ? 'to' : 'from' => $problem]);
            redirect('/admin/redirects#add');
        }
        audit('create', 'redirect', null, $v['from'] . ' -> ' . $v['to']);
        flash('Redirect saved. It works as soon as nothing else uses the old address.');
        redirect('/admin/redirects');
    }

    public static function import(array $p): void
    {
        csrf_check();
        $me = require_permission('pages_menus');
        $r = redirect_import(mb_substr(input('lines'), 0, 500000), 301, (int) $me['id']);
        if ($r['saved'] > 0) {
            audit('import', 'redirect', null, pluralise($r['saved'], 'redirect'));
        }
        if ($r['problems'] !== []) {
            remember_input(['lines' => input('lines')], ['lines' => implode(' ', array_slice($r['problems'], 0, 5)) . (count($r['problems']) > 5 ? ' And ' . (count($r['problems']) - 5) . ' more.' : '')]);
        }
        flash(pluralise($r['saved'], 'redirect') . ' saved.' . ($r['problems'] !== [] ? ' ' . pluralise(count($r['problems']), 'line') . ' could not be used.' : ''), $r['problems'] !== [] ? 'error' : 'success');
        redirect('/admin/redirects' . ($r['problems'] !== [] ? '#many' : ''));
    }

    public static function delete(array $p): void
    {
        csrf_check();
        require_permission('pages_menus');
        $r = q_one('SELECT * FROM redirects WHERE id = ?', [(int) $p['id']]) ?? abort(404);
        q('DELETE FROM redirects WHERE id = ?', [$r['id']]);
        audit('delete', 'redirect', (int) $r['id'], $r['from_path'] . ' -> ' . $r['to_path']);
        flash('Redirect deleted.');
        redirect('/admin/redirects');
    }
}
