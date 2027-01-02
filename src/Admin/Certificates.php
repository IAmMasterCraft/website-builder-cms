<?php
declare(strict_types=1);

namespace Admin;

use Core\HttpException;
use Core\UploadException;

/**
 * H4 admin side (feature `certificates`, permission `members`).
 * Inauguration certificates: the list (current / replaced, chapter filter,
 * CSV), one certificate with its print page, issuing and reissuing. Chapter
 * admins see and print their chapters' certificates only; issuing and
 * reissuing need an admin limited to no chapter (the route guard answers
 * 403, and each handler checks again). A member's membership certificate
 * prints from the member's page. Certificate settings are the super admin's.
 */
final class Certificates
{
    private const PER = 50;

    /** Issuing changes what a chapter can show to the world: whole-site admins only. */
    private static function issuer(): array
    {
        $user = require_permission('members');
        if (admin_is_scoped($user)) {
            throw new HttpException(403);
        }
        return $user;
    }

    private static function filters(): array
    {
        $status = query_param('status', 'current');
        return [
            'status' => in_array($status, ['current', 'replaced', 'all'], true) ? $status : 'current',
            'chapter' => (string) max(0, input_int('chapter', 0, true)),
            'q' => mb_substr(query_param('q'), 0, 100),
        ];
    }

    private static function sqlFilters(array $f): array
    {
        return ['status' => $f['status'] === 'all' ? '' : $f['status']] + $f;
    }

    public static function index(array $p): void
    {
        $user = require_permission('members');
        $f = self::filters();
        $page = max(1, input_int('page', 1, true));
        $list = certificate_admin_list(self::sqlFilters($f), self::PER, ($page - 1) * self::PER);
        render('admin/certificates_index', [
            'title' => 'Certificates', 'rows' => $list['rows'], 'total' => $list['total'], 'page' => $page, 'per' => self::PER, 'filters' => $f,
            'counts' => certificate_status_counts(['chapter' => $f['chapter'], 'q' => $f['q']]), 'scoped' => admin_is_scoped($user),
            'chapters' => scope_chapter_options($user), 'branches_on' => feature_on('branches'),
        ], 'admin');
    }

    public static function csv(array $p): void
    {
        require_permission('members');
        $f = self::filters();
        $rows = certificate_csv_rows(self::sqlFilters($f));
        audit('export', 'certificates', null, (count($rows) - 1) . ' rows' . ($f['status'] !== 'all' ? ', ' . $f['status'] : ''));
        workflow_csv_out('certificates-' . gmdate('Y-m-d') . '.csv', $rows);
    }

    public static function show(array $p): void
    {
        $user = require_permission('members');
        $c = certificate_admin_find((int) $p['id']);
        render('admin/certificate_show', [
            'title' => 'Certificate ' . $c['number'], 'c' => $c, 'cert' => certificate_inauguration_data($c), 'can_issue' => !admin_is_scoped($user),
            'newer' => $c['replaced_by'] !== null ? q_one('SELECT id, number, issued_on FROM certificates WHERE id = ?', [(int) $c['replaced_by']]) : null,
            'older' => q_all('SELECT id, number, issued_on FROM certificates WHERE replaced_by = ?', [(int) $c['id']]),
            'chapter' => $c['chapter_id'] !== null ? chapter_find((int) $c['chapter_id']) : null,
            'extra_css' => ['assets/css/card.css', 'assets/css/certificate.css'],
        ], 'admin');
    }

    public static function printPage(array $p): void
    {
        require_permission('members');
        $c = certificate_admin_find((int) $p['id']);
        header('Cache-Control: private, no-store');
        render('account/certificate_print', ['title' => 'Certificate ' . $c['number'], 'certs' => [certificate_inauguration_data($c)], 'extra_css' => ['assets/css/certificate.css']], 'print');
    }

    private static function form(string $title, ?array $replacing, array $values, array $errors, int $status = 200): void
    {
        $s = certificate_settings();
        $levels = $s['levels'];
        if ($replacing !== null && !in_array((string) $replacing['level'], $levels, true)) {
            $levels[] = (string) $replacing['level']; // a level since removed from the list can be kept on a reissue
        }
        $options = [];
        foreach (chapter_tree_options() as $id => $label) {
            $options[(string) $id] = $label . (certificate_current_for_chapter((int) $id) !== null ? ' (has a certificate)' : '');
        }
        render('admin/certificate_form', [
            'title' => $title, 'replacing' => $replacing, 'values' => $values, 'errors' => $errors, 'levels' => $levels, 'chapters' => $options,
            'sig_images' => [1 => media_find((int) $s['sig1_media_id'] ?: null), 2 => media_find((int) $s['sig2_media_id'] ?: null)],
            'own_artwork' => artwork_picture('inauguration') !== null, 'ask_people' => artwork_wants_people(),
            'old_sigs' => $replacing !== null ? certificate_signatories($replacing) : [],
        ], 'admin', $status);
    }

