<?php
declare(strict_types=1);

namespace Agent;

/**
 * JSON over HTTPS to an AI service. The key travels in a header to the one
 * configured address: no redirects, and no private addresses (which would let
 * a setting reach this server's own network) unless config.php names the host.
 */
class Http
{
    private const TRIES = 5;
    private const MAX_REPLY = 20_000_000;

    /** @param int $timeout longest wait for one answer, in seconds */
    public function __construct(private readonly int $timeout = 900)
    {
    }

    /** @param array<string,string> $headers */
    public function post(string $url, array $headers, string $body): \stdClass
    {
        $lost = false;
        for ($try = 1; ; $try++) {
            [$status, $reply, $wait] = $this->send($url, $headers, $body);
            if ($status >= 200 && $status < 300) {
                $data = json_decode($reply, false, 256);
                return $data instanceof \stdClass ? $data : throw new ProviderError('The AI service sent an answer that is not JSON.', ProviderError::MAYBE_BILLED);
            }
            // 0 = no connection was made, so nothing was billed. A timeout (504 too) is not repeated: it may have been.
            $lost = $lost || in_array($status, [502, 504], true);
            if ($try >= self::TRIES || !in_array($status, [0, 429, 500, 502, 503, 529], true)) {
                throw new ProviderError($this->explain($status, $reply, $headers), $lost ? ProviderError::MAYBE_BILLED : 0);
            }
            $this->pause($wait ?? min(60, 2 ** $try));
        }
    }

    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }

    /** @return array{0:int,1:string,2:?int} status, body, seconds to wait */
    protected function send(string $url, array $headers, string $body): array
    {
        [$host, $port, $ip] = self::target($url);
        $wait = null;
        $reply = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_PROTOCOLS_STR => 'https,http', CURLOPT_RESOLVE => ["$host:$port:$ip"], CURLOPT_PROXY => '',
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'User-Agent: Gather-agent'], array_map(static fn (string $k, string $v): string => "$k: $v", array_keys($headers), $headers)),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $h) use (&$wait): int {
                if (preg_match('/^retry-after:\s*(\d+)\s*$/i', $h, $m)) {
                    $wait = min(120, (int) $m[1]);
                }
                return strlen($h);
            },
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$reply): int {
                $reply .= $chunk;
                return strlen($reply) > self::MAX_REPLY ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        if ($errno !== 0 && !in_array($errno, [CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_HOST], true)) {
            throw new ProviderError($errno === CURLE_OPERATION_TIMEDOUT ? 'The AI service took too long to answer.' : 'The connection to the AI service failed (' . curl_strerror($errno) . ').', ProviderError::MAYBE_BILLED);
        }
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $reply, $wait];
    }

    /** Check the address and fix the IP the request goes to. @return array{0:string,1:int,2:string} */
    public static function target(string $url): array
    {
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        $scheme = strtolower((string) ($p['scheme'] ?? ''));
        $allowed = in_array($host, array_map(static fn (mixed $h): string => strtolower((string) $h), (array) config('agent.allow_private_hosts', [])), true);
        if ($host === '' || isset($p['user']) || isset($p['pass']) || !($scheme === 'https' || ($scheme === 'http' && $allowed))) {
            throw new ProviderError('The address of the AI service must start with https://.');
        }
        $bare = trim($host, '[]');
        $ips = filter_var($bare, FILTER_VALIDATE_IP) ? [$bare] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            $ips = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
        }
        if ($ips === []) {
            throw new ProviderError("The address $host could not be found.");
        }
        foreach ($allowed ? [] : $ips as $ip) {
            if (!self::isPublic($ip)) {
                throw new ProviderError("$host is an address inside a private network. Add it to agent.allow_private_hosts in config.php if that is meant.");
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

    /** @param array<string,string> $headers */
    private function explain(int $status, string $reply, array $headers): string
    {
        $data = json_decode($reply, true);
        $e = is_array($data) ? ($data['error'] ?? $data[0]['error'] ?? null) : null;
        $message = is_array($e) ? (string) ($e['message'] ?? '') : (is_string($e) ? $e : '');
        foreach ($headers as $v) {
            foreach ([$v, (string) preg_replace('/^Bearer /', '', $v)] as $secret) {
                $message = strlen($secret) >= 8 ? str_replace($secret, '[key]', $message) : $message;
            }
        }
        $what = match (true) {
            $status === 0 => 'could not be reached',
            $status === 401, $status === 403 => 'did not accept the key',
            $status === 404 => 'does not know this model or address',
            $status === 429 => 'says the limit or credit of the account is used up',
            $status >= 500 => 'has a fault at the moment',
            default => 'refused the request',
        };
        return "The AI service $what" . ($status ? " ($status)" : '') . ($message !== '' ? ': ' . mb_substr($message, 0, 400) : '.');
    }
}
