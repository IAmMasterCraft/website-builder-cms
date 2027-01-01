<?php
declare(strict_types=1);

// Addendum G stage 2 smoke checks through php -S: a chapter admin (G5).
// The permission matrix again, for an admin limited to one chapter and
// holding every permission key: every global route answers 403, the chapter
// routes open, and id-taking routes reach only the chapter's own rows.
// Included by tests/smoke.php after smoke_addendum_g.php (uses Browser,
// check(), status_is(), login_as(), meta_csrf(), sample_path(), $adminRoutes,
// $admin, $base from smoke_admin.php).

/** Admin paths a chapter admin may open (independent of scope_route_patterns(): the G5 list from the spec). */
function g5_expected_reachable(string $path): bool
{
    $chapterScreens = [
        '#^/admin$#', '#^/admin/search$#', '#^/admin/profile(/|$)#', '#^/admin/help(/|$)#',                 // every staff user
        '#^/admin/(posts|events|albums|downloads|leaders|branches)(/new|/\d+/edit|/\d+/delete|/\d+)?$#',      // chapter-tagged content and the chapters
        '#^/admin/events/\d+/registrations#', '#^/admin/albums/\d+/photos#',                                  // of their events and albums
        '#^/admin/members(\.csv|/cards|/\d+(/[a-z-]+)?)?$#', '#^/admin/impersonate/\d+$#',                    // their members
        '#^/admin/campaigns(/|$)#', '#^/admin/inbox(/|$)#',                                                   // their newsletters and messages
        '#^/admin/media(/picker|/upload|/\d+(/replace|/delete)?)?$#',                                         // their uploads
        // G9: their chapters' payments, items and charges (not payment settings, report emails or "message unpaid")
        '#^/admin/payments(/all|/all\.csv|/record|/reports|/reports\.csv|/bulk-approve)?$#',
        '#^/admin/payments/items(/new|/\d+|/\d+\.csv|/\d+/(edit|status|duplicate|delete|remind|members))?$#',
        '#^/admin/payments/member/\d+(/charges)?$#', '#^/admin/payments/charges/\d+$#',
        '#^/admin/payments/\d+(/approve|/reject|/info|/reverse|/receipt)?$#',
        // H1 / H5: volunteer applications and membership type requests of their chapters' members (not the areas list)
        '#^/admin/volunteers(\.csv|/\d+(/decide)?)?$#', '#^/admin/members/tier-requests(\.csv|/\d+/decide)?$#',
        // H2 / H3: their chapters' proposals and reports, and writing their own reports (not the report types or settings)
        '#^/admin/proposals(\.csv|/\d+(/decide|/note|/project|/delete)?)?$#',
        '#^/admin/reports(\.csv|/new|/mine(/\d+)?|/\d+(/decide|/delete)?)?$#',
        // H4: view and print their chapters' certificates (issuing, reissuing and the settings stay closed)
        '#^/admin/certificates(\.csv|/\d+(/print)?)?$#',
        // H6: their chapters' expense claims and their own claims (not the expense settings)
        '#^/admin/expenses(\.csv|/new|/mine(/\d+(/withdraw)?)?|/\d+(/decide|/delete)?)?$#',
    ];
    foreach ($chapterScreens as $re) {
        if (preg_match($re, $path)) {
            return true;
        }
    }
    return false;
}

$g5Features = setting_fresh('features');
setting_set('features', ['enquiries' => true, 'listings' => true, 'case_studies' => true, 'agent' => true, 'services' => true, 'bookings' => true, 'portfolio' => true, 'publishing' => true, 'podcast' => true, 'volunteering' => true, 'tier_changes' => true, 'proposals' => true, 'reports' => true, 'certificates' => true, 'expenses' => true, 'partner_tools' => true] + (is_array($g5Features) ? $g5Features : []));

// Two national chapters, one with a local chapter; the admin is limited to the first.
$g5Nation = (int) db_insert('branches', ['name' => 'G5 Nation', 'slug' => 'g5-nation', 'level' => 'national', 'status' => 'published']);
$g5Local = (int) db_insert('branches', ['name' => 'G5 Local', 'slug' => 'g5-local', 'level' => 'local', 'parent_id' => $g5Nation, 'status' => 'published']);
$g5Other = (int) db_insert('branches', ['name' => 'G5 Other', 'slug' => 'g5-other', 'level' => 'national', 'status' => 'published']);
$g5AdminId = create_user('g5-chapter@example.test', 'g5-chapter-password', 'admin', 'Chapter Admin', 'active', array_keys(admin_permissions()));
admin_chapters_set($g5AdminId, [$g5Nation]);
$g5 = login_as($base, 'g5-chapter@example.test', 'g5-chapter-password');
$g5Token = meta_csrf($g5);

