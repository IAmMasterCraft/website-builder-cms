<?php
declare(strict_types=1);

// Built-in dev server: let it serve real files under public/ directly. Text
// assets are gzipped and versioned ones cached, like .htaccess does on Apache,
// so local Lighthouse runs measure what production sends.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $gzip = str_contains((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip');
    if ($file !== __DIR__ . '/' && is_file($file) && !str_ends_with($file, '.php')) {
        $types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'txt' => 'text/plain; charset=utf-8'];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $cache = isset($_GET['v']) || str_contains($file, '/assets/fonts/') || str_contains($file, '/uploads/');
        if (!$gzip || !isset($types[$ext]) || realpath($file) === false || !str_starts_with((string) realpath($file), __DIR__ . '/')) {
            if ($cache) {
                header('Cache-Control: public, max-age=31536000, immutable');
            }
            return false;
        }
        header('Content-Type: ' . $types[$ext]);
        header('Content-Encoding: gzip');
        header('Vary: Accept-Encoding');
        header('X-Content-Type-Options: nosniff');
        if ($cache) {
            header('Cache-Control: public, max-age=31536000, immutable');
        }
        echo gzencode((string) file_get_contents($file), 6);
        return true;
    }
    $devPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if ($gzip && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !preg_match('#^/(media|downloads|admin/backups|api/radio|theme-preview|uploads)/#', $devPath)) {
        ob_start('ob_gzhandler');
    }
}

// I5: while an update is being installed, its own small program answers every request.
if (is_file(__DIR__ . '/../storage/updates/active.json') && is_file(__DIR__ . '/../storage/updates/active/apply.php')) {
    require __DIR__ . '/../storage/updates/active/apply.php';
    if (upd_web(dirname(__DIR__))) {
        exit;
    }
}

require __DIR__ . '/../src/bootstrap.php';
require BASE . '/src/routes.php';

use Core\HttpException;
use Core\Redirect;

$path = request_path();
$method = request_method();

try {
    if (!app_installed()) {
        // C1: the installer shows the default site icon too.
        $isIcon = (bool) preg_match('#^/(favicon\.ico|apple-touch-icon\.png|site\.webmanifest|icons/[a-f0-9]{16}/)#', $path);
        if (!$isIcon && !str_starts_with($path, '/install')) {
            redirect('/install');
        }
        $match = $isIcon ? app_routes()->match($method, $path) : install_routes()->match($method, $path);
    } else {
        if (str_starts_with($path, '/install')) {
            throw new HttpException(404);
        }
        if ($method === 'GET' && !str_starts_with($path, '/admin')) {
            publish_due_lazily();
            if (($analytics = analytics_config()) !== null) {
                header('Content-Security-Policy: ' . csp_header_value($analytics));
            }
        }
        // J2: a site hidden from search engines says so on every answer (pages, files, feeds).
        if (search_hidden()) {
            header('X-Robots-Tag: noindex, nofollow');
        }
        // B2: the one central check while an admin views the site as a member
        // (expiry, revoked admin session, restricted actions).
        impersonation_guard($method, $path);
        // E1: a switched-off feature's pages, actions and admin screens answer 404.
        feature_guard($path);
        // G5: a chapter admin reaches only the admin screens that work inside a chapter (403 elsewhere).
        scope_route_guard($path);
        $match = app_routes()->match($method, $path);
    }
    [$class, $action] = $match['handler'];
    $class::$action($match['params']);
} catch (Redirect $r) {
    header('Location: ' . $r->location, true, $r->status);
} catch (HttpException $e) {
    // I2: a page that is not there may have moved.
    if ($e->status === 404 && in_array($method, ['GET', 'HEAD'], true) && app_installed() && ($moved = redirect_for_request((string) ($_SERVER['REQUEST_URI'] ?? '/'))) !== null) {
        header('Location: ' . $moved[0], true, $moved[1]);
        exit;
    }
    render_error($e->status, $e->getMessage(), $path);
} catch (Throwable $e) {
    error_log((string) $e);
    if (config('debug') === true) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo (string) $e;
    } else {
        render_error(500, 'Something went wrong on our side. Please try again in a moment.', $path);
    }
}

// L6: one more for today's totals when a search engine or an AI assistant sent the visitor.
if (app_installed()) {
    visit_count($path, (int) http_response_code());
}

// I4: notice that cron has stopped, once the page is on its way.
if (app_installed()) {
    alert_after_response($path);
}

/** Designed error page; falls back to plain text if the page itself fails. */
function render_error(int $status, string $message, string $path): void
{
    try {
        if ($status === 405) {
            header('Allow: GET, POST');
        }
        $admin = str_starts_with($path, '/admin') && app_installed() && is_staff(current_user());
        render($admin ? 'admin/error' : 'site/error', ['status' => $status, 'message' => $message, 'title' => HttpException::reason($status)], $admin ? 'admin' : (app_installed() ? 'site' : 'bare'), $status);
    } catch (Throwable $e) {
        error_log('Error page failed: ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $status . ' ' . HttpException::reason($status);
    }
}
