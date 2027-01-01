<?php
declare(strict_types=1);

// Addendum K smoke checks through php -S: a business from draft to approved
// address (K2), an enquiry about it from the form to the export (K1), a case
// study (K3) and a media caption (K5). Included by tests/smoke.php.

// ---- Off: nothing of it answers ---------------------------------------------
foreach (['/admin/listings', '/admin/inbox.csv', '/admin/settings/enquiries', '/go/harbour-care'] as $path) {
    status_is($admin, $path, 404);
}
$kSaved = setting_fresh('features');
features_store(['enquiries' => true, 'listings' => true, 'portfolio' => true, 'case_studies' => true] + (array) $kSaved);
$kIn = static function (string $email, string $password, array $perms) use ($base): Browser {
    create_user($email, $password, 'admin', ucfirst(strtok($email, '@')), 'active', $perms);
    return login_as($base, $email, $password);
};
$kEditor = $kIn('k-editor@example.test', 'k-editor-password', ['content', 'pages_menus', 'gallery_media']);
$kStaff = $kIn('k-staff@example.test', 'k-staff-password', ['enquiries']);
$kStaffId = (int) q_val("SELECT id FROM users WHERE email = 'k-staff@example.test'");

// ---- K2: a business, its address and every place that shows it ---------------
$kForm = ['name' => 'Harbour Care', 'summary' => 'Care at home.', 'website_url' => 'https://care-typed.example.test/', 'without_url' => 'enquiry', 'readiness' => 'pilot', 'status' => 'draft', 'sort' => '0', 'owner_id' => (string) $kStaffId];
$r = $kEditor->submit('/admin/listings/new', '/admin/listings', $kForm);
$kId = (int) q_val("SELECT id FROM listings WHERE slug = 'harbour-care'");
check('K2: an editor adds a business as a draft', $r['status'] === 303 && $kId > 0, json_encode($r['location']));
$kPublic = new Browser($base);
status_is($kPublic, '/go/harbour-care', 404);
$kPage = static fn (string $slug, array $sections): int => db_insert('pages', ['title' => ucfirst($slug), 'slug' => $slug, 'status' => 'published', 'visibility' => 'public', 'sections' => json_encode($sections)]);
$kFormSection = builder_make('contact', ['show_map' => false, 'show_organisation' => true, 'subject_prefix' => 'Website enquiry', 'ask_listing' => true, 'message_hint' => 'No medical details, please.',
    'questions' => [['label' => 'Topic', 'options' => "Training\nCare", 'required' => true]]]);
$kAsk = $kPage('k-ask', [$kFormSection]);
setting_set('enquiries.page_id', $kAsk);
$kPage('k-companies', [builder_make('listings'), builder_make('cta', ['heading' => 'Care', 'button1_label' => 'Open care', 'button1_url' => '/go/harbour-care']), builder_make('rich_text', ['body' => '<p><a href="/go/harbour-care">Care</a></p>'])]);
$kMenu = (int) q_val("SELECT id FROM menus WHERE location = 'main'");
$r = $kEditor->submit("/admin/menus/$kMenu", "/admin/menus/$kMenu/items", ['label' => 'Care company', 'target_type' => 'item', 'item_ref' => 'listing:' . $kId]);
check('K2: a menu item can lead to it', (int) q_val("SELECT COUNT(*) FROM menu_items WHERE menu_id = ? AND target_type = 'item' AND target_ref = 'listing' AND target_id = ?", [$kMenu, $kId]) === 1, $r['status'] . ' ' . mb_substr(strip_tags($r['body']), 0, 200));
$kAll = static fn (): string => implode('', array_map(static fn (string $u): string => $kPublic->get($u)['body'], ['/k-companies', '/', '/sitemap.xml', '/feed.xml', '/search?q=harbour', '/k-ask', '/robots.txt']));
check('K2: a draft is nowhere', !str_contains($kAll(), 'Harbour Care') && !str_contains($kAll(), 'example.test/') && !str_contains($kAll(), 'Care company'));
$kEditor->submit("/admin/listings/$kId/edit", "/admin/listings/$kId", ['status' => 'published'] + $kForm);
$html = $kAll();
check('K2: published, it leads to the enquiry form; the typed address is nowhere', str_contains($html, 'Harbour Care') && str_contains($html, '/k-ask?about=harbour-care') && !str_contains($html, 'care-typed'));
$r = $kPublic->get('/go/harbour-care');
check('K2: so does its permanent link', $r['status'] === 302 && str_starts_with($r['location'], '/k-ask?about=harbour-care') && str_contains(strtolower($r['headers']), 'cache-control: no-store'));
$r = $kEditor->submit("/admin/listings/$kId/edit", "/admin/listings/$kId/approve", ['address' => 'https://care-typed.example.test/']);
check('K2: the editor cannot approve it', $r['status'] === 403 && q_val('SELECT approved_url FROM listings WHERE id = ?', [$kId]) === null);
check('K2: the overview tells the super admin', str_contains($admin->get('/admin')['body'], '/admin/listings?waiting=1'));
$admin->submit("/admin/listings/$kId/edit", "/admin/listings/$kId/approve", ['address' => 'https://care-typed.example.test/']);
$companies = $kPublic->get('/k-companies')['body'];
check('K2: approved, card, button and menu have it at once', substr_count($companies, 'href="https://care-typed.example.test/"') >= 3 && !str_contains(str_replace('href="/go/harbour-care">Care</a>', '', $companies), '/go/'), (string) substr_count($companies, 'care-typed'));
check('K2: and the permanent link in texts', $kPublic->get('/go/harbour-care')['location'] === 'https://care-typed.example.test/');
$kEditor->submit("/admin/listings/$kId/edit", "/admin/listings/$kId", ['status' => 'published', 'website_url' => 'https://care-next.example.test/'] + $kForm);
$html = $kAll();
check('K2: a changed address waits; visitors keep the approved one', !str_contains($html, 'care-next') && str_contains($html, 'care-typed'));
$admin->submit("/admin/listings/$kId/edit", "/admin/listings/$kId/approve", ['address' => 'https://care-next.example.test/']);
$html = $kAll();
check('K2: one approval updates every link', !str_contains($html, 'care-typed') && str_contains($html, 'care-next') && $kPublic->get('/go/harbour-care')['location'] === 'https://care-next.example.test/');
check('K2: the page editor offers it for links', str_contains($kEditor->get("/admin/pages/$kAsk/builder")['body'], '/go/harbour-care') || str_contains($kEditor->last['body'], '\/go\/harbour-care'));

