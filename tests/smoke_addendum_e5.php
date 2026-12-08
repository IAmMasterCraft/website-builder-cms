<?php
declare(strict_types=1);

// Addendum E5 smoke checks through php -S: the charity demo loaded by the
// installer is recorded, the Demo content screen lists it, and "Remove all
// demo content" (super admin, CSRF, confirmation) removes it while the
// site's own content stays. Runs last: it removes the demo the other smoke
// files use. Included by tests/smoke.php (uses Browser, check(), $admin,
// $visitor, status_is()).

check('E5: the installer recorded the charity demo', demo_loaded_kind() === 'charity' && demo_present());
status_is($admin, '/admin/settings/demo', 200, 'Remove all demo content');
check('E5: demo posts are labelled Sample in the admin list', str_contains($admin->get('/admin/posts')['body'], 'badge sample'));
$ownPost = (int) q_val("SELECT id FROM posts WHERE id NOT IN (SELECT CAST(row_key AS UNSIGNED) FROM demo_rows WHERE table_name = 'posts') ORDER BY id LIMIT 1");
$demoBefore = (int) q_val('SELECT COUNT(*) FROM demo_rows');
$r = $admin->post('/admin/settings/demo/remove', ['confirm' => '1']);
check('E5: removing demo content needs the CSRF token (419)', $r['status'] === 419 && demo_present());
$r = $admin->submit('/admin/settings/demo', '/admin/settings/demo/remove', []);
check('E5: … and the confirmation tick', $r['status'] === 303 && demo_present());
$r = $admin->submit('/admin/settings/demo', '/admin/settings/demo/remove', ['confirm' => '1']);
settings_all([]);
demo_row(null, 0, true);
check('E5: Remove all demo content redirects (303) and audits', $r['status'] === 303 && $r['location'] === '/admin/settings/demo'
    && (int) q_val("SELECT COUNT(*) FROM audit_log WHERE action = 'delete' AND item_type = 'demo'") === 1);
check('E5: demo rows that the smoke test\'s own content uses are kept; the rest are gone', (int) q_val('SELECT COUNT(*) FROM demo_rows') < $demoBefore / 2
    && (int) q_val("SELECT COUNT(*) FROM posts WHERE title = 'Five things I learned running a reading club'") === 0);
check('E5: the site\'s own posts stay', $ownPost === 0 || q_val('SELECT 1 FROM posts WHERE id = ?', [$ownPost]) !== null);
check('E5: the site name goes back to the one set in the installer', setting('site.name') === 'Smoke Test Society');
status_is($visitor, '/', 200);
status_is($visitor, '/news', 200);
