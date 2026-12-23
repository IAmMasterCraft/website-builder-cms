<?php
declare(strict_types=1);

namespace Agent\Provider;

use Agent\Reply;
use Agent\Tool;

/** Google Gemini: the Interactions API, with nothing stored on their side. */
final class Google extends Provider
{
    protected function url(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta/interactions';
    }

    protected function headers(string $key): array
    {
        return ['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'];
    }

    protected function body(): array
    {
        return [
            'model' => $this->model, 'system_instruction' => $this->system, 'input' => $this->history, 'store' => false,
            'generation_config' => ['max_output_tokens' => self::MAX_OUTPUT, 'thinking_level' => $this->effort],
            'tools' => array_map(static fn (Tool $t): array => ['type' => 'function', 'name' => $t->name, 'description' => $t->description, 'parameters' => self::plain($t->schema())], $this->tools),
        ];
    }

    /** Only the schema words Google documents for functions; Agent\Schema checks the rest. */
    private static function plain(array $s): array
    {
        $out = array_intersect_key($s, array_flip(['type', 'description', 'enum', 'required', 'items', 'properties']));
        if (isset($out['items'])) {
            $out['items'] = self::plain($out['items']);
        }
        if (is_array($out['properties'] ?? null)) {
            $out['properties'] = array_map(self::plain(...), $out['properties']);
        }
        if (($out['required'] ?? null) === []) {
            unset($out['required']);
        }
        return $out;
    }

    public function user(string $text): void
    {
        $this->history[] = ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    public function results(array $results): void
    {
        foreach ($results as $r) {
            [$text, $images, $failed] = self::parts($r['result']);
            $this->history[] = ['type' => 'function_result', 'name' => $r['name'], 'call_id' => $r['id'], 'result' => array_merge(
                [['type' => 'text', 'text' => $text]],
                array_map(static fn (array $i): array => ['type' => 'image', 'mime_type' => $i['mime'], 'data' => base64_encode($i['data'])], $images)
            )] + ($failed ? ['is_error' => true] : []);
        }
    }

    protected function read(\stdClass $r): Reply
    {
        $text = '';
        $calls = [];
        foreach (is_array($r->steps ?? null) ? $r->steps : [] as $s) {
            $this->history[] = $s;
            if (($s->type ?? '') === 'model_output') {
                foreach ($s->content ?? [] as $c) {
                    $text .= ($c->type ?? '') === 'text' ? $c->text : '';
                }
            } elseif (($s->type ?? '') === 'function_call') {
                $calls[] = ['id' => (string) $s->id, 'name' => (string) $s->name, 'input' => self::input($s->arguments ?? new \stdClass())];
            }
        }
        $status = (string) ($r->status ?? '');
        $good = $calls ? in_array($status, ['requires_action', 'completed'], true) : $status === 'completed';
        $u = $r->usage ?? null;
        $cached = self::num($u->total_cached_tokens ?? 0);
        return new Reply($text, $calls, $good ? ($calls ? 'tools' : 'done') : 'stopped', $good ? '' : $status, [
            'input' => max(0, self::num($u->total_input_tokens ?? 0) - $cached), 'cached' => $cached, 'cache_write' => 0,
            'output' => self::num($u->total_output_tokens ?? 0) + self::num($u->total_thought_tokens ?? 0),
        ]);
    }
}