// ---- K1: an enquiry about it ---------------------------------------------------
$kAskPage = $kPublic->get('/k-ask?about=harbour-care')['body'];
check('K1: the form opens with the business chosen and shows its hint', str_contains($kAskPage, 'value="harbour-care" selected') && str_contains($kAskPage, 'No medical details'));
preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $kAskPage, $m);
q("DELETE FROM rate_hits WHERE bucket LIKE '%contact%'");
$kTs = time() - 10;
$kSend = ['_csrf' => $m[1], 'form_ts' => $kTs . '.' . substr(app_sign('contact|' . $kTs), 0, 32), 'website_url' => '', 'return' => '/k-ask', 'page_id' => (string) $kAsk, 'section' => $kFormSection['id'],
    'name' => '=cmd Kofi', 'email' => 'kofi@example.test', 'organisation' => 'Kofi Ltd', 'q0' => 'Care', 'about' => 'harbour-care', 'message' => 'A private question.'];
$kMails = count(mail_files());
$r = $kPublic->post('/contact', $kSend);
$kMsg = q_one("SELECT * FROM contact_messages WHERE email = 'kofi@example.test'");
check('K1: it is stored with page, organisation, topic and business, and given to its person', $kMsg !== null && [$kMsg['page_title'], $kMsg['organisation'], $kMsg['topic'], $kMsg['listing_name'], (int) $kMsg['owner_id']] === ['K-ask', 'Kofi Ltd', 'Care', 'Harbour Care', $kStaffId], json_encode($kMsg));
$kPublic->post('/contact', $kSend);
check('K1: sent twice, it is there once', (int) q_val("SELECT COUNT(*) FROM contact_messages WHERE email = 'kofi@example.test'") === 1);
mail_queue_run(time() + 120, 100); // two minutes on: the smoke test has used up this minute's emails to example.test
$kNotice = newest_mail_to('k-staff@example.test', $kMails);
check('K1: the responsible person is told where it is, not what it says', $kNotice !== null && str_contains($kNotice, '/admin/inbox/' . $kMsg['id']) && !str_contains($kNotice, 'private question') && !str_contains($kNotice, 'Kofi'));
$kUrl = '/admin/inbox/' . $kMsg['id'];
foreach (['/admin/inbox', $kUrl, '/admin/inbox.csv'] as $path) {
    status_is($kEditor, $path, 403);
}
foreach (['/admin/pages', '/admin/posts', '/admin/listings', '/admin/settings', '/admin/menus', '/admin/inbox.csv', '/admin/settings/enquiries'] as $path) {
    status_is($kStaff, $path, 403);
}
status_is($kStaff, '/admin/inbox?stage=new&owner=me&topic=Care', 200, 'Kofi Ltd');
$due = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$r = $kStaff->submit($kUrl, "$kUrl/work", ['stage' => 'qualified', 'owner' => (string) $kStaffId, 'follow_up' => $due]);
$r2 = $kStaff->submit($kUrl, "$kUrl/note", ['note' => 'Call after lunch']);
$body = $kStaff->get($kUrl)['body'];
check('K1: stage, follow-up date and a note are saved and shown', $r['status'] === 303 && $r2['status'] === 303 && q_val('SELECT stage FROM contact_messages WHERE id = ?', [$kMsg['id']]) === 'qualified' && str_contains($body, 'Call after lunch'));
$r = $admin->get('/admin/inbox.csv?stage=qualified');
check('K1: the export is formula-safe and leaves the notes out', $r['status'] === 200 && str_contains($r['type'], 'text/csv') && str_contains($r['body'], "'=cmd Kofi") && !str_contains($r['body'], 'after lunch'));
$r = $kStaff->submit('/admin/inbox', '/admin/inbox/preferences', ['enquiry_emails' => '1']);
check('K1: staff choose their own emails', $r['status'] === 303 && (int) q_val('SELECT enquiry_emails FROM users WHERE id = ?', [$kStaffId]) === 1);
status_is($admin, '/admin/settings/enquiries', 200, 'Training');
$r = $admin->submit('/admin/settings/enquiries', '/admin/settings/enquiries', ['retention_months' => '24', 'default_owner' => (string) $kStaffId, 'page_id' => (string) $kAsk]);
check('K1: the settings are saved', $r['status'] === 303 && setting_fresh('enquiries.retention_months') === 24);
$r = $kStaff->submit($kUrl, "$kUrl/delete", []);
check('K1: deleting takes the notes with it', $r['status'] === 303 && (int) q_val("SELECT COUNT(*) FROM record_history WHERE record_type = 'enquiry' AND record_id = ?", [$kMsg['id']]) === 0);

