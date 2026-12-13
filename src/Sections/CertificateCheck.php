<?php
declare(strict_types=1);

namespace Sections;

/**
 * Checks a certificate ID against an outside lookup service (for example a
 * learning platform's own verification API) and shows the answer: valid,
 * expired or another status, or not found.
 *
 * The visitor's form is a GET to the same page (?certificate=ID). The lookup
 * runs on the server, so the service needs no CORS headers and its address
 * stays out of the page. Only HTTPS, no redirects, a short timeout, a size
 * cap and a per-visitor rate limit.
 *
 * The service answers JSON shaped like
 *   {"found": true, "certificate": {"certificate_id": "...", "student_name": "...",
 *    "course_title": "...", "level": "...", "issue_date": "2026-02-12",
 *    "expiry_date": "2029-02-12", "status": "valid", "issued_by": "..."}}
 * or {"found": false}. Fields it leaves out are not shown.
 */
final class CertificateCheck extends Section
{
    public const KEY = 'certificate_check';
    public const LABEL = 'Certificate check';
    public const DESCRIPTION = 'Visitors enter a certificate ID and see whether it is valid, from your certificate service.';
    public const GROUP = 'Contact & embeds';

    /** Lookups one visitor may make in ten minutes. */
    public const RATE_MAX = 20;

    public static function schema(): array
    {
        return array_merge(self::headerFields('Check a certificate', 'Enter the certificate ID printed on the certificate.'), [
            ['key' => 'lookup_url', 'type' => 'text', 'label' => 'Lookup address', 'max' => 300, 'default' => '',
                'help' => 'The https:// address of your certificate service, with {id} where the certificate ID goes, e.g. https://example.org/api/verify?id={id}. Empty: the form shows the fallback message.'],
            ['key' => 'id_pattern', 'type' => 'text', 'label' => 'ID format (regular expression, optional)', 'max' => 120, 'default' => '',
                'help' => 'For example ^T21-[A-Z]{2,4}-\d{8}-\d{4}$. IDs that do not match are refused before any lookup. Empty: letters, digits and dashes, 4 to 40 characters.'],
            ['key' => 'id_example', 'type' => 'text', 'label' => 'Example ID shown under the field', 'max' => 60, 'default' => ''],
            ['key' => 'fallback', 'type' => 'textarea', 'label' => 'When the check cannot be made', 'max' => 300,
                'default' => 'We could not check this certificate just now. Please try again later or contact us.'],
        ]);
    }

    public static function data(array $settings, array $ctx): array
    {
        $raw = query_param('certificate');
        $out = ['id' => mb_substr($raw, 0, 60), 'state' => 'idle', 'error' => '', 'cert' => []];
        if ($raw === '') {
            return $out;
        }
        $id = strtoupper(trim($raw));
        $out['id'] = mb_substr($id, 0, 60);
        if (!self::idValid($id, (string) ($settings['id_pattern'] ?? ''))) {
            $example = trim((string) ($settings['id_example'] ?? ''));
            $out['state'] = 'invalid';
            $out['error'] = 'That does not look like a certificate ID.' . ($example !== '' ? ' It should look like ' . $example . '.' : '');
            return $out;
        }
        $url = self::lookupUrl((string) ($settings['lookup_url'] ?? ''), $id);
        if ($url === null || !empty($ctx['preview'])) {
            $out['state'] = $url === null ? 'unavailable' : 'preview';
            return $out;
        }
        $bucket = 'certcheck:' . client_ip();
        if (rate_limited($bucket, self::RATE_MAX, 600)) {
            $out['state'] = 'limited';
            return $out;
        }
        rate_hit($bucket);
        $answer = self::fetch($url);
        if ($answer === null) {
            $out['state'] = 'unavailable';
            return $out;
        }
        if (($answer['found'] ?? false) !== true || !is_array($answer['certificate'] ?? null)) {
            $out['state'] = 'not_found';
            return $out;
        }
        $out['state'] = 'found';
        $out['cert'] = self::clean($answer['certificate']);
        return $out;
    }

    /** Is the ID acceptable: the admin's pattern, or the safe default. A broken pattern falls back to the default. */
    public static function idValid(string $id, string $pattern): bool
    {
        if (!preg_match('/^[A-Z0-9-]{4,40}$/', $id)) {
            return false; // always: nothing else ever reaches the lookup address
        }
        $pattern = trim($pattern);
        if ($pattern === '') {
            return true;
        }
        $regex = '~' . str_replace('~', '\~', $pattern) . '~';
        set_error_handler(static fn (): bool => true);
        try {
            $ok = preg_match($regex, $id);
        } finally {
            restore_error_handler();
        }
        return $ok === false ? true : $ok === 1;
    }

    /** The lookup address with the ID in place, or null when it is not a plain https address with {id}. */
    public static function lookupUrl(string $template, string $id): ?string
    {
        $template = trim($template);
        if ($template === '' || !str_contains($template, '{id}')) {
            return null;
        }
        $url = str_replace('{id}', rawurlencode($id), $template);
        $p = parse_url($url);
        if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https' || ($p['host'] ?? '') === ''
            || isset($p['user']) || isset($p['pass']) || isset($p['port']) || isset($p['fragment'])) {
            return null;
        }
        return $url;
    }

    /** GET the address; the decoded JSON object, or null on any failure. */
    private static function fetch(string $url): ?array
    {
        $ctx = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 5, 'follow_location' => 0, 'ignore_errors' => true,
                'header' => "Accept: application/json\r\nUser-Agent: Gather certificate check\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        set_error_handler(static fn (): bool => true);
        try {
            $body = file_get_contents($url, false, $ctx, 0, 65536);
        } finally {
            restore_error_handler();
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        // 200 with an answer, or 404 with {"found": false}: services differ in how they say "not found".
        if ($body === false || ($status !== 200 && $status !== 404)) {
            return null;
        }
        try {
            $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($data) || ($status === 404 && ($data['found'] ?? null) !== false)) {
            return null; // a 404 counts only when it says found: false
        }
        return $data;
    }

    /** Keep the known text fields, as short strings. @return array<string,string> */
    public static function clean(array $c): array
    {
        $out = [];
        foreach (['certificate_id', 'student_name', 'course_title', 'course_category', 'level', 'issue_date', 'expiry_date', 'status', 'issued_by', 'company_name', 'company_number'] as $k) {
            $v = $c[$k] ?? '';
            if (is_string($v) || is_int($v)) {
                $v = trim((string) $v);
                if ($v !== '') {
                    $out[$k] = mb_substr($v, 0, 200);
                }
            }
        }
        $out['status'] = strtolower($out['status'] ?? '');
        return $out;
    }

    /** A date from the service (YYYY-MM-DD…) as "12 February 2026"; other text as given. */
    public static function date(string $v): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return (new \DateTimeImmutable($m[1] . '-' . $m[2] . '-' . $m[3]))->format('j F Y');
        }
        return $v;
    }
}
