<?php
declare(strict_types=1);

// The certificate check section: ID rules, the lookup address, cleaning the
// service's answer, and what the section shows for each outcome. The live
// lookup itself needs the network and is checked by hand against a real service.

use Sections\CertificateCheck;

/** Render one certificate check section with ?certificate=… set. */
function cert_check_render(array $settings, string $id, bool $preview = false): string
{
    $saved = $_GET;
    $_GET = $id === '' ? [] : ['certificate' => $id];
    try {
        $s = builder_new_section('certificate_check');
        $s['settings'] = array_merge($s['settings'], $settings);
        return builder_render([$s], ['viewer' => null, 'page' => null, 'preview' => $preview]);
    } finally {
        $_GET = $saved;
    }
}

test('certificate IDs: the safe default and an admin pattern', function (): void {
    ok(CertificateCheck::idValid('T21-MH-20260212-5195', ''), 'default accepts letters, digits and dashes');
    ok(!CertificateCheck::idValid('T21 MH', ''), 'no spaces');
    ok(!CertificateCheck::idValid('../etc/passwd', ''), 'no path characters');
    ok(!CertificateCheck::idValid('ABC', ''), 'at least four characters');
    $p = '^T21-[A-Z]{2,4}-\d{8}-\d{4}$';
    ok(CertificateCheck::idValid('T21-MH-20260212-5195', $p), 'matches the pattern');
    ok(!CertificateCheck::idValid('T21-M-20260212-5195', $p), 'refused by the pattern');
    ok(CertificateCheck::idValid('T21-MH-20260212-5195', '^T21-[A-Z{2'), 'a broken pattern falls back to the default');
    ok(!CertificateCheck::idValid('T21 MH', '.*'), 'a loose pattern never lets unsafe characters through');
});

test('the lookup address is https, with the ID encoded in place of {id}', function (): void {
    same('https://example.org/api/verify?id=T21-MH-1', CertificateCheck::lookupUrl('https://example.org/api/verify?id={id}', 'T21-MH-1'));
    same(null, CertificateCheck::lookupUrl('', 'X'), 'empty');
    same(null, CertificateCheck::lookupUrl('https://example.org/api/verify', 'X'), 'no {id}');
    same(null, CertificateCheck::lookupUrl('http://example.org/?id={id}', 'X'), 'not https');
    same(null, CertificateCheck::lookupUrl('https://user:pw@example.org/?id={id}', 'X'), 'no credentials');
    same(null, CertificateCheck::lookupUrl('https://example.org:8443/?id={id}', 'X'), 'no port');
    same(null, CertificateCheck::lookupUrl('file:///etc/passwd?{id}', 'X'), 'no other schemes');
});

test('the service answer keeps only known text fields', function (): void {
    $c = CertificateCheck::clean(['certificate_id' => 'T21-MH-20260212-5195', 'student_name' => ' James Thompson ', 'status' => 'VALID',
        'issue_date' => '2026-02-12', 'extra' => 'ignored', 'level' => ['not', 'text'], 'course_title' => '']);
    same(['certificate_id' => 'T21-MH-20260212-5195', 'student_name' => 'James Thompson', 'issue_date' => '2026-02-12', 'status' => 'valid'], $c);
    same('12 February 2026', CertificateCheck::date('2026-02-12'));
    same('12 February 2026', CertificateCheck::date('2026-02-12T00:00:00Z'));
    same('soon', CertificateCheck::date('soon'));
});

test('the section shows the form, and refuses bad IDs before any lookup', function (): void {
    $settings = ['lookup_url' => 'https://example.invalid/api/verify?id={id}', 'id_pattern' => '^T21-[A-Z]{2,4}-\d{8}-\d{4}$', 'id_example' => 'T21-MH-20260212-5195'];
    $html = cert_check_render($settings, '');
    contains('blk-certificate-check', $html);
    contains('name="certificate"', $html);
    contains('For example T21-MH-20260212-5195', $html);
    not_contains('member-check-result', $html, 'no result before a check');

    $html = cert_check_render($settings, '<script>alert(1)</script>');
    contains('Not a certificate ID', $html);
    not_contains('<script>alert(1)', $html, 'the ID is escaped');

    $html = cert_check_render($settings, 't21-mh-20260212-5195', true);
    contains('not looked up in the page preview', $html, 'the editor preview never calls the service');
    contains('value="T21-MH-20260212-5195"', $html, 'the ID is upper-cased');
});

test('without a lookup address the fallback message shows', function (): void {
    $html = cert_check_render(['lookup_url' => '', 'fallback' => 'Email admin@example.test to check a certificate.'], 'T21-MH-20260212-5195');
    contains('Check not available', $html);
    contains('Email admin@example.test to check a certificate.', $html);
});

test('lookups are rate limited per visitor', function (): void {
    $bucket = 'certcheck:' . client_ip();
    q('DELETE FROM rate_hits WHERE bucket = ?', [$bucket]);
    for ($i = 0; $i < CertificateCheck::RATE_MAX; $i++) {
        rate_hit($bucket);
    }
    $html = cert_check_render(['lookup_url' => 'https://example.invalid/api/verify?id={id}'], 'T21-MH-20260212-5195');
    contains('Too many checks', $html);
    q('DELETE FROM rate_hits WHERE bucket = ?', [$bucket]);
});

test('an unreachable service shows the fallback message', function (): void {
    $bucket = 'certcheck:' . client_ip();
    q('DELETE FROM rate_hits WHERE bucket = ?', [$bucket]);
    $html = cert_check_render(['lookup_url' => 'https://host.invalid/api/verify?id={id}', 'fallback' => 'Try again later.'], 'T21-MH-20260212-5195');
    contains('Check not available', $html);
    contains('Try again later.', $html);
    q('DELETE FROM rate_hits WHERE bucket = ?', [$bucket]);
});
