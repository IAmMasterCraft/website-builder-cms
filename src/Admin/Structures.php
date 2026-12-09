<?php
declare(strict_types=1);

namespace Admin;

/**
 * Addendum F3: build a new draft page in one of the page structures, from the
 * site's own content. It never changes an existing page.
 */
final class Structures
{
    public static function index(array $p): void
    {
        require_permission('pages_menus');
        self::form([], '');
    }

    private static function form(array $errors, string $title, int $status = 200): void
    {
        render('admin/structures', [
            'title' => 'Page structures',
            'structures' => page_structures_available(),
            'all' => page_structures(),
            'compositions' => layout_compositions(),
            'errors' => $errors,
            'page_title' => $title,
        ], 'admin', $status);
    }

    public static function create(array $p): void
    {
        csrf_check();
        $user = require_permission('pages_menus');
        $key = input('structure');
        $title = mb_substr(input('title'), 0, 200);
        if (!array_key_exists($key, page_structures_available())) {
            self::form(['structure' => 'Choose one of the structures this site can build.'], $title, 422);
            return;
        }
        $id = page_structure_create($key, $title, (int) $user['id']);
        if ($id === null) {
            self::form(['structure' => 'Choose one of the structures this site can build.'], $title, 422);
            return;
        }
        audit('create', 'page', $id, 'draft page in the ' . page_structures()[$key]['name'] . ' structure');
        flash('A draft page was built in the ' . page_structures()[$key]['name'] . ' structure from your content. Check it in the preview, change anything, then publish it when it is ready.');
        redirect('/admin/pages/' . $id . '/builder');
    }
}
