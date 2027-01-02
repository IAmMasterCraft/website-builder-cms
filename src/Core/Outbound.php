<?php
declare(strict_types=1);

namespace Core;

/**
 * Requests to an address that comes from a setting. HTTPS and the open
 * internet only, unless config.php names the host; the request then goes to
 * the IP address that was checked, and redirects are not followed.
 */
final class Outbound
{
    /**
     * @param string $what names the service in messages, e.g. "the backup storage"
     * @param string $allowKey config.php key listing private hosts that are meant
     * @return array{0:string,1:int,2:string} host, port, IP address. Throws DomainException.
     */
    public static function target(string $url, string $what, string $allowKey): array
    {
        $p = parse_url($url);
        $p = is_array($p) ? $p : [];
        $host = strtolower((string) ($p['host'] ?? ''));
        $scheme = strtolower((string) ($p['scheme'] ?? ''));
        $allowed = in_array($host, array_map(static fn (mixed $h): string => strtolower((string) $h), (array) config($allowKey, [])), true);
        if ($host === '' || isset($p['user']) || isset($p['pass']) || !($scheme === 'https' || ($scheme === 'http' && $allowed))) {
            throw new \DomainException("The address of $what must start with https://.");
        }
        $bare = trim($host, '[]');
        $ips = filter_var($bare, FILTER_VALIDATE_IP) ? [$bare] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            $ips = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
        }
        if ($ips === []) {
            throw new \DomainException("The address $host could not be found.");
        }
        foreach ($allowed ? [] : $ips as $ip) {
            if (!self::isPublic($ip)) {
                throw new \DomainException("$host is an address inside a private network. Add it to $allowKey in config.php if that is meant.");
            }
        }
        return [$host, (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80)), $ips[0]];
    }

    /** On the open internet: PHP's own filter leaves out shared, test and translated addresses. */
    private static function isPublic(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (str_contains($ip, ':')) {
            $b = unpack('n2', (string) inet_pton($ip));
            // Only 2000::/3, without 2001:0::/23 (Teredo and others), 2001:db8:: and 2002:: (6to4).
            return ($b[1] & 0xE000) === 0x2000 && $b[1] !== 0x2002 && !($b[1] === 0x2001 && ($b[2] < 0x0200 || $b[2] === 0x0DB8));
        }
        $n = ip2long($ip);
        foreach (['100.64.0.0' => 10, '192.0.0.0' => 24, '192.0.2.0' => 24, '192.88.99.0' => 24, '198.18.0.0' => 15, '198.51.100.0' => 24, '203.0.113.0' => 24, '224.0.0.0' => 3] as $net => $bits) {
            if (($n >> (32 - $bits)) === (ip2long($net) >> (32 - $bits))) {
                return false;
            }
        }
        return true;
    }

    /** HTTP and HTTPS only. PHP 8.2, and newer PHP with an old libcurl, know just the numeric option. */
    public static function protocols(): array
    {
        return defined('CURLOPT_PROTOCOLS_STR') ? [constant('CURLOPT_PROTOCOLS_STR') => 'https,http'] : [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP];
    }

    /**
     * One request. With $file the body is streamed from disk. $next becomes the address a redirect points to ('' = none).
     * @param list<string> $headers
     * @return array{0:int,1:string} status (0 = no connection) and the first $max bytes of the answer
     */
    public static function send(string $method, string $url, array $headers, string $body, string $what, string $allowKey, int $timeout = 30, ?string $file = null, int $max = 65536, ?string &$next = null): array
    {
        [$host, $port, $ip] = self::target($url, $what, $allowKey);
        $reply = '';
        $ch = curl_init($url);
        $ipForCurl = str_contains($ip, ':') ? "[$ip]" : $ip;
        $opt = [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_RESOLVE => ["$host:$port:$ipForCurl"], CURLOPT_PROXY => '',
            CURLOPT_HTTPHEADER => array_merge(['User-Agent: Gather', 'Expect:'], $headers),
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$reply, $max): int {
                $reply .= strlen($reply) < $max ? $chunk : '';
                return strlen($chunk);
            },
        ] + self::protocols();
        $fh = null;
        if ($file !== null) {
            $fh = fopen($file, 'rb') ?: throw new \RuntimeException('Cannot read ' . basename($file));
            $opt += [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => (int) filesize($file)];
        } elseif ($method === 'HEAD') {
            $opt[CURLOPT_NOBODY] = true;
        } elseif ($body !== '') {
            $opt[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opt);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        if ($fh !== null) {
            fclose($fh);
        }
        return $errno !== 0 ? [0, curl_strerror($errno) ?? 'no connection'] : [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $reply];
    }

    /**
     * Save a file. Redirects are followed by hand, at most 5, and only to hosts
     * that match $hosts; each hop is checked like any other address.
     */
    public static function download(string $url, string $to, int $max, string $hosts, string $what, string $allowKey): void
    {
        for ($hop = 0; $hop < 6; $hop++) {
            [$host, $port, $ip] = self::target($url, $what, $allowKey);
            if (!preg_match($hosts, $host)) {
                throw new \DomainException("$what sent the download to another site ($host), so it was stopped.");
            }
            $out = fopen($to, 'wb') ?: throw new \DomainException('The download cannot be stored on this server.');
            $n = 0;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 570, CURLOPT_PROXY => '',
                CURLOPT_RESOLVE => ["$host:$port:" . (str_contains($ip, ':') ? "[$ip]" : $ip)], CURLOPT_HTTPHEADER => ['User-Agent: Gather'],
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use ($out, $max, &$n): int {
                    $n += strlen($chunk);
                    return $n > $max ? 0 : (int) fwrite($out, $chunk);
                },
            ] + self::protocols());
            curl_exec($ch);
            $errno = curl_errno($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            fclose($out);
            if ($errno === 0 && $status === 200) {
                return;
            }
            if ($errno !== 0 || !in_array($status, [301, 302, 303, 307, 308], true) || $next === '') {
                throw new \DomainException($n > $max ? 'The download is too large.' : "The download from $what failed" . ($status ? " ($status)" : '') . '. Try again later.');
            }
            $url = $next;
        }
        throw new \DomainException("The download from $what was sent on too many times.");
    }
}
