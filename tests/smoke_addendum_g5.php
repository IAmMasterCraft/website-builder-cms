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
    ];
    foreach ($chapterScreens as $re) {
        if (preg_match($re, $path)) {
            return true;
        }
    }
    return false;
}

$g5Features = setting_fresh('features');
setting_set('features', ['services' => true, 'bookings' => true, 'portfolio' => true, 'publishing' => true, 'podcast' => true] + (is_array($g5Features) ? $g5Features : []));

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
check('G5: … the matrix covered the chapter screens (' . count($g5Reach) . ' GET routes)', count($g5Reach) >= 25);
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
    && !str_contains($r['body'], 'href="/admin/settings"') && !str_contains($r['body'], 'href="/admin/pages"') && !str_contains($r['body'], 'href="/admin/payments"')
    && str_contains($r['body'], 'href="/admin/members"'));

// The super admin sees the scope on Users and roles.
status_is($admin, '/admin/users', 200, 'Only G5 Nation');
status_is($admin, '/admin/users/' . $g5AdminId, 200, 'name="chapters[]"');
