<?php
declare(strict_types=1);

namespace Agent\Provider;

use Agent\Reply;
use Agent\Tool;

/** Claude: the Messages API. */
final class Anthropic extends Provider
{
    protected function url(): string
    {
        return 'https://api.anthropic.com/v1/messages';
    }

    protected function headers(string $key): array
    {
        return ['x-api-key' => $key, 'anthropic-version' => '2026-10-21'];
    }

    protected function body(): array
    {
        return [
            'model' => $this->model, 'max_tokens' => self::MAX_OUTPUT, 'output_config' => ['effort' => $this->effort],
            'cache_control' => ['type' => 'ephemeral'], // moves forward with the conversation
            'system' => [['type' => 'text', 'text' => $this->system, 'cache_control' => ['type' => 'ephemeral']]],
            'tools' => array_map(static fn (Tool $t): array => ['name' => $t->name, 'description' => $t->description, 'input_schema' => $t->schema()], $this->tools),
            'messages' => $this->history,
        ];
    }

    public function user(string $text): void
    {
        $this->history[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    public function results(array $results): void
    {
        $content = [];
        foreach ($results as $r) {
            [$text, $images, $failed] = self::parts($r['result']);
            $block = [['type' => 'text', 'text' => $text]];
            foreach ($images as $i) {
                $block[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $i['mime'], 'data' => base64_encode($i['data'])]];
            }
            $content[] = ['type' => 'tool_result', 'tool_use_id' => $r['id'], 'content' => $block] + ($failed ? ['is_error' => true] : []);
        }
        $this->history[] = ['role' => 'user', 'content' => $content];
    }

    protected function read(\stdClass $r): Reply
    {
        $content = is_array($r->content ?? null) ? $r->content : [];
        $this->history[] = ['role' => 'assistant', 'content' => $content];
        $text = '';
        $calls = [];
        foreach ($content as $b) {
            if (($b->type ?? '') === 'text') {
                $text .= $b->text;
            } elseif (($b->type ?? '') === 'tool_use') {
                $calls[] = ['id' => (string) $b->id, 'name' => (string) $b->name, 'input' => self::input($b->input ?? new \stdClass())];
            }
        }
        $stop = (string) ($r->stop_reason ?? '');
        $u = $r->usage ?? null;
        return new Reply($text, $calls, match ($stop) { 'end_turn', 'stop_sequence' => 'done', 'tool_use' => $calls ? 'tools' : 'stopped', default => 'stopped' }, $stop, [
            'input' => self::num($u->input_tokens ?? 0), 'cached' => self::num($u->cache_read_input_tokens ?? 0),
            'cache_write' => self::num($u->cache_creation_input_tokens ?? 0), 'output' => self::num($u->output_tokens ?? 0),
        ]);
    }
}