// ---- Every admin route ------------------------------------------------------------------
$g5Wrong = [];
$g5Reach = [];
foreach ($adminRoutes as [$method, $pattern]) {
    $path = sample_path($pattern, ['id' => 1]);
    $reach = g5_expected_reachable($path);
    if ($method === 'GET') {
        $status = $g5->get($path)['status'];
        if ($reach ? $status === 403 : $status !== 403) {
            $g5Wrong[] = "GET $path -> $status";
        }
        if ($reach) {
            $g5Reach[] = $pattern;
        }
    } elseif (!$reach) {
        $status = $g5->post($path, ['_csrf' => $g5Token])['status'];
        if ($status !== 403) {
            $g5Wrong[] = "POST $path -> $status";
        }
    }
}
check('G5: a chapter admin with every key gets 403 on every global admin route and reaches the chapter routes', $g5Wrong === [], implode('; ', array_slice($g5Wrong, 0, 10)));
check('G5: … the matrix covered the chapter screens (' . count($g5Reach) . ' GET routes)', count($g5Reach) >= 35);
setting_set('features', $g5Features);

// ---- Rows: in scope opens, out of scope answers 404 ------------------------------------------------
$g5Cat = (int) q_val("SELECT id FROM categories WHERE slug = 'news'");
$g5PostIn = (int) db_insert('posts', ['title' => 'G5 local news', 'slug' => 'g5-local-news', 'category_id' => $g5Cat, 'status' => 'published', 'chapter_id' => $g5Local, 'body' => '<p>x</p>']);
$g5PostOut = (int) db_insert('posts', ['title' => 'G5 other news', 'slug' => 'g5-other-news', 'category_id' => $g5Cat, 'status' => 'published', 'chapter_id' => $g5Other, 'body' => '<p>x</p>']);
$g5Member = static function (string $email, int $chapter): array {
    $uid = create_user($email, 'g5-member-password', 'member', 'G5 Member', 'active');
    $mid = db_insert('members', ['user_id' => $uid, 'first_name' => 'G5', 'last_name' => $email, 'chapter_id' => $chapter, 'chapter_override' => 1]);
    return [$uid, $mid];
};
[$g5UidIn, $g5MidIn] = $g5Member('g5-in@example.test', $g5Local);
[$g5UidOut, $g5MidOut] = $g5Member('g5-out@example.test', $g5Other);
$g5MsgIn = db_insert('contact_messages', ['name' => 'In', 'email' => 'g5-msg-in@example.test', 'subject' => '[G5 Nation] hello', 'body' => 'x', 'chapter_id' => $g5Nation]);
$g5MsgOut = db_insert('contact_messages', ['name' => 'Out', 'email' => 'g5-msg-out@example.test', 'subject' => 'site hello', 'body' => 'x']);
$g5CampOut = db_insert('campaigns', ['subject' => 'G5 whole list', 'blocks' => '[]', 'audience' => json_encode(audience_default())]);
$g5MediaOut = (int) q_val("SELECT id FROM media WHERE visibility = 'public' AND folder <> 'member-photos' AND (uploaded_by IS NULL OR uploaded_by <> ?) ORDER BY id LIMIT 1", [$g5AdminId]);

status_is($g5, '/admin/posts/' . $g5PostIn . '/edit', 200, 'G5 local news');
status_is($g5, '/admin/posts/' . $g5PostOut . '/edit', 404);
check('G5: deleting another chapter’s post answers 404 and deletes nothing', $g5->post('/admin/posts/' . $g5PostOut . '/delete', ['_csrf' => $g5Token])['status'] === 404
    && q_val('SELECT id FROM posts WHERE id = ?', [$g5PostOut]) !== null);
$r = $g5->get('/admin/posts');
check('G5: the posts list shows only the chapter’s posts', str_contains($r['body'], 'G5 local news') && !str_contains($r['body'], 'G5 other news'));
$r = $g5->post('/admin/posts', ['_csrf' => $g5Token, 'title' => 'G5 sneaky', 'category_id' => (string) $g5Cat, 'status' => 'published', 'chapter_id' => (string) $g5Other]);
check('G5: a post for another chapter is refused (422)', $r['status'] === 422 && q_val("SELECT id FROM posts WHERE title = 'G5 sneaky'") === null);
$r = $g5->post('/admin/posts', ['_csrf' => $g5Token, 'title' => 'G5 sneaky', 'category_id' => (string) $g5Cat, 'status' => 'published', 'chapter_id' => '']);
check('G5: … and so is a post for the whole site (422)', $r['status'] === 422 && q_val("SELECT id FROM posts WHERE title = 'G5 sneaky'") === null);
$r = $g5->post('/admin/posts', ['_csrf' => $g5Token, 'title' => 'G5 own post', 'category_id' => (string) $g5Cat, 'status' => 'draft', 'chapter_id' => (string) $g5Local]);
check('G5: a post for their local chapter is created (303) and audited with the chapter', $r['status'] === 303
    && str_contains((string) q_val("SELECT a.chapter FROM audit_log a JOIN posts p ON p.id = a.item_id WHERE a.item_type = 'post' AND p.title = 'G5 own post' ORDER BY a.id DESC LIMIT 1"), 'G5 Local'));