    public static function create(array $p): void
    {
        self::issuer();
        $values = certificate_issue_defaults();
        $chapter = input_int('chapter', 0, true);
        if ($chapter > 0 && chapter_find($chapter) !== null) {
            $values['chapter_id'] = (string) $chapter;
        }
        self::form('Issue an inauguration certificate', null, $values, []);
    }

    public static function store(array $p): void
    {
        csrf_check();
        $admin = self::issuer();
        [$data, $errors] = certificate_issue_validate($_POST);
        if ($errors) {
            self::form('Issue an inauguration certificate', null, self::posted(), $errors, 422);
            return;
        }
        $id = certificate_issue($data, (int) $admin['id']);
        if ($id === null) {
            self::form('Issue an inauguration certificate', null, self::posted(), ['chapter_id' => 'This ' . chapter_word(false, true) . ' already has a certificate. Open it and choose Reissue to replace it.'], 409);
            return;
        }
        $number = (string) q_val('SELECT number FROM certificates WHERE id = ?', [$id]);
        scope_note_chapter($data['chapter_id']);
        audit('issue', 'certificate', $id, mb_substr($number . ': ' . $data['chapter_name'] . ' (' . $data['level'] . ', ' . $data['issued_on'] . ')', 0, 250));
        flash('Certificate ' . $number . ' issued. Print it or save it as a PDF from its print page.');
        redirect('/admin/certificates/' . $id);
    }

    public static function reissueForm(array $p): void
    {
        self::issuer();
        $c = certificate_admin_find((int) $p['id']);
        self::reissuable($c);
        self::form('Reissue certificate ' . $c['number'], $c, certificate_issue_defaults($c), []);
    }

    public static function reissue(array $p): void
    {
        csrf_check();
        $admin = self::issuer();
        $c = certificate_admin_find((int) $p['id']);
        self::reissuable($c);
        [$data, $errors] = certificate_issue_validate($_POST, $c);
        if ($errors) {
            self::form('Reissue certificate ' . $c['number'], $c, self::posted() + ['chapter_id' => (string) $c['chapter_id']], $errors, 422);
            return;
        }
        // The chapter's current name goes on the new certificate.
        $id = certificate_issue($data, (int) $admin['id'], (int) $c['id']);
        if ($id === null) {
            flash('This certificate was replaced meanwhile. Open the newest one to reissue it again.', 'error');
            redirect('/admin/certificates/' . $c['id']);
        }
        $number = (string) q_val('SELECT number FROM certificates WHERE id = ?', [$id]);
        audit('reissue', 'certificate', $id, mb_substr($number . ' replaces ' . $c['number'] . ': ' . $data['chapter_name'] . ' (' . $data['level'] . ', ' . $data['issued_on'] . ')', 0, 250));
        flash('Certificate ' . $number . ' issued. The old one (' . $c['number'] . ') now shows as replaced when checked.');
        redirect('/admin/certificates/' . $id);
    }

    private static function reissuable(array $c): void
    {
        if ($c['status'] !== 'current' || $c['chapter_id'] === null || chapter_find((int) $c['chapter_id']) === null) {
            flash($c['status'] !== 'current' ? 'Only the current certificate can be reissued.' : 'This ' . chapter_word(false, true) . ' no longer exists.', 'error');
            redirect('/admin/certificates/' . $c['id']);
        }
    }

    /** The form as posted (strings only), to show it again. */
    private static function posted(): array
    {
        $v = [];
        foreach (['chapter_id', 'level', 'issued_on', 'sig1_name', 'sig1_title', 'sig1_image', 'sig2_name', 'sig2_title', 'sig2_image', 'people'] as $k) {
            $v[$k] = mb_substr(input($k), 0, $k === 'people' ? 2000 : 200);
        }
        return $v;
    }

    /** A member's membership certificate (from the member's page). */
    public static function member(array $p): void
    {
        require_permission('members');
        if (!feature_on('certificates')) {
            abort(404);
        }
        $m = q_one("SELECT m.*, u.status, u.role FROM members m JOIN users u ON u.id = m.user_id WHERE m.id = ? AND u.role = 'member'", [(int) $p['id']]);
        if ($m === null) {
            abort(404);
        }
        scope_require_chapter($m['chapter_id'] !== null ? (int) $m['chapter_id'] : null);
        $cert = certificate_for_member($m);
        if ($cert === null) {
            flash('Only active members with a member number have a certificate.', 'error');
            redirect('/admin/members/' . $m['id']);
        }
        header('Cache-Control: private, no-store');
        render('account/certificate_print', ['title' => 'Certificate: ' . member_full_name($m), 'certs' => [certificate_member_data($m, $cert)], 'extra_css' => ['assets/css/certificate.css']], 'print');
    }

