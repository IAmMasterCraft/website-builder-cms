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
        try {
            return \Core\Outbound::target($url, 'the AI service', 'agent.allow_private_hosts');
        } catch (\DomainException $e) {
            throw new ProviderError($e->getMessage());
        }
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
