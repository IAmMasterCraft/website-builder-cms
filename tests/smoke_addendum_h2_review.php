<?php
declare(strict_types=1);

// Fixes from the review of Addendum H stage 2, over HTTP (php -S): PDF
// downloads as attachments, downloads while logged in as a member, and an
// update that fails after its new files were stored. Included by
// tests/smoke.php after smoke_addendum_h4.php (uses $g5Local, Browser,
// check(), status_is(), login_as(), meta_csrf(), set_session_cookie(), $admin, $base).

$h2rFeatures = setting_fresh('features');
setting_set('features', ['proposals' => true, 'reports' => true] + (is_array($h2rFeatures) ? $h2rFeatures : []));

$h2rUid = create_user('h2r-member@example.test', 'h2r-member-password', 'member', 'H2R Member', 'active');
db_insert('members', ['user_id' => $h2rUid, 'first_name' => 'Rev', 'last_name' => 'Iew', 'member_number' => 'H2R-26-0001', 'chapter_id' => $g5Local, 'chapter_override' => 1]);
$h2rDir = sys_get_temp_dir() . '/gather-h2r-smoke-' . bin2hex(random_bytes(4));
mkdir($h2rDir);
file_put_contents("$h2rDir/plan.pdf", "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
imagepng(imagecreatetruecolor(30, 20), "$h2rDir/photo.png");
$h2rForm = ['title' => "H2R   water\nproject", 'problem' => 'The borehole broke.', 'pl_country' => 'GH', 'people_affected' => 'About 300 families', 'outcomes' => 'Clean water again.', 'cost' => '2500'];

$h2r = login_as($base, 'h2r-member@example.test', 'h2r-member-password');
$r = $h2r->post('/account/proposals', $h2rForm + ['_csrf' => $h2r->csrf('/account/proposals/new'), 'files[0]' => new CURLFile("$h2rDir/plan.pdf", 'application/pdf', 'plan.pdf'), 'files[1]' => new CURLFile("$h2rDir/photo.png", 'image/png', 'photo.png')]);
$h2rProp = (int) q_val('SELECT id FROM proposals WHERE user_id = ?', [$h2rUid]);
check('H2 review: the title is saved on one line', $h2rProp > 0 && q_val('SELECT title FROM proposals WHERE id = ?', [$h2rProp]) === 'H2R water project');
$h2rFiles = attachments_for('proposal', $h2rProp);
$h2rPdf = attachment_url($h2rFiles[0]['mime'] === 'application/pdf' ? $h2rFiles[0] : $h2rFiles[1]);
$h2rPng = attachment_url($h2rFiles[0]['mime'] === 'application/pdf' ? $h2rFiles[1] : $h2rFiles[0]);
$r = $h2r->get($h2rPdf);
check('H2 review 7: a PDF downloads as an attachment', $r['status'] === 200 && (bool) preg_match('/^Content-Disposition:\s*attachment;/mi', $r['headers']));
$r = $h2r->get($h2rPng);
check('H2 review 7: … an image stays inline', $r['status'] === 200 && (bool) preg_match('/^Content-Disposition:\s*inline;/mi', $r['headers']));

// ---- Review 3: an update that fails after storing new files leaves no stray media ------------------
$h2rMediaBefore = (int) q_val("SELECT COUNT(*) FROM media WHERE folder = 'attachments'");
q('UPDATE proposals SET status = ? WHERE id = ?', ['more_info', $h2rProp]);
q("CREATE TRIGGER h2r_block_update BEFORE UPDATE ON proposals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'smoke: update blocked'");
$r = $h2r->post('/account/proposals/' . $h2rProp, $h2rForm + ['_csrf' => $h2r->csrf('/account/proposals/' . $h2rProp), 'files[0]' => new CURLFile("$h2rDir/photo.png", 'image/png', 'more.png')]);
q('DROP TRIGGER h2r_block_update');
check('H2 review 3: a failing update stores no new file (500, media unchanged)', $r['status'] === 500 && (int) q_val("SELECT COUNT(*) FROM media WHERE folder = 'attachments'") === $h2rMediaBefore && attachments_count('proposal', $h2rProp) === 2);

// ---- Review 5: downloads while logged in as the member ---------------------------------------------
$h2rWeakId = create_user('h2r-weak@example.test', 'h2r-admin-password', 'admin', 'H2R Weak', 'active', ['impersonate', 'members']);
$h2rWeak = login_as($base, 'h2r-weak@example.test', 'h2r-admin-password');
$r = $h2rWeak->post('/admin/impersonate/' . $h2rUid, ['_csrf' => $h2rWeak->csrf('/admin/impersonate/' . $h2rUid), 'reason' => 'Smoke: file check']);
check('H2 review 5: an admin without the proposals permission logs in as the member', $r['status'] === 303 && $r['location'] === '/account');
check('H2 review 5: … and cannot download the member’s proposal file (404)', $h2rWeak->get($h2rPng)['status'] === 404);
$h2rWeak->post('/impersonation/stop', ['_csrf' => meta_csrf($h2rWeak, '/account')]);
$h2rStrongId = create_user('h2r-strong@example.test', 'h2r-admin-password', 'admin', 'H2R Strong', 'active', ['impersonate', 'members', 'proposals']);
$h2rStrong = login_as($base, 'h2r-strong@example.test', 'h2r-admin-password');
$h2rStrong->post('/admin/impersonate/' . $h2rUid, ['_csrf' => $h2rStrong->csrf('/admin/impersonate/' . $h2rUid), 'reason' => 'Smoke: file check']);
$r = $h2rStrong->get($h2rPng);
$h2rAudit = q_one("SELECT * FROM audit_log WHERE action = 'attachment_access' ORDER BY id DESC LIMIT 1");
check('H2 review 5: an admin who may see the proposal downloads it, and it is audited', $r['status'] === 200 && $h2rAudit !== null && (int) $h2rAudit['user_id'] === $h2rStrongId && $h2rAudit['item_type'] === 'proposal' && (int) $h2rAudit['item_id'] === $h2rProp);
$h2rStrong->post('/impersonation/stop', ['_csrf' => meta_csrf($h2rStrong, '/account')]);

// ---- Review 6: reserved folders in the media library ---------------------------------------------
$h2rLib = (int) q_val('SELECT COUNT(*) FROM media');
$r = $admin->post('/admin/media/upload', ['_csrf' => meta_csrf($admin), 'folder' => 'receipts', 'files[0]' => new CURLFile("$h2rDir/photo.png", 'image/png', 'photo.png')]);
check('H2 review 6: uploading into a reserved folder is refused', $r['status'] === 303 && (int) q_val('SELECT COUNT(*) FROM media') === $h2rLib);

// ---- Clean up --------------------------------------------------------------------------------
account_delete($h2rUid);
array_map('unlink', glob("$h2rDir/*") ?: []);
rmdir($h2rDir);
setting_set('features', $h2rFeatures);
