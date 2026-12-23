<?php
declare(strict_types=1);

namespace Agent\Provider;

use Agent\Reply;
use Agent\Tool;

/** OpenAI: the Responses API, with nothing stored on their side. */
final class OpenAi extends Provider
{
    protected function url(): string
    {
        return 'https://api.openai.com/v1/responses';
    }

    protected function headers(string $key): array
    {
        return ['Authorization' => 'Bearer ' . $key];
    }

    protected function body(): array
    {
        return [
            'model' => $this->model, 'instructions' => $this->system, 'input' => $this->history, 'max_output_tokens' => self::MAX_OUTPUT,
            'reasoning' => ['effort' => $this->effort], 'store' => false, 'include' => ['reasoning.encrypted_content'],
            // strict mode forbids optional arguments; Agent\Schema checks them instead.
            'tools' => array_map(static fn (Tool $t): array => ['type' => 'function', 'name' => $t->name, 'description' => $t->description, 'parameters' => $t->schema(), 'strict' => false], $this->tools),
        ];
    }

    public function user(string $text): void
    {
        $this->history[] = ['role' => 'user', 'content' => [['type' => 'input_text', 'text' => $text]]];
    }

    public function results(array $results): void
    {
        foreach ($results as $r) {
            [$text, $images, $failed] = self::parts($r['result']);
            $text = $failed ? 'ERROR: ' . $text : $text;
            $this->history[] = ['type' => 'function_call_output', 'call_id' => $r['id'], 'output' => $images === [] ? $text : array_merge(
                [['type' => 'input_text', 'text' => $text]],
                array_map(static fn (array $i): array => ['type' => 'input_image', 'image_url' => self::dataUri($i), 'detail' => 'auto'], $images)
            )];
        }
    }

    protected function read(\stdClass $r): Reply
    {
        $text = '';
        $calls = [];
        $refused = false;
        foreach (is_array($r->output ?? null) ? $r->output : [] as $item) {
            $this->history[] = $item;
            if (($item->type ?? '') === 'message') {
                foreach ($item->content ?? [] as $c) {
                    $text .= ($c->type ?? '') === 'output_text' ? $c->text : (string) ($c->refusal ?? '');
                    $refused = $refused || ($c->type ?? '') === 'refusal';
                }
            } elseif (($item->type ?? '') === 'function_call') {
                $calls[] = ['id' => (string) $item->call_id, 'name' => (string) $item->name, 'input' => self::input((string) ($item->arguments ?? ''))];
            }
        }
        $status = (string) ($r->status ?? '');
        $why = $refused ? 'refusal' : ($status === 'completed' ? '' : (string) ($r->incomplete_details->reason ?? $r->error->message ?? $status));
        $u = $r->usage ?? null;
        $cached = self::num($u->input_tokens_details->cached_tokens ?? 0);
        return new Reply($text, $calls, $refused || $status !== 'completed' ? 'stopped' : ($calls ? 'tools' : 'done'), $why, [
            'input' => max(0, self::num($u->input_tokens ?? 0) - $cached), 'cached' => $cached, 'cache_write' => 0, 'output' => self::num($u->output_tokens ?? 0),
        ]);
    }
}