    // ---- Settings (super admin) ----------------------------------------------------------------------

    public static function settings(array $p): void
    {
        require_permission('super_admin');
        $s = certificate_settings();
        $values = $s;
        $values['levels'] = implode("\n", $s['levels']);
        self::settingsForm($values, []);
    }

    private static function settingsForm(array $values, array $errors, int $status = 200): void
    {
        $s = certificate_settings();
        render('admin/certificate_settings', [
            'title' => 'Certificate settings', 'values' => $values, 'errors' => $errors,
            'seal' => media_find((int) $s['seal_media_id'] ?: null), 'logo' => media_find((int) setting('site.logo_media_id', 0) ?: null),
            'sig_images' => [1 => media_find((int) $s['sig1_media_id'] ?: null), 2 => media_find((int) $s['sig2_media_id'] ?: null)],
        ], 'admin', $status);
    }

    public static function saveSettings(array $p): void
    {
        csrf_check();
        $admin = require_permission('super_admin');
        $s = certificate_settings();
        $v = [];
        foreach (['membership_title', 'membership_wording', 'inauguration_title', 'inauguration_wording', 'levels', 'border', 'sig1_name', 'sig1_title', 'sig2_name', 'sig2_title'] as $k) {
            $v[$k] = is_string($_POST[$k] ?? null) ? str_replace("\r\n", "\n", trim($_POST[$k])) : '';
        }
        $errors = [];
        foreach (['membership', 'inauguration'] as $kind) {
            $t = $v[$kind . '_title'];
            if ($t === '' || mb_strlen($t) > CERT_TITLE_MAX || preg_match('/\R/', $t)) {
                $errors[$kind . '_title'] = 'Enter a title of up to ' . CERT_TITLE_MAX . ' characters.';
            }
            if (($e = certificate_wording_problem($kind, $v[$kind . '_wording'])) !== null) {
                $errors[$kind . '_wording'] = $e;
            }
        }
        $levels = lines_to_list($v['levels'], 20, 80);
        if ($levels === []) {
            $errors['levels'] = 'Give at least one level.';
        }
        if (!isset(CERT_BORDERS[$v['border']])) {
            $errors['border'] = 'Choose a border style.';
        }
        foreach (['sig1_name', 'sig1_title', 'sig2_name', 'sig2_title'] as $k) {
            if (mb_strlen($v[$k]) > 80 || preg_match('/\R/', $v[$k])) {
                $errors[$k] = 'Keep this on one line, under 80 characters.';
            }
        }
        // The seal is shown to anyone who sees a certificate (public, like the logo); signature images
        // only to admins (private, folder "certificates": see media_can_view()).
        $uploads = [];
        foreach (['seal' => ['seal_media_id', 'public', 'Certificate seal'], 'sig1_image' => ['sig1_media_id', 'private', 'Certificate signature 1'], 'sig2_image' => ['sig2_media_id', 'private', 'Certificate signature 2']] as $field => [$key, $visibility, $title]) {
            $file = $_FILES[$field] ?? null;
            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $u = media_upload_from_files($file);
                    $uploads[$key] = media_store($u['tmp'], $u['name'], $u['size'], (int) $admin['id'], true, ['kind' => 'image', 'visibility' => $visibility, 'folder' => 'certificates', 'title' => $title]);
                } catch (UploadException $e) {
                    $errors[$field] = $e->getMessage();
                }
            }
        }
        if ($errors) {
            foreach ($uploads as $id) {
                media_delete((int) $id);
            }
            self::settingsForm($v, $errors, 422);
            return;
        }
        $media = [];
        foreach (['seal' => 'seal_media_id', 'sig1_image' => 'sig1_media_id', 'sig2_image' => 'sig2_media_id'] as $field => $key) {
            $media[$key] = $uploads[$key] ?? (input($field . '_remove') === '1' ? 0 : (int) $s[$key]);
        }
        setting_set('certificates', [
            'membership_title' => $v['membership_title'], 'membership_wording' => $v['membership_wording'],
            'inauguration_title' => $v['inauguration_title'], 'inauguration_wording' => $v['inauguration_wording'],
            'levels' => $levels, 'border' => $v['border'],
            'sig1_name' => $v['sig1_name'], 'sig1_title' => $v['sig1_title'], 'sig2_name' => $v['sig2_name'], 'sig2_title' => $v['sig2_title'],
        ] + $media);
        audit('update', 'settings', null, 'certificate settings');
        flash('Certificate settings saved. Certificates already issued show the new wording and design the next time they are opened.');
        redirect('/admin/settings/certificates');
    }
}
