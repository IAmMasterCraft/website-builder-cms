<?php
declare(strict_types=1);

// Loads every helper and the class autoloader. Has no side effects (no
// session, no headers), so CLI scripts and tests can include it safely.
if (!defined('BASE')) {
    define('BASE', dirname(__DIR__));
}
// I5: while an update replaces files, commands wait for it (cron simply tries again next minute).
if (PHP_SAPI === 'cli' && !defined('GATHER_UPDATING') && getenv('GATHER_IGNORE_UPDATE') !== '1' && is_file(BASE . '/storage/updates/active.json')) {
    if (basename((string) ($_SERVER['argv'][0] ?? '')) !== 'cron') {
        fwrite(STDERR, "An update is being installed. Try again in a few minutes.\n");
    }
    exit(75);
}
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Za-z0-9_\\\\]+$/', $class)) {
        return;
    }
    $file = BASE . '/src/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

foreach ([
    'config', 'db', 'http', 'session', 'csrf', 'view', 'settings', 'time', 'text', 'ui', 'auth', 'admins', 'mail', 'email_templates', 'mailqueue', 'bounces', 'dns', 'webhooks', 'migrate',
    'media', 'media_bin', 'content', 'menus', 'search', 'feeds', 'chrome', 'design', 'theme', 'forms', 'inbox', 'enquiries', 'listings', 'builder', 'members', 'geo', 'favicon', 'cards', 'audience', 'campaigns', 'notices', 'birthdays', 'jobs', 'job_finder', 'features', 'comments', 'radio', 'analytics', 'backup', 'health', 'cron', 'install', 'demo', 'demo_rows', 'demo_kinds', 'help', 'impersonation', 'messages', 'currency', 'payments', 'business', 'portfolio', 'publishing', 'newsletter', 'podcast', 'readers', 'layout', 'structures', 'chapters', 'scope', 'country_choice', 'member_check', 'site_pack', 'workflow', 'volunteering', 'tiers', 'attachments', 'proposals', 'reports', 'certificates', 'artwork', 'expenses', 'partners', 'two_step', 'redirects', 'offsite', 'alerts', 'updates', 'seo', 'seo_graph', 'visibility', 'seo_check', 'audit_retention', 'form_builder',
] as $lib) {
    require BASE . '/src/lib/' . $lib . '.php';
}