status_is($g5, '/admin/branches/' . $g5Other . '/edit', 404);
status_is($g5, '/admin/branches/' . $g5Local . '/edit', 200, 'G5 Local');

status_is($g5, '/admin/members/' . $g5MidIn, 200);
status_is($g5, '/admin/members/' . $g5MidOut, 404);
status_is($g5, '/admin/members/' . $g5MidOut . '/card', 404);
check('G5: suspending another chapter’s member answers 404', $g5->post('/admin/members/' . $g5MidOut . '/status', ['_csrf' => $g5Token, 'action' => 'suspend'])['status'] === 404
    && q_val('SELECT status FROM users WHERE id = ?', [$g5UidOut]) === 'active');
$r = $g5->get('/admin/members.csv');
check('G5: the members CSV holds only the chapter’s members', $r['status'] === 200 && str_contains($r['body'], 'g5-in@example.test') && !str_contains($r['body'], 'g5-out@example.test')
    && !str_contains($r['body'], 'member@example.test'));
$r = $g5->get('/admin/members?q=g5-');
check('G5: member search stays in the chapter', str_contains($r['body'], 'g5-in@example.test') && !str_contains($r['body'], 'g5-out@example.test'));
status_is($g5, '/admin/impersonate/' . $g5UidIn, 200);
status_is($g5, '/admin/impersonate/' . $g5UidOut, 422);

status_is($g5, '/admin/inbox/' . $g5MsgIn, 200, '[G5 Nation] hello');
status_is($g5, '/admin/inbox/' . $g5MsgOut, 404);
status_is($g5, '/admin/campaigns/' . $g5CampOut, 404);
$r = $g5->post('/admin/campaigns', ['_csrf' => $g5Token, 'subject' => 'G5 chapter news']);
$g5Camp = (int) q_val("SELECT id FROM campaigns WHERE subject = 'G5 chapter news'");
check('G5: a new campaign goes to the admin’s chapter', $r['status'] === 303 && (int) q_val('SELECT chapter_id FROM campaigns WHERE id = ?', [$g5Camp]) === $g5Nation);
$g5->post('/admin/campaigns/' . $g5Camp, ['_csrf' => $g5Token, 'subject' => 'G5 chapter news', 'audience_type' => 'all_members']);
check('G5: … and cannot be pointed at the whole list', audience_decode((string) q_val('SELECT audience FROM campaigns WHERE id = ?', [$g5Camp]))['type'] === 'chapter');
if ($g5MediaOut > 0) {
    status_is($g5, '/admin/media/' . $g5MediaOut, 404);
    check('G5: deleting someone else’s media answers 404', $g5->post('/admin/media/' . $g5MediaOut . '/delete', ['_csrf' => $g5Token])['status'] === 404
        && q_val('SELECT id FROM media WHERE id = ?', [$g5MediaOut]) !== null);
}
$r = $g5->get('/admin/search?q=G5');
check('G5: admin search finds only the chapter’s items', str_contains($r['body'], 'G5 local news') && !str_contains($r['body'], 'G5 other news'));
$r = $g5->get('/admin');
check('G5: the overview names the chapter and the sidebar has no global screens', str_contains($r['body'], 'in G5 Nation')
    && !str_contains($r['body'], 'href="/admin/settings"') && !str_contains($r['body'], 'href="/admin/pages"') && !str_contains($r['body'], 'href="/admin/settings/payments"')
    && str_contains($r['body'], 'href="/admin/members"'));

// The super admin sees the scope on Users and roles.
status_is($admin, '/admin/users', 200, 'Only G5 Nation');
status_is($admin, '/admin/users/' . $g5AdminId, 200, 'name="chapters[]"');

