<?php
declare(strict_types=1);

namespace Agent;

/**
 * The same tools over the Model Context Protocol (JSON-RPC lines on stdin and
 * stdout), for AI apps that bring their own model. Same Registry, same rules.
 */
final class McpServer
{
    private const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(private readonly Registry $registry, private readonly string $instructions)
    {
    }

    /** @param resource $in @param resource $out */
    public function serve($in, $out): void
    {
        while (($line = fgets($in)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            $reply = $this->handle($line);
            if ($reply !== null) {
                fwrite($out, json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n");
                fflush($out);
            }
        }
    }

    public function handle(string $line): ?array
    {
        $m = json_decode($line, true, 128);
        if (!is_array($m) || !is_string($m['method'] ?? null)) {
            return ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Not a request']];
        }
        if (!isset($m['id'])) {
            return null; // a notification
        }
        $ok = static fn (array|\stdClass $result): array => ['jsonrpc' => '2.0', 'id' => $m['id'], 'result' => $result];
        $p = is_array($m['params'] ?? null) ? $m['params'] : [];
        return match ($m['method']) {
            'initialize' => $ok([
                'protocolVersion' => in_array($p['protocolVersion'] ?? '', self::VERSIONS, true) ? $p['protocolVersion'] : self::VERSIONS[0],
                'capabilities' => ['tools' => new \stdClass()], 'serverInfo' => ['name' => 'gather', 'version' => '1'], 'instructions' => $this->instructions,
            ]),
            'ping' => $ok(new \stdClass()),
            'tools/list' => $ok(['tools' => array_map(static fn (Tool $t): array => ['name' => $t->name, 'description' => $t->description, 'inputSchema' => $t->schema(), 'annotations' => ['readOnlyHint' => !$t->writes && !$t->notes]], $this->registry->available())]),
            'tools/call' => $ok($this->call((string) ($p['name'] ?? ''), $p['arguments'] ?? [])),
            default => ['jsonrpc' => '2.0', 'id' => $m['id'], 'error' => ['code' => -32601, 'message' => 'Unknown method']],
        };
    }

    private function call(string $name, mixed $args): array
    {
        try {
            $r = $this->registry->call($name, $args);
        } catch (ToolError $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        }
        return ['content' => array_merge([['type' => 'text', 'text' => $r->json()]], array_map(static fn (array $i): array => ['type' => 'image', 'mimeType' => $i['mime'], 'data' => base64_encode($i['data'])], $r->images))];
    }
}
