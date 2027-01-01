<?php
declare(strict_types=1);

// A small S3 look-alike for the I3 tests: php -S 127.0.0.1:port s3_server.php
// Objects live in S3_DIR. It works the signature out by itself and refuses wrong ones.
$dir = (string) getenv('S3_DIR');
$fail = static function (int $status, string $code): never {
    http_response_code($status);
    header('Content-Type: application/xml');
    echo "<?xml version=\"1.0\"?><Error><Code>$code</Code></Error>";
    exit;
};
$body = (string) file_get_contents('php://input');
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if (!preg_match('#^AWS4-HMAC-SHA256 Credential=([^/]+)/(\d{8})/([^/]+)/s3/aws4_request, SignedHeaders=([a-z0-9;-]+), Signature=([0-9a-f]{64})$#', $auth, $m)) {
    $fail(403, 'AccessDenied');
}
[, $id, $day, $region, $names, $sig] = $m;
if ($id !== 'TESTKEY') {
    $fail(403, 'InvalidAccessKeyId');
}
$headers = '';
foreach (explode(';', $names) as $n) {
    $headers .= $n . ':' . trim((string) ($_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $n))] ?? '')) . "\n";
}
$hash = (string) ($_SERVER['HTTP_X_AMZ_CONTENT_SHA256'] ?? '');
if ($hash !== hash('sha256', $body)) {
    $fail(400, 'XAmzContentSHA256Mismatch');
}
$uri = explode('?', (string) $_SERVER['REQUEST_URI'], 2);
$canonical = $_SERVER['REQUEST_METHOD'] . "\n" . $uri[0] . "\n" . ($uri[1] ?? '') . "\n" . $headers . "\n" . $names . "\n" . $hash;
$date = (string) ($_SERVER['HTTP_X_AMZ_DATE'] ?? '');
$k = 'AWS4test-secret';
foreach ([$day, $region, 's3', 'aws4_request'] as $p) {
    $k = hash_hmac('sha256', $p, $k, true);
}
if (abs(time() - (int) strtotime($date)) > 900 || !hash_equals(hash_hmac('sha256', "AWS4-HMAC-SHA256\n$date\n$day/$region/s3/aws4_request\n" . hash('sha256', $canonical), $k), $sig)) {
    $fail(403, 'SignatureDoesNotMatch');
}
$parts = explode('/', ltrim(rawurldecode($uri[0]), '/'), 2);
if ($parts[0] !== 'bucket') {
    $fail(404, 'NoSuchBucket');
}
$file = $dir . '/' . rawurlencode($parts[1] ?? '');
switch ($_SERVER['REQUEST_METHOD']) {
    case 'PUT':
        if (is_file($dir . '/FULL')) {
            $fail(507, 'QuotaExceeded');
        }
        file_put_contents($file, $body);
        break;
    case 'GET':
        is_file($file) ? readfile($file) : $fail(404, 'NoSuchKey');
        break;
    case 'DELETE':
        if (is_file($file)) {
            unlink($file);
        }
        http_response_code(204);
        break;
}
