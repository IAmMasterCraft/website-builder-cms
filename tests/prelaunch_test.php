<?php
declare(strict_types=1);

use Core\HttpException;
use Core\Redirect;

// Concern forms (safeguarding, whistleblowing), the registration wording and the share image.
// Helpers from addendum_g_test.php (g_page, g_chapter) and profile_test.php (capture_mail, captured).

/** POST the contact form as a visitor; returns where it redirected. */
function pl_contact_post(array $fields): string
{
    $_SESSION = [];
    request('POST', '/contact', $fields + ['_csrf' => csrf_token(), 'return' => '/safeguarding', 'form_ts' => '']);
    $ts = time() - 10;
    $_POST['form_ts'] = $ts . '.' . substr(app_sign('contact|' . $ts), 0, 32);
    try {
        \Site\Contact::send([]);
    } catch (Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

test('concern form: anonymous concerns are stored as concerns and the email leaves the text out', function (): void {
    setting_set('contact.email', 'office@example.test');
    setting_set('safeguarding.email', 'safeguarding@example.test');
    $before = (int) q_val('SELECT COALESCE(MAX(id), 0) FROM contact_messages');
    $dir = capture_mail();
    try {
        same('/safeguarding#cf-name', pl_contact_post(['purpose' => 'concern', 'name' => '', 'email' => '', 'message' => 'A private account of what happened', 'subject' => 'Camp, June']));
        $mails = captured($dir);
    } finally {
        mailer(null, true);
    }
    ok(!isset($_SESSION['contact_errors']), 'no name or email needed');
    $msg = q_one('SELECT * FROM contact_messages WHERE id > ? ORDER BY id DESC LIMIT 1', [$before]);
    same('concern', (string) $msg['kind']);
    same('', (string) $msg['email']);
    same('Confidential concern: Camp, June', (string) $msg['subject']);
    same(1, count($mails));
    ok((bool) preg_match('/^To: .*safeguarding@example\.test/m', $mails[0]), 'sent to the safeguarding address');
    not_contains('A private account', $mails[0], 'the email never carries the concern');
    not_contains('Camp, June', $mails[0]);

    // Still needs what happened; a bad email is refused; a chapter is ignored.
    pl_contact_post(['purpose' => 'concern', 'message' => '']);
    ok(isset($_SESSION['contact_errors']['message']));
    pl_contact_post(['purpose' => 'concern', 'message' => 'x', 'email' => 'not-an-email']);
    ok(isset($_SESSION['contact_errors']['email']));
    pl_contact_post(['purpose' => 'concern', 'message' => 'Through a chapter page', 'chapter' => '999999']);
    ok(!isset($_SESSION['contact_errors']), 'a concern never goes to a chapter');
    same(null, q_val("SELECT chapter_id FROM contact_messages WHERE body = 'Through a chapter page'"));

    // An ordinary message still needs a name and an email.
    pl_contact_post(['name' => '', 'email' => '', 'message' => 'Hello']);
    ok(isset($_SESSION['contact_errors']['name']) && isset($_SESSION['contact_errors']['email']));
    setting_set('safeguarding.email', '');
});

test('concern form: only super admins can see concerns in the inbox', function (): void {
    $id = db_insert('contact_messages', ['kind' => 'concern', 'name' => '', 'email' => '', 'subject' => 'Confidential concern', 'body' => 'Only for safeguarding']);
    act_as(fixture_admin('admin', ['enquiries']));
    $html = g_page(\Admin\Inbox::class, 'index', '/admin/inbox');
    not_contains('Only for safeguarding', $html, 'hidden from the list');
    same(404, throws(HttpException::class, static fn () => \Admin\Inbox::show(['id' => (string) $id]))->status);
    same(0, (int) q_val('SELECT COUNT(*) FROM contact_messages WHERE read_at IS NULL AND ' . inbox_kind_sql(current_user()) . ' AND id = ?', [$id]), 'not counted in the bell');
    act_as(fixture_admin());
    $html = g_page(\Admin\Inbox::class, 'index', '/admin/inbox');
    contains('Only for safeguarding', $html);
    $show = g_page(\Admin\Inbox::class, 'show', '/admin/inbox/' . $id, ['id' => (string) $id]);
    contains('Confidential concern', $show);
    contains('cannot be answered from here', $show, 'no reply form without an email');
    act_as(null);
});

test('concern form: the section renders the concern fields', function (): void {
    $html = builder_render([builder_make('contact', ['purpose' => 'concern', 'show_map' => false])], ['viewer' => null, 'page' => null, 'preview' => false]);
    contains('name="purpose" value="concern"', $html);
    contains('Send in confidence', $html);
    not_contains('name="send_copy"', $html, 'no confirmation email for concerns');
    $plain = builder_render([builder_make('contact', ['show_map' => false])], ['viewer' => null, 'page' => null, 'preview' => false]);
    not_contains('name="purpose"', $plain);
    contains('name="send_copy"', $plain);
});

test('registration wording and share image reach the page', function (): void {
    setting_set('org.charity_number', 'IT-12345');
    setting_set('org.registration_label', 'CAC registration no.');
    $mid = fixture_image_media();
    setting_set('site.share_image_media_id', $mid);
    $html = g_page(\Site\Search::class, 'show', '/search');
    contains('CAC registration no. IT-12345', $html);
    not_contains('Registered charity IT-12345', $html);
    ok((bool) preg_match('/<meta property="og:image" content="[^"]+">/', $html), 'the site share image is used');
    contains('summary_large_image', $html);

    // A builder page shares its hero's first photo.
    $hero = fixture_image_media();
    $url = builder_share_image([builder_make('rich_text'), builder_make('hero', ['slides' => [['media_id' => $hero, 'caption' => '']]])]);
    same(null, $url, 'only a hero that opens the page counts');
    $url = builder_share_image([builder_make('hero', ['slides' => [['media_id' => $hero, 'caption' => '']]])]);
    ok(preg_match('~^/share-image/' . $hero . '-[a-f0-9]{8}\.jpg$~', (string) $url) === 1, 'an address PHP answers: the web server refuses JPEGs in uploads/');
    $size = getimagesize((string) media_share_file(media_find($hero)));
    same([900, 473, 'image/jpeg'], [$size[0], $size[1], $size['mime']], 'cropped to the 1200 × 630 shape, never enlarged');
    same($url, builder_share_image([builder_make('hero', ['slides' => [['media_id' => $hero, 'caption' => '']]])]), 'made once, then reused');
    same(['width' => 900, 'height' => 473], array_slice((array) share_image_facts((string) $url), 0, 2), 'the page can say how large it is');
    ok(media_share_url(['focal_x' => 10] + media_find($hero)) !== $url, 'another focal point, another address: previews are kept by address');
    same(null, media_share_make(['visibility' => 'members'] + media_find($hero)), 'no link preview file for a members-only picture');

    setting_set('org.charity_number', '');
    setting_set('org.registration_label', 'Registered charity');
    setting_set('site.share_image_media_id', null);
});

test('member dashboard: the Birthdays box follows the birthdays feature switch', function (): void {
    $r = fixture_signup('dash-' . bin2hex(random_bytes(3)) . '@example.test');
    act_as((int) account_verify($r['token']));
    $html = static function (): string {
        request('GET', '/account');
        ob_start();
        try {
            \Account\Account::home([]);
        } finally {
            $out = (string) ob_get_clean();
        }
        return $out;
    };
    $saved = setting('features', []);
    $f = feature_switches();
    $f['birthdays'] = true;
    setting_set('features', $f);
    contains('<h2>Birthdays</h2>', $html());
    $f['birthdays'] = false;
    setting_set('features', $f);
    not_contains('<h2>Birthdays</h2>', $html(), 'hidden when birthdays are off');
    setting_set('features', $saved);
    act_as(null);
});
