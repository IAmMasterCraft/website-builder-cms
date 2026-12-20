<?php
declare(strict_types=1);

// The contact section's form setup: labels, optional fields, dropdowns chosen from a link,
// and the texts around the form. The handler reads the setup from the live page, never the post.

function cfs_section(array $settings): array
{
    $s = builder_new_section('contact');
    $s['settings'] = array_merge($s['settings'], ['show_map' => false, 'show_details' => false], $settings);
    return $s;
}

function cfs_render(array $section, array $get = [], array $session = []): string
{
    [$savedGet, $savedSession] = [$_GET, $_SESSION ?? []];
    $_GET = $get;
    $_SESSION = $session;
    try {
        return builder_render([$section], ['viewer' => null, 'page' => ['id' => 1], 'preview' => false]);
    } finally {
        [$_GET, $_SESSION] = [$savedGet, $savedSession];
    }
}

function cfs_questions(): array
{
    return [
        ['label' => 'Enquiry type', 'options' => "Course enquiry = course\nEmployer training = employer\nGeneral enquiry", 'required' => true],
        ['label' => 'Programme of interest', 'options' => "Flagship = flagship\nWider courses = wider-training, cava-assessor\nNot sure", 'required' => false],
    ];
}

/** Post the form to the handler and return where it redirects. */
function cfs_post(array $fields): string
{
    $_SESSION = [];
    request('POST', '/contact', $fields + ['_csrf' => csrf_token(), 'return' => '/contact-test', 'form_ts' => '']);
    $ts = time() - 10;
    $_POST['form_ts'] = $ts . '.' . substr(app_sign('contact|' . $ts), 0, 32);
    try {
        \Site\Contact::send([]);
    } catch (\Core\Redirect $r) {
        return $r->location;
    }
    throw new AssertionError('expected a redirect');
}

test('contact form setup: the old form is unchanged by default', function (): void {
    $html = cfs_render(cfs_section([]));
    contains('Your name', $html);
    contains('name="phone"', $html);
    contains('name="subject"', $html);
    contains('name="send_copy"', $html);
    contains('Send message', $html);
    contains('We use your details only to reply to you.', $html);
    not_contains('<select', $html);
    not_contains('name="organisation"', $html);
});

test('contact form setup: labels, optional fields, dropdowns and the privacy link', function (): void {
    $sec = cfs_section([
        'name_label' => 'Full name', 'email_label' => 'Email address', 'phone_label' => 'Telephone', 'show_subject' => false,
        'show_organisation' => true, 'show_role' => true, 'role_label' => 'Your role', 'questions' => cfs_questions(),
        'message_label' => 'Your message', 'submit_label' => 'Send enquiry', 'show_copy' => false,
        'privacy_note' => 'Please read our Privacy notice. Do not include <patient> records.', 'privacy_link_text' => 'Privacy notice', 'privacy_url' => '/privacy',
    ]);
    $html = cfs_render($sec);
    foreach (['Full name', 'Email address', 'Telephone', 'Organisation', 'Your role', 'Enquiry type', 'Programme of interest', 'Your message', 'Send enquiry'] as $t) {
        contains($t, $html);
    }
    not_contains('name="subject"', $html);
    not_contains('name="send_copy"', $html);
    contains('<a href="/privacy">Privacy notice</a>', $html);
    contains('&lt;patient&gt;', $html, 'the note is escaped');
    contains('<select id="cf-q0" name="q0" required>', $html);
    contains('<select id="cf-q1" name="q1">', $html, 'an optional dropdown is not required');
    contains('<option>Employer training</option>', $html);
    contains('name="section" value="' . $sec['id'] . '"', $html, 'the form names its section');
});

test('contact form setup: a link’s ?interest= code preselects a choice; a bad code is ignored', function (): void {
    $sec = cfs_section(['questions' => cfs_questions()]);
    contains('<option selected>Employer training</option>', cfs_render($sec, ['interest' => 'employer']));
    $wider = cfs_render($sec, ['interest' => 'cava-assessor']);
    contains('<option selected>Wider courses</option>', $wider, 'any of several codes');
    not_contains('<option selected>Employer training</option>', $wider);
    not_contains(' selected>', cfs_render($sec, ['interest' => '"><script>']));
    // The sender's last answer wins over the link.
    contains('<option selected>General enquiry</option>', cfs_render($sec, ['interest' => 'employer'], ['contact_old' => ['q0' => 'General enquiry']]));
    same('', \Sections\Contact::interest('Bad Code!'));
    same('flagship', \Sections\Contact::interest(' Flagship '));
});

test('contact form setup: the handler checks answers against the live page and puts them above the message', function (): void {
    $sec = cfs_section(['show_organisation' => true, 'questions' => cfs_questions(), 'subject_prefix' => 'Website enquiry']);
    $slug = 'contact-test-' . bin2hex(random_bytes(3));
    $pid = db_insert('pages', ['title' => 'Contact test', 'slug' => $slug, 'body' => '', 'status' => 'published', 'visibility' => 'public', 'sections' => builder_encode([$sec])]);
    $base = ['name' => 'Ada Visitor', 'email' => 'ada@example.test', 'message' => 'Please call me.', 'page_id' => (string) $pid, 'section' => $sec['id']];
    $before = (int) q_val('SELECT COALESCE(MAX(id), 0) FROM contact_messages');
    $savedTo = setting('contact.email', '');
    setting_set('contact.email', 'office@example.test');
    $dir = capture_mail();
    try {
        // A required dropdown left empty, and an answer not in the list: refused.
        cfs_post($base + ['q0' => '']);
        same('Choose an answer.', $_SESSION['contact_errors']['q0'] ?? null);
        cfs_post($base + ['q0' => 'Free laptops']);
        same('Choose one of the answers in the list.', $_SESSION['contact_errors']['q0'] ?? null);
        same(0, (int) q_val('SELECT COUNT(*) FROM contact_messages WHERE id > ?', [$before]));
        cfs_post($base + ['q0' => 'Employer training', 'q1' => 'Flagship', 'organisation' => 'St Example Hospital']);
        same(null, $_SESSION['contact_errors'] ?? null, 'accepted');
        $mails = captured($dir);
    } finally {
        mailer(null, true);
        setting_set('contact.email', $savedTo);
    }
    $msg = q_one('SELECT * FROM contact_messages WHERE id > ? ORDER BY id DESC LIMIT 1', [$before]);
    same('Website enquiry: Employer training', (string) $msg['subject']);
    same("Organisation: St Example Hospital\nEnquiry type: Employer training\nProgramme of interest: Flagship\n\nPlease call me.", (string) $msg['body']);
    same(1, count($mails), 'one email to the organisation');
    contains('Enquiry type: Employer training', $mails[0]);
    // A post naming another page or section gets no extra fields: its answers are not stored.
    cfs_post(['name' => 'Bo', 'email' => 'bo@example.test', 'message' => 'Plain', 'page_id' => (string) $pid, 'section' => 'nope', 'q0' => 'Injected', 'organisation' => 'Ignored']);
    $plain = q_one('SELECT * FROM contact_messages WHERE id > ? ORDER BY id DESC LIMIT 1', [$before]);
    same('Plain', (string) $plain['body']);
    same('Message from the website', (string) $plain['subject']);
    q('DELETE FROM contact_messages WHERE id > ?', [$before]);
    q('DELETE FROM pages WHERE id = ?', [$pid]);
});
