<?php
declare(strict_types=1);

namespace Agent;

use Agent\Provider\Provider;

/**
 * The loop: ask the model, run the tools it calls, stop at the limits. It can
 * pause between steps and go on in another process (export, import): $keep
 * stores what is needed for that, before and after everything that costs money
 * or changes the site.
 */
final class Runner
{
    public const MAX_STEPS = 200;
    /** The same refused call this many times means the model is stuck. */
    private const MAX_SAME = 4;
    private const NONE = ['input' => 0, 'cached' => 0, 'cache_write' => 0, 'output' => 0];

    /** @var array{total:array<string,int>, step:int, last:int, last_input:int, refused:array<string,int>, calls:list<array>} */
    private array $s = ['total' => self::NONE, 'step' => 0, 'last' => 0, 'last_input' => 0, 'refused' => [], 'calls' => []];

    /** Nothing was asked yet in this process or for this message: what the next request costs is not known from the last one. */
    private bool $cold = true;

    /** Results from before an interruption. @var array<int,array|string> */
    private array $resume = [];

    /**
     * @param \Closure(string, string):void $say a line for the person, and its kind: text, answer, tool, proposed or refused
     * @param ?\Closure(?array):void $keep null: store export(); an array: only what is under way
     * @param ?\Closure():bool $stopped has the person asked to stop?
     */
    public function __construct(
        private readonly Registry $registry,
        private readonly Context $ctx,
        private readonly Provider $provider,
        /** @var array{0:float,1:float,2:float}|null */
        private readonly ?array $price,
        private readonly float $taskLimitUsd,
        private readonly \Closure $say,
        private readonly int $maxSteps = self::MAX_STEPS,
        private readonly ?\Closure $keep = null,
        private readonly ?\Closure $stopped = null,
    ) {
    }

    /** Create the record of a run. */
    public static function open(int $userId, string $kind, string $service, string $model, string $task): int
    {
        return db_insert('agent_runs', ['user_id' => $userId, 'kind' => $kind, 'provider' => $service, 'model' => $model, 'task' => mb_substr($task, 0, 4000)]);
    }

    /** @return array{status:string, text:string, note:string, cost_usd:?float, steps:int} */
    public function run(string $task): array
    {
        $this->begin($task);
        return $this->advance() ?? throw new \LogicException('no deadline was set');
    }

    public function begin(string $task): void
    {
        $this->s = ['total' => self::NONE, 'step' => 0, 'last' => 0, 'refused' => [], 'calls' => []] + $this->s;
        $this->provider->user($task);
        $this->keep();
    }