// ---- G9: chapter admins and payments; chapter currency; draft previews ------------------------------------
$g9Features = setting_fresh('features');
setting_set('features', ['payments' => true, 'branches' => true] + (is_array($g9Features) ? $g9Features : []));
q("UPDATE branches SET currency = 'NGN' WHERE id = ?", [$g5Nation]);
chapters_reset();
$g9Item = static function (string $name, int $chapter): int {
    [$d, $errors] = payment_item_validate(['name' => $name, 'item_kind' => 'dues', 'amount' => '100', 'applies_to' => 'everyone', 'chapter_id' => (string) $chapter]);
    return $errors ? 0 : db_insert('payment_items', $d + ['status' => 'open']);
};
$g9ItemIn = $g9Item('G9 local dues', $g5Local);
$g9ItemOut = $g9Item('G9 other dues', $g5Other);
check('G9: an item of a chapter is priced in its national chapter’s currency', q_val('SELECT currency FROM payment_items WHERE id = ?', [$g9ItemIn]) === 'NGN');
$g9Pay = static fn (int $mid, int $chapter): int => db_insert('payments', ['member_id' => $mid, 'other_name' => 'G9 smoke', 'amount_minor' => 1000, 'currency' => chapter_currency($chapter),
    'chapter_id' => $chapter, 'paid_on' => gmdate('Y-m-d'), 'method' => 'cash', 'status' => 'pending']);
$g9PayIn = $g9Pay($g5MidIn, $g5Local);
$g9PayOut = $g9Pay($g5MidOut, $g5Other);
status_is($g5, '/admin/payments/' . $g9PayIn, 200, '₦10.00');
status_is($g5, '/admin/payments/' . $g9PayOut, 404);
check('G9: approving another chapter’s payment answers 404 and changes nothing', $g5->post('/admin/payments/' . $g9PayOut . '/approve', ['_csrf' => $g5Token])['status'] === 404
    && q_val('SELECT status FROM payments WHERE id = ?', [$g9PayOut]) === 'pending');
$r = $g5->get('/admin/payments');
check('G9: the pending queue shows only the chapter’s reports', $r['status'] === 200 && str_contains($r['body'], '/admin/payments/' . $g9PayIn . '"') && !str_contains($r['body'], '/admin/payments/' . $g9PayOut . '"'));
$r = $g5->get('/admin/payments/all.csv');
check('G9: the payments CSV holds only the chapter’s records', $r['status'] === 200 && str_contains($r['body'], ',' . $g9PayIn . ',payment') && !str_contains($r['body'], ',' . $g9PayOut . ',payment'));
status_is($g5, '/admin/payments/items/' . $g9ItemIn, 200, 'G9 local dues');
status_is($g5, '/admin/payments/items/' . $g9ItemOut, 404);
status_is($g5, '/admin/payments/member/' . $g5MidIn, 200);
status_is($g5, '/admin/payments/member/' . $g5MidOut, 404);
status_is($g5, '/admin/payments/reports', 200);
status_is($g5, '/admin/settings/payments', 403);
check('G9: report emails stay global (403)', $g5->post('/admin/payments/preferences', ['_csrf' => $g5Token, 'payment_emails' => '1'])['status'] === 403);
$r = $g5->post('/admin/payments/' . $g9PayIn . '/approve', ['_csrf' => $g5Token, 'version' => payment_version(q_one('SELECT * FROM payments WHERE id = ?', [$g9PayIn]))]);
check('G9: a chapter admin approves their chapter’s payment', $r['status'] === 303 && q_val('SELECT status FROM payments WHERE id = ?', [$g9PayIn]) === 'approved');
status_is($admin, '/admin/payments/' . $g9PayOut, 200);
status_is($admin, '/admin/branches/' . $g5Nation . '/edit', 200, 'name="currency"');
check('G9: a state/local chapter form has no currency field', !str_contains($admin->get('/admin/branches/' . $g5Local . '/edit')['body'], 'name="currency"'));
$r = $admin->post('/admin/branches/' . $g5Nation, ['_csrf' => meta_csrf($admin), 'name' => 'G5 Nation', 'slug' => 'g5-nation', 'level' => 'national', 'status' => 'published', 'currency' => 'GBP']);
check('G9: a locked chapter currency cannot be changed over HTTP (422)', $r['status'] === 422 && q_val('SELECT currency FROM branches WHERE id = ?', [$g5Nation]) === 'NGN');
setting_set('features', $g9Features);

// Draft previews: a chapter admin previews their chapters' drafts only.
$g9DraftIn = (int) db_insert('posts', ['title' => 'G9 local draft', 'slug' => 'g9-local-draft', 'category_id' => $g5Cat, 'status' => 'draft', 'chapter_id' => $g5Local, 'body' => '<p>x</p>']);
$g9DraftOut = (int) db_insert('posts', ['title' => 'G9 other draft', 'slug' => 'g9-other-draft', 'category_id' => $g5Cat, 'status' => 'draft', 'chapter_id' => $g5Other, 'body' => '<p>x</p>']);
status_is($g5, '/news/g9-local-draft', 200, 'G9 local draft');
status_is($g5, '/news/g9-other-draft', 404);
status_is($admin, '/news/g9-other-draft', 200, 'G9 other draft');
