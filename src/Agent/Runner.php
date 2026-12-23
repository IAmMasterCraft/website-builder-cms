<?php
declare(strict_types=1);

namespace Agent;

use Agent\Provider\Provider;

/** The loop: ask the model, run the tools it calls, stop at the limits. */
final class Runner
{
    public const MAX_STEPS = 200;
    /** The same refused call this many times means the model is stuck. */
    private const MAX_SAME = 4;

    /** @param \Closure(string):void $say progress lines for the person */
    public function __construct(
        private readonly Registry $registry,
        private readonly Context $ctx,
        private readonly Provider $provider,
        /** @var array{0:float,1:float,2:float}|null */
        private readonly ?array $price,
        private readonly float $taskLimitUsd,
        private readonly \Closure $say,
        private readonly int $maxSteps = self::MAX_STEPS,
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
        if ($this->price === null) {
            return $this->close('failed', '', 'The price of this model is not known, so the spending limit cannot work. Add it to agent.prices in config.php.', 0, []);
        }
        $total = ['input' => 0, 'cached' => 0, 'cache_write' => 0, 'output' => 0];
        $refused = [];
        $last = 0;
        $lastInput = 0;
        $this->provider->user($task);
        for ($step = 0; $step < $this->maxSteps; $step++) {
            // Room for the next step: the longest answer, and at least what the last step's input cost.
            $next = $last + (int) (Provider::MAX_OUTPUT * $this->price[2]);
            // The month is read again each time: it includes this run and any other.
            if (Models::cost($this->price, $total) + $next > $this->taskLimitUsd * 1e6 || Models::spentThisMonth() + $next > Models::monthlyLimit() * 1e6) {
                return $this->close('stopped', '', 'The spending limit is reached. Finished work is kept.', $step, $total);
            }
            try {
                $reply = $this->provider->send();
            } catch (ProviderError $e) {
                if ($e->getCode() === ProviderError::MAYBE_BILLED) {
                    $total['output'] += Provider::MAX_OUTPUT; // assume the most it can have cost
                    $total['input'] += $lastInput;
                    $this->save($step + 1, $total);
                }
                return $this->close('failed', '', $e->getMessage(), $step, $total);
            }
            foreach ($total as $k => $v) {
                $total[$k] = $v + $reply->usage[$k];
            }
            $last = Models::cost($this->price, ['output' => 0] + $reply->usage);
            $lastInput = $reply->usage['input'] + $reply->usage['cached'] + $reply->usage['cache_write'];
            $this->save($step + 1, $total);
            if ($reply->stop !== 'stopped' && $lastInput + $reply->usage['output'] === 0) {
                return $this->close('stopped', $reply->text, 'The service does not say how much was used, so the spending limit cannot work. Nothing of its last answer was carried out.', $step + 1, $total);
            }
            if (trim($reply->text) !== '') {
                ($this->say)(trim($reply->text));
            }
            if ($reply->stop === 'stopped') {
                return $this->close('stopped', $reply->text, 'The model stopped early (' . ($reply->why !== '' ? $reply->why : 'no reason given') . '). Nothing of its last answer was carried out.', $step + 1, $total);
            }
            if ($reply->stop === 'done') {
                return $this->close('done', $reply->text, '', $step + 1, $total);
            }
            $results = [];
            foreach ($reply->calls as $c) {
                try {
                    $r = $this->registry->call($c['name'], $c['input']);
                    ($this->say)('  ' . $c['name']);
                } catch (ToolError $e) {
                    $r = $e->getMessage();
                    ($this->say)('  ' . $c['name'] . ': refused. ' . mb_substr((string) preg_replace('/\s+/', ' ', $r), 0, 200));
                    $same = $c['name'] . '|' . json_encode($c['input']);
                    if (($refused[$same] = ($refused[$same] ?? 0) + 1) >= self::MAX_SAME) {
                        return $this->close('stopped', $reply->text, 'The model repeated the same refused step (' . $c['name'] . ').', $step + 1, $total);
                    }
                }
                $results[] = ['id' => $c['id'], 'name' => $c['name'], 'result' => $r];
            }
            $this->provider->results($results);
        }
        return $this->close('stopped', '', "The limit of {$this->maxSteps} steps is reached. Finished work is kept.", $this->maxSteps, $total);
    }

    private function save(int $steps, array $total): void
    {
        db_update('agent_runs', (int) $this->ctx->runId, ['steps' => $steps, 'input_tokens' => $total['input'], 'cached_tokens' => $total['cached'], 'cache_write_tokens' => $total['cache_write'],
            'output_tokens' => $total['output'], 'cost_microusd' => Models::cost($this->price, $total)]);
    }

    private function close(string $status, string $text, string $note, int $steps, array $total): array
    {
        db_update('agent_runs', (int) $this->ctx->runId, ['status' => $status, 'note' => mb_substr($note, 0, 500), 'finished_at' => utc_now()]);
        return ['status' => $status, 'text' => $text, 'note' => $note, 'steps' => $steps, 'cost_usd' => $total && $this->price ? Models::cost($this->price, $total) / 1e6 : null];
    }
}
