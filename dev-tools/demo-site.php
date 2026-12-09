<?php
declare(strict_types=1);

/*
 * Addendum F6: a throwaway demo site for screenshots and render checks.
 * Rebuilds the TEST database (tests/config.test.php, never the site's own)
 * as a fresh install of one kind with its demo content, a theme and that
 * theme's layout, then writes a config file for php -S:
 *
 *   php dev-tools/demo-site.php <charity|business|creator> <theme> <config-out> [--classic]
 *   GATHER_CONFIG=<config-out> php -S 127.0.0.1:8097 -t public public/index.php
 *
 *   php dev-tools/demo-site.php --clean     (empties the test database again;
 *                                            bin/check needs it empty)
 *
 * Staff login: admin@example.org with the password in GATHER_ADMIN_PASSWORD.
 * Dev only (not packaged).
 */
const DEMO_BASE = __DIR__ . '/..';
[$kind, $theme, $out] = [$argv[1] ?? '', $argv[2] ?? '', $argv[3] ?? ''];
$clean = $kind === '--clean';
if (!$clean && ($kind === '' || $theme === '' || $out === '')) {
    fwrite(STDERR, "Usage: php dev-tools/demo-site.php <kind> <theme> <config-out> [--classic]\n");
    exit(1);
}
$test = (array) require DEMO_BASE . '/tests/config.test.php';
$site = is_file(DEMO_BASE . '/config.php') ? (array) require DEMO_BASE . '/config.php' : [];
$key = static fn (array $c): string => strtolower((string) ($c['db']['host'] ?? '') . ':' . (string) ($c['db']['port'] ?? '') . '/' . (string) ($c['db']['name'] ?? ''));
if ($site !== [] && $key($test) === $key($site)) {
    fwrite(STDERR, "tests/config.test.php points at the site's own database; refusing.\n");
    exit(1);
}
putenv('GATHER_CONFIG=' . DEMO_BASE . '/tests/config.test.php');
require DEMO_BASE . '/src/load.php';
if ($clean) {
    drop_all_tables(db());
    echo "Test database emptied.\n";
    exit(0);
}
if (!array_key_exists($kind, demo_kinds()) || !array_key_exists($theme, theme_list())) {
    fwrite(STDERR, "Unknown kind or theme.\n");
    exit(1);
}
$password = getenv('GATHER_ADMIN_PASSWORD') ?: '';
if (password_problem($password) !== null) {
    fwrite(STDERR, "Set GATHER_ADMIN_PASSWORD (min 10 characters).\n");
    exit(1);
}
drop_all_tables(db());
migrate(db());
settings_all([]);
$adminId = create_user('admin@example.org', $password, 'super_admin', 'Admin', 'active', []);
site_kind_apply($kind, true);
setting_set('site.theme', $theme);
setting_set('layout', in_array('--classic', $argv, true) ? LAYOUT_CLASSIC : layout_theme_defaults($theme));
demo_load($kind, $adminId);
$cfg = $test;
$cfg['installed'] = true;
$cfg['debug'] = false;
$cfg['base_url'] = 'http://127.0.0.1:8097';
file_put_contents($out, '<?php return ' . var_export($cfg, true) . ";\n");
echo "$kind demo in $theme ready; config at $out\n";