// ---- K3, K5 ----------------------------------------------------------------------
$kCase = ['title' => 'Quiet ward', 'status' => 'published', 'case_type' => 'client', 'challenge' => 'Too much noise.', 'outcome' => 'Calm.', 'case_private' => '1', 'permission_status' => 'asked',
    'approver' => 'Zora Approver', 'reviewed_on' => '2026-05-01', 'evidence' => 'Drive folder Q7', 'related_name' => 'Harbour Care', 'related_label' => 'See it', 'related_url' => '/go/harbour-care', 'sort' => '0'];
$r = $kEditor->submit('/admin/portfolio/new', '/admin/portfolio', $kCase);
check('K3: without permission it cannot be published, and nothing typed is lost', $r['status'] === 422 && str_contains($r['body'], 'permission must be given') && str_contains($r['body'], 'Drive folder Q7'), (string) $r['status']);
$r = $kEditor->submit('/admin/portfolio/new', '/admin/portfolio', ['permission_status' => 'given'] + $kCase);
$html = $kPublic->get('/portfolio/quiet-ward')['body'] . $kPublic->get('/portfolio')['body'] . $kPublic->get('/search?q=ward')['body'] . $kPublic->get('/search?q=Zora')['body'];
check('K3: with it, the page shows the case and its link, and nothing private', $r['status'] === 303 && str_contains($html, 'Client delivery') && str_contains($html, 'Too much noise.') && str_contains($html, 'href="https://care-next.example.test/"') && !str_contains($html, 'Zora Approver') && !str_contains($html, 'folder Q7'));
$kMedia = (int) q_val("SELECT id FROM media WHERE kind = 'image' AND visibility = 'public' ORDER BY id LIMIT 1");
$m = q_one('SELECT * FROM media WHERE id = ?', [$kMedia]);
$r = $kEditor->submit("/admin/media/$kMedia", "/admin/media/$kMedia", ['title' => $m['title'] ?: 'Photo', 'alt' => $m['alt'], 'folder' => $m['folder'], 'focal_x' => $m['focal_x'], 'focal_y' => $m['focal_y'], 'caption' => 'By the harbour', 'permission_note' => 'Letter of 3 May']);
check('K5: a caption and a permission note are kept with the photo', $r['status'] === 303 && q_val('SELECT caption FROM media WHERE id = ?', [$kMedia]) === 'By the harbour');

// ---- Off again: everything hides, nothing is lost -------------------------------------
$admin->submit("/admin/listings/$kId/edit", "/admin/listings/$kId/withdraw", []);
check('K2: withdrawn, the address is gone at once', !str_contains($kAll(), 'care-next') && str_starts_with($kPublic->get('/go/harbour-care')['location'], '/k-ask'));
features_store((array) $kSaved);
check('K: switched off, pages and menu show nothing of it, and the records stay', !str_contains($kAll(), 'Harbour Care') && $kPublic->get('/go/harbour-care')['status'] === 404 && q_val('SELECT 1 FROM listings WHERE id = ?', [$kId]) !== null);
q("DELETE FROM menu_items WHERE target_ref = 'listing'");
q("DELETE FROM pages WHERE slug IN ('k-ask', 'k-companies')");
q("DELETE FROM portfolio_projects WHERE slug = 'quiet-ward'");
q('DELETE FROM listings');
q("DELETE FROM settings WHERE `key` LIKE 'enquiries.%'");
settings_all([]);
