<?php
declare(strict_types=1);

// Addendum F smoke checks through php -S: the layout panel posts (CSRF, 303,
// 422 on bad input), the public pages carry the chosen header, footer,
// motion and density with no inline code, staff-only previews, and the
// builder config lists compositions and layout warnings. Included by
// tests/smoke.php (uses Browser, check(), $admin, $visitor, status_is()).

$fClassic = setting('layout');
check('F: an existing install keeps the classic layout', $fClassic === LAYOUT_CLASSIC);
$home = $visitor->get('/');
check('F: the classic home has no layout attributes', !str_contains($home['body'], 'data-motion') && str_contains($home['body'], 'hdr-edge'));
status_is($admin, '/admin/design', 200, 'action="/admin/design/layout"');
$r = $admin->post('/admin/design/layout', ['header' => 'masthead']);
check('F: the layout POST needs the CSRF token (419)', $r['status'] === 419 && setting('layout') === LAYOUT_CLASSIC);
$r = $visitor->post('/admin/design/layout', ['header' => 'masthead']);
check('F: a visitor cannot post the layout', in_array($r['status'], [303, 403, 419], true) && setting('layout') === LAYOUT_CLASSIC);
$r = $admin->submit('/admin/design', '/admin/design/layout', ['header' => 'nope', 'footer' => 'letter', 'hero' => 'corridor', 'motion' => 'lively', 'sections' => 'civic', 'density' => 'airy']);
check('F: an unknown option re-shows the form (422) and saves nothing', $r['status'] === 422 && setting('layout') === LAYOUT_CLASSIC);
$want = ['header' => 'masthead', 'footer' => 'letter', 'hero' => 'corridor', 'motion' => 'lively', 'sections' => 'civic', 'density' => 'airy'];
$r = $admin->submit('/admin/design', '/admin/design/layout', $want);
settings_all([]);
check('F: saving the layout redirects (303) to the panel and audits', $r['status'] === 303 && $r['location'] === '/admin/design#layout'
    && setting('layout') === $want && (int) q_val("SELECT COUNT(*) FROM audit_log WHERE item_type = 'design' AND summary LIKE 'layout%'") >= 1);
$home = $visitor->get('/');
check('F: the home carries the chosen header, footer, motion and density', str_contains($home['body'], 'hdr-masthead') && str_contains($home['body'], 'ftr-letter')
    && str_contains($home['body'], 'data-motion="lively"') && str_contains($home['body'], 'data-density="airy"'));
// Addendum L: schema.org data is a data block, which browsers never run.
check('F: no inline scripts or styles, strict CSP kept', !preg_match('#<script(?![^>]*\bsrc=)(?! type="application/ld\+json">)[^>]*>#i', $home['body']) && !str_contains($home['body'], ' style="')
    && str_contains($home['headers'], "script-src 'self'"));
check('F: layout.css and the motion module are served', $visitor->get('/assets/css/layout.css')['status'] === 200 && $visitor->get('/assets/js/motion-presets.js')['status'] === 200);
$try = $visitor->get('/?layout_try=header:slab');
check('F: a visitor cannot preview layouts from the address', !str_contains($try['body'], 'hdr-slab'));
$try = $admin->get('/?layout_try=header:slab,motion:still');
check('F: staff can preview a layout without saving it', str_contains($try['body'], 'hdr-slab') && setting('layout') === $want);
$r = $admin->submit('/admin/design', '/admin/design/revert', []);
settings_all([]);
check('F: Revert brings the classic layout back', $r['status'] === 303 && setting('layout') === LAYOUT_CLASSIC);
$home = $visitor->get('/');
check('F: … and the home is classic again', !str_contains($home['body'], 'data-motion') && str_contains($home['body'], 'hdr-edge'));
