<?php
declare(strict_types=1);

// Test bootstrap: loads helpers without a session or headers and points the
// app at tests/config.test.php (the gather_test database).
putenv('GATHER_CONFIG=' . __DIR__ . '/config.test.php');
if (!is_file(__DIR__ . '/config.test.php')) {
    fwrite(STDERR, "Missing tests/config.test.php (copy tests/config.test.example.php).\n");
    exit(2);
}
// Never run against the site's own database: the tests drop every table.
(static function (): void {
    $test = (array) require __DIR__ . '/config.test.php';
    $site = is_file(__DIR__ . '/../config.php') ? (array) require __DIR__ . '/../config.php' : [];
    $key = static fn (array $c): string => strtolower((string) ($c['db']['host'] ?? '') . ':' . (string) ($c['db']['port'] ?? '') . '/' . (string) ($c['db']['name'] ?? ''));
    if ($site !== [] && $key($test) === $key($site)) {
        fwrite(STDERR, "tests/config.test.php points at the same database as config.php; refusing to run.\n");
        exit(2);
    }
})();
require __DIR__ . '/../src/load.php';
$_SESSION = [];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
// Expected failures (simulated SMTP errors) are logged here, not printed.
ini_set('error_log', BASE . '/storage/logs/test-error.log');
// Tests never hit real DNS (A5 MX checks): unknown domains answer "unknown"
// unless a test injects its own resolver; reserved test names need no lookup.
dns_resolver(static fn (string $domain): string => 'unknown');
