<?php
declare(strict_types=1);

// Addendum J smoke checks through php -S: a form from the editor to its answers
// (J1), the search engine switch (J2), item details (J3), the log's limit (J5).

$jRow = static fn (int $i, array $q): array => array_combine(array_map(static fn (string $k): string => "q[$i][$k]", array_keys($q)), $q);
$jForm = ['title' => 'Smoke volunteers', 'intro' => 'Help us out.', 'status' => 'open', 'access' => 'public', 'retention_months' => '24', 'notify' => '1', 'notify_email' => 'desk@example.test']
    + $jRow(0, ['type' => 'text', 'label' => 'Your name', 'required' => '1', 'pos' => '1'])
    + $jRow(1, ['type' => 'checks', 'label' => 'Days', 'options' => "Monday\nTuesday", 'pos' => '2'])
    + $jRow(2, ['type' => 'file', 'label' => 'Your CV', 'pos' => '3']);
$r = $admin->submit('/admin/forms/new', '/admin/forms', ['title' => ''] + $jForm);
check('J1: a form without a title is refused and keeps the questions', $r['status'] === 422 && str_contains($r['body'], 'Give the form a title') && str_contains($r['body'], 'value="Your name"') && str_contains($r['body'], "Monday\nTuesday"));
$r = $admin->submit('/admin/forms/new', '/admin/forms', $jForm);
$jId = (int) q_val("SELECT id FROM forms WHERE title = 'Smoke volunteers'");
check('J1: the editor saves a form', $r['status'] === 303 && $r['location'] === '/admin/forms/' . $jId && $jId > 0);
foreach (['/admin/forms', "/admin/forms/$jId", "/admin/forms/$jId/answers"] as $path) {
    status_is($admin, $path, 200);
    status_is($limited, $path, 403);
}
$jBrowser = new Browser($base);
$jPage = $jBrowser->get('/forms/smoke-volunteers')['body'];
check('J1: the public page has the questions, asks not to be listed and takes files', str_contains($jPage, 'Your name') && str_contains($jPage, 'content="noindex"') && str_contains($jPage, 'multipart/form-data'));
preg_match_all('/name="(q[a-f0-9]{8})(?:\[\])?"/', $jPage, $m);
[$jName, $jDays, $jFile] = array_values(array_unique($m[1]));
$jTs = (static fn (int $t): string => $t . '.' . substr(app_sign("form-$jId|$t"), 0, 32))(time() - 10);
$jPdf = tempnam(sys_get_temp_dir(), 'j1');
file_put_contents($jPdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
$jSend = ['_csrf' => $jBrowser->csrf('/forms/smoke-volunteers'), 'form_ts' => $jTs, 'website_url' => '', 'return' => '/forms/smoke-volunteers', $jDays . '[0]' => 'Tuesday'];
$r = $jBrowser->post('/forms/smoke-volunteers', $jSend);
check('J1: a missing answer comes back with a note and the ticked day', $r['status'] === 303 && str_contains($jPage = $jBrowser->get('/forms/smoke-volunteers')['body'], 'Please answer this.') && preg_match('/value="Tuesday" checked/', $jPage) === 1);
$jMails = count(mail_files());
$r = $jBrowser->post('/forms/smoke-volunteers', $jSend + [$jName => 'Jo Smoke', $jFile => new CURLFile($jPdf, 'application/pdf', 'My CV.pdf')]);
unlink($jPdf);
$jEntry = (int) q_val('SELECT id FROM form_entries WHERE form_id = ?', [$jId]);
check('J1: an answer with a file is stored and announced', $r['status'] === 303 && $jEntry > 0 && attachments_count('form_entry', $jEntry) === 1 && count(mail_files()) === $jMails + 1);
check('J1: the thank-you text is shown', str_contains($jBrowser->get('/forms/smoke-volunteers')['body'], 'your answers have been sent'));
$jUrl = attachment_url(attachments_for('form_entry', $jEntry)[0]);
$r = $admin->get("/admin/forms/$jId/answers/$jEntry");
check('J1: the admin reads the answer with its file', $r['status'] === 200 && str_contains($r['body'], 'Jo Smoke') && str_contains($r['body'], $jUrl));
status_is($admin, $jUrl, 200);
status_is($limited, $jUrl, 404);
status_is($jBrowser, $jUrl, 404);
$r = $admin->get("/admin/forms/$jId/answers.csv");
check('J1: the CSV has a column per question', $r['status'] === 200 && str_contains($r['body'], 'Sent,"Your name",Days,"Your CV"') && str_contains($r['body'], '"Jo Smoke",Tuesday,"My CV.pdf"'));
status_is($limited, "/admin/forms/$jId/answers.csv", 403);
$r = $admin->submit("/admin/forms/$jId/answers/$jEntry", "/admin/forms/$jId/answers/$jEntry/delete", []);
check('J1: deleting the answer deletes the file', $r['status'] === 303 && $admin->get($jUrl)['status'] === 404);
$r = $admin->submit("/admin/forms/$jId", "/admin/forms/$jId/delete", []);
check('J1: a deleted form answers 404', $r['status'] === 303 && $jBrowser->get('/forms/smoke-volunteers')['status'] === 404);

// ---- J2, J3 ---------------------------------------------------------------------
$r = $jBrowser->get('/');
check('J2: a site is open to search engines by default', !str_contains(strtolower($r['headers']), 'x-robots-tag') && $jBrowser->get('/sitemap.xml')['status'] === 200);
$jPost = q_one("SELECT p.*, c.base FROM posts p JOIN categories c ON c.id = p.category_id WHERE p.visibility = 'public' AND " . published_sql('p') . ' LIMIT 1');
$jBody = $jPost !== null ? $jBrowser->get(post_url($jPost))['body'] : '';
check('J3: a post carries its details', preg_match('#<script type="application/ld\+json">(\{"@context":"https://schema.org","@graph":.*?\})</script>#s', $jBody, $m) === 1
    && array_filter(json_decode($m[1], true)['@graph'] ?? [], static fn (array $n): bool => in_array($n['@type'] ?? '', ['NewsArticle', 'BlogPosting', 'Article'], true) && $n['headline'] === $jPost['title'] && !empty($n['datePublished'])) !== [] && str_contains($jBody, 'property="og:type" content="article"'));
setting_set('site.hide_from_search', true);
$r = $jBrowser->get('/');
check('J2: hidden, every page says so in its headers and its head', str_contains(strtolower($r['headers']), 'x-robots-tag: noindex, nofollow') && str_contains($r['body'], 'content="noindex, nofollow"'));
check('J2: also feeds and missing pages; the sitemap is gone', str_contains(strtolower($jBrowser->get('/feed.xml')['headers']), 'x-robots-tag') && str_contains(strtolower($jBrowser->get('/no-such-page-j')['headers']), 'x-robots-tag') && $jBrowser->get('/sitemap.xml')['status'] === 404);
check('J2: the overview reminds admins', str_contains($admin->get('/admin')['body'], 'hidden from search engines'));
setting_set('site.hide_from_search', false);

// ---- J5 -------------------------------------------------------------------------
$r = $admin->submit('/admin/audit', '/admin/audit/retention', ['months' => '120']);
check('J5: the audit log limit is saved', $r['status'] === 303 && setting_fresh('audit.retention_months') === 120);
setting_set('audit.retention_months', 0);
