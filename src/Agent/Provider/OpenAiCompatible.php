<?php
declare(strict_types=1);

namespace Agent\Provider;

use Agent\ProviderError;
use Agent\Reply;
use Agent\Tool;

/** Any service that speaks OpenAI's older Chat Completions format. No pictures: many of them refuse them. */
final class OpenAiCompatible extends Provider
{
    protected function url(): string
    {
        return $this->base !== '' ? rtrim($this->base, '/') . '/chat/completions' : throw new ProviderError('Give the address of the service, such as https://api.example.com/v1.');
    }

    protected function headers(string $key): array
    {
        return $key !== '' ? ['Authorization' => 'Bearer ' . $key] : [];
    }

    protected function body(): array
    {
        return [
            'model' => $this->model, 'max_tokens' => self::MAX_OUTPUT,
            'messages' => array_merge([['role' => 'system', 'content' => $this->system]], $this->history),
            'tools' => array_map(static fn (Tool $t): array => ['type' => 'function', 'function' => ['name' => $t->name, 'description' => $t->description, 'parameters' => $t->schema()]], $this->tools),
        ];
    }

    public function user(string $text): void
    {
        $this->history[] = ['role' => 'user', 'content' => $text];
    }

    public function results(array $results): void
    {
        foreach ($results as $r) {
            [$text, $images, $failed] = self::parts($r['result']);
            $this->history[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => ($failed ? 'ERROR: ' : '') . $text . ($images ? "\n(A picture was left out: this service gets text only.)" : '')];
        }
    }

    protected function read(\stdClass $r): Reply
    {
        $choice = $r->choices[0] ?? null;
        $m = $choice->message ?? null;
        if (!$m instanceof \stdClass) {
            throw new ProviderError('The AI service sent an empty answer.');
        }
        $this->history[] = $m;
        $calls = [];
        foreach (is_array($m->tool_calls ?? null) ? $m->tool_calls : [] as $c) {
            $calls[] = ['id' => (string) $c->id, 'name' => (string) ($c->function->name ?? ''), 'input' => self::input((string) ($c->function->arguments ?? ''))];
        }
        $why = (string) ($choice->finish_reason ?? '');
        $good = $calls ? in_array($why, ['tool_calls', 'stop'], true) : $why === 'stop';
        $u = $r->usage ?? null;
        $cached = self::num($u->prompt_tokens_details->cached_tokens ?? 0);
        return new Reply(is_string($m->content ?? null) ? $m->content : '', $calls, $good ? ($calls ? 'tools' : 'done') : 'stopped', $good ? '' : $why, [
            'input' => max(0, self::num($u->prompt_tokens ?? 0) - $cached), 'cached' => $cached, 'cache_write' => 0, 'output' => self::num($u->completion_tokens ?? 0),
        ]);
    }
}
