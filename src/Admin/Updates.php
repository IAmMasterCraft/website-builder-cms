<?php
declare(strict_types=1);

namespace Admin;

/** Updates (I5, super admin): check a package, then hand over to src/updater/apply.php. */
final class Updates
{
    public static function index(array $p): void
    {
        require_permission('super_admin');
        $old = take_old_input();
        $staged = update_staged();
        $plan = null;
        $problem = null;
        if ($staged !== null) {
            try {
                $plan = update_plan($staged);
            } catch (\DomainException $e) {
                $problem = $e->getMessage();
            }
        }
        header('Cache-Control: no-store');
        render('admin/updates', [
            'title' => 'Updates', 'installed' => updates_installed(), 'pending' => health_pending_migrations(), 'blocked' => updates_blocked(), 'has_key' => updates_keys() !== [],
            'staged' => $staged, 'plan' => $plan, 'problem' => $problem, 'last' => update_last(), 'latest' => $_SESSION['update_latest'] ?? null, 'errors' => $old['errors'],
            'max_upload' => min(array_filter([ini_bytes((string) ini_get('upload_max_filesize')), ini_bytes((string) ini_get('post_max_size')), UPDATE_MAX_BYTES], static fn (int $n): bool => $n > 0)),
            'curl' => function_exists('curl_init'), 'two_step' => two_step_on(),
        ], 'admin');
    }

    /** Ask GitHub for the newest release. */
    public static function check(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        self::attempt(static function (): void {
            $_SESSION['update_latest'] = update_github_latest() + ['at' => time()];
            audit('check', 'update', null, 'newest release: ' . $_SESSION['update_latest']['version']);
        });
    }

    public static function download(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        self::attempt(static function (): void {
            $s = update_github_fetch();
            audit('upload', 'update', null, 'Gather ' . $s['version'] . ' downloaded from GitHub');
            flash('Downloaded and checked. It is ready to install.');
        });
    }

    public static function upload(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        self::attempt(static function (): void {
            $f = $_FILES['package'] ?? null;
            $err = is_array($f) ? ($f['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                throw new \DomainException('The file is larger than this server accepts. Raise upload_max_filesize and post_max_size, or download from GitHub.');
            }
            if ($err !== UPLOAD_ERR_OK || !is_string($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
                throw new \DomainException('Choose the .zip file first.');
            }
            $s = update_stage($f['tmp_name']);
            audit('upload', 'update', null, 'Gather ' . $s['version'] . ' uploaded');
            flash('Checked. It is ready to install.');
        });
    }

    public static function discard(array $p): void
    {
        csrf_check();
        require_permission('super_admin');
        self::attempt(static function (): void {
            update_discard();
            audit('delete', 'update', null, 'waiting package removed');
            flash('Removed.');
        });
    }

    /** Install what is waiting, or (without a package) run only the database step. */
    public static function install(array $p): void
    {
        csrf_check();
        $me = require_permission('super_admin');
        $staged = input('database_only') === '1' ? null : (update_staged() ?? redirect('/admin/updates'));
        $problem = confirm_identity($me, is_string($_POST['up_password'] ?? null) ? $_POST['up_password'] : '', input('up_code'));
        if ($problem !== null) {
            remember_input([], [str_contains($problem, 'password') ? 'up_password' : 'up_code' => $problem]);
            redirect('/admin/updates#install');
        }
        self::attempt(static function () use ($staged, $me): void {
            audit('start', 'update', null, $staged !== null ? 'installing Gather ' . $staged['version'] : 'database step');
            redirect(update_start($staged, (int) $me['id']));
        });
    }

    private static function attempt(callable $fn): never
    {
        if (function_exists('set_time_limit')) {
            set_time_limit(600);
        }
        try {
            $fn();
        } catch (\DomainException $e) {
            flash($e->getMessage(), 'error');
        } catch (\Core\Redirect $r) {
            throw $r;
        } catch (\Throwable $e) { // a full disk or a folder that cannot be written to, mostly
            error_log('updates: ' . $e);
            flash('That did not work, and nothing was changed: ' . mb_substr(str_replace(BASE . '/', '', $e->getMessage()), 0, 250), 'error');
        }
        redirect('/admin/updates');
    }
}