    public function export(): string
    {
        return json_encode(['run' => $this->s, 'spent' => $this->ctx->spent()], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n" . $this->provider->export();
    }

    /**
     * Continue an exported run. $progress is what was under way when the last
     * process ended; null when it ended between steps.
     */
    public function import(string $state, ?array $progress = null): void
    {
        [$own, $history] = explode("\n", $state, 2);
        $own = json_decode($own, true, 64, JSON_THROW_ON_ERROR);
        $this->s = $own['run'] + $this->s;
        $this->ctx->spent($own['spent']);
        $this->provider->import($history);
        if (isset($progress['sending'])) {
            $this->lost(); // asked, and the answer never arrived here
        } elseif (isset($progress['doing'])) {
            $done = $progress['done'];
            $done[$progress['doing']] = 'The server was interrupted during this step. It may or may not have been carried out: look before you repeat it.';
            $this->resume = $done;
        }
    }

    /** How much the model had to read for its last answer. */
    public function context(): int
    {
        return $this->s['last_input'];
    }

    /**
     * Take steps until the run ends, or until $until (a microtime) has passed.
     * @return ?array{status:string, text:string, note:string, cost_usd:?float, steps:int} null: there is more to do
     */
    public function advance(?float $until = null): ?array
    {
        if ($this->price === null) {
            return $this->close('failed', '', 'The price of this model is not known, so the spending limit cannot work. Add it to the prices first.');
        }
        while (true) {
            if ($this->s['calls']) {
                [$done, $this->resume] = [$this->resume, []];
                if ($end = $this->calls($done)) {
                    return $end;
                }
            }
            if ($this->s['step'] >= $this->maxSteps) {
                return $this->close('stopped', '', "The limit of {$this->maxSteps} steps is reached. Finished work is kept.");
            }
            if ($this->stopped !== null && ($this->stopped)()) {
                return $this->close('stopped', '', 'You stopped it. Finished work is kept.');
            }
            if ($until !== null && microtime(true) >= $until) {
                return null;
            }
            // Room for the next step: the longest answer, and what the last step's input cost, or what it may cost unread before.
            $reads = $this->cold ? Models::cost($this->price, ['cache_write' => $this->provider->size()] + self::NONE) : 0;
            $next = max($this->s['last'], $reads) + (int) (Provider::MAX_OUTPUT * $this->price[2]);
            // The month is read again each time: it includes this run and any other.
            if (Models::cost($this->price, $this->s['total']) + $next > $this->taskLimitUsd * 1e6 || Models::spentThisMonth() + $next > Models::monthlyLimit() * 1e6) {
                return $this->close('stopped', '', 'The spending limit is reached. Finished work is kept.');
            }
            $this->keep(['sending' => true]);
            try {
                $reply = $this->provider->send();
            } catch (ProviderError $e) {
                if ($e->getCode() === ProviderError::MAYBE_BILLED) {
                    $this->lost();
                }
                return $this->close('failed', '', $e->getMessage());
            }
            if ($end = $this->answer($reply)) {
                return $end;
            }
        }
    }

    /** Take in an answer. Returns the end of the run, if this is it. */
    private function answer(Reply $reply): ?array
    {
        foreach (self::NONE as $k => $_) {
            $this->s['total'][$k] += $reply->usage[$k];
        }
        $this->s['step']++;
        $this->cold = false;
        $this->s['last'] = Models::cost($this->price, ['output' => 0] + $reply->usage);
        $this->s['last_input'] = $reply->usage['input'] + $reply->usage['cached'] + $reply->usage['cache_write'];
        $this->save();
        $text = trim($reply->text);
        $why = null;
        if ($reply->stop === 'stopped') {
            $why = 'The model stopped early (' . ($reply->why !== '' ? $reply->why : 'no reason given') . '). Nothing of its last answer was carried out.';
        } elseif ($this->s['last_input'] + $reply->usage['output'] === 0) {
            $why = 'The service does not say how much was used, so the spending limit cannot work. Nothing of its last answer was carried out.';
        }
        if ($why !== null) {
            $this->skip($reply->calls, 'Not carried out: the answer was cut off.');
            return $this->close('stopped', $reply->text, $why);
        }
        if ($text !== '') {
            ($this->say)($text, $reply->stop === 'done' ? 'answer' : 'text');
        }
        if ($reply->stop === 'done') {
            return $this->close('done', $reply->text, '');
        }
        $this->s['calls'] = $reply->calls;
        $this->keep();
        return null;
    }

    /**
     * Carry out the calls of the last answer and hand the results back.
     * @param list<Result|string|array{ok:bool,text:string}> $done results from before an interruption
     */
    private function calls(array $done = []): ?array
    {
        $calls = $this->s['calls'];
        $end = null;
        foreach ($calls as $n => $c) {
            if (isset($done[$n])) {
                continue;
            }
            if ($end === null && $this->stopped !== null && ($this->stopped)()) {
                $end = ['stopped', 'You stopped it. Finished work is kept.'];
            }
            if ($end !== null) {
                $done[$n] = 'Not carried out: the run was stopped.';
                continue;
            }
            $this->keep(['doing' => $n, 'done' => array_map(self::plain(...), $done)]);
            try {
                $done[$n] = $r = $this->registry->call($c['name'], $c['input']);
                isset($r->data['proposal']) ? ($this->say)((string) $r->data['what'], 'proposed') : ($this->say)($c['name'], 'tool');
            } catch (ToolError $e) {
                $done[$n] = $e->getMessage();
                ($this->say)($c['name'] . ': refused. ' . mb_substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200), 'refused');
                $same = hash('sha256', $c['name'] . '|' . json_encode($c['input']));
                if (($this->s['refused'][$same] = ($this->s['refused'][$same] ?? 0) + 1) >= self::MAX_SAME) {
                    $end = ['stopped', 'The model repeated the same refused step (' . $c['name'] . ').'];
                }
            }
        }
        $this->provider->results(array_map(static fn (array $c, int $n): array => ['id' => $c['id'], 'name' => $c['name'], 'result' => self::result($done[$n])], $calls, array_keys($calls)));
        $this->s['calls'] = [];
        $this->keep();
        return $end === null ? null : $this->close($end[0], '', $end[1]);
    }

    /** Every call needs an answer before the conversation can go on, also one that never ran. */
    private function skip(array $calls, string $why): void
    {
        if ($calls) {
            $this->provider->results(array_map(static fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'], 'result' => $why], $calls));
        }
    }

    /** A result as it can be stored; pictures are not kept for this. */
    private static function plain(Result|string|array $r): array
    {
        return match (true) {
            is_array($r) => $r,
            is_string($r) => ['ok' => false, 'text' => $r],
            default => ['ok' => true, 'text' => $r->json()],
        };
    }

    private static function result(Result|string|array $r): Result|string
    {
        return !is_array($r) ? $r : ($r['ok'] ? new Result((array) json_decode($r['text'], true)) : $r['text']);
    }

    /** An answer that never arrived counts as the most it can have cost. */
    private function lost(): void
    {
        $this->s['total']['output'] += Provider::MAX_OUTPUT;
        $this->s['total']['input'] += max($this->s['last_input'], $this->provider->size());
        $this->s['step']++;
        $this->save();
    }

    private function keep(?array $progress = null): void
    {
        if ($this->keep !== null) {
            ($this->keep)($progress);
        }
    }

    private function save(): void
    {
        $t = $this->s['total'];
        db_update('agent_runs', (int) $this->ctx->runId, ['steps' => $this->s['step'], 'input_tokens' => $t['input'], 'cached_tokens' => $t['cached'], 'cache_write_tokens' => $t['cache_write'],
            'output_tokens' => $t['output'], 'cost_microusd' => Models::cost($this->price, $t)]);
    }

    private function close(string $status, string $text, string $note): array
    {
        db_update('agent_runs', (int) $this->ctx->runId, ['status' => $status, 'note' => mb_substr($note, 0, 500), 'finished_at' => utc_now()]);
        $this->keep();
        return ['status' => $status, 'text' => $text, 'note' => $note, 'steps' => $this->s['step'], 'cost_usd' => $this->s['step'] && $this->price ? Models::cost($this->price, $this->s['total']) / 1e6 : null];
    }
}
