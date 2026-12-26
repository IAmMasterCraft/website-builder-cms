<?php
declare(strict_types=1);

namespace Agent;

use Agent\Provider\Provider;

/** The owner's choices for the assistant, and whether it is ready to use. No tool reads or changes them. */
final class Setup
{
    public const DEFAULTS = ['service' => 'anthropic', 'model' => '', 'base' => '', 'effort' => 'medium', 'task_limit' => 2.0, 'free_text' => false, 'who' => 'super_admin', 'consent' => '', 'consent_at' => '', 'consent_by' => 0];
    /** What each company does with what it receives, as its own pages said on 2026-12-23. */
    public const PRIVACY = [
        'anthropic' => 'Anthropic keeps what is sent for up to 30 days; Claude Opus 5.6 cannot be used without that. It does not train on it by default.',
        'openai' => 'OpenAI keeps logs of what is sent for up to 30 days. It does not train on it by default.',
        'google' => 'Google uses what you send to improve its products if your key is on the free tier. Use a key with billing switched on.',
        'compatible' => 'For another service, read its own terms: how long it keeps what is sent, and whether it trains on it.',
    ];

    public static function get(): array
    {
        $s = array_intersect_key((array) setting('agent.setup', []), self::DEFAULTS) + self::DEFAULTS;
        if (!isset(Models::SERVICES[$s['service']])) {
            $s['service'] = self::DEFAULTS['service'];
        }
        $s['model'] = $s['model'] !== '' ? $s['model'] : Models::DEFAULT_MODEL[$s['service']];
        return $s;
    }

    /** The company's name, as people read it. */
    public static function company(array $s): string
    {
        return $s['service'] === 'compatible' ? ((string) parse_url($s['base'], PHP_URL_HOST) ?: 'the AI service') : ['anthropic' => 'Anthropic', 'openai' => 'OpenAI', 'google' => 'Google'][$s['service']];
    }

    /** Where what we send goes: consent and the key belong to this, not to a name. */
    public static function destination(array $s): string
    {
        return $s['service'] . ($s['service'] === 'compatible' ? ' ' . strtolower((string) parse_url($s['base'], PHP_URL_HOST)) . ':' . (parse_url($s['base'], PHP_URL_PORT) ?: '') : '');
    }

    private static function tested(array $s): string
    {
        return self::destination($s) . '|' . $s['model'];
    }

    public static function isTested(): bool
    {
        $s = self::get();
        return setting('agent.tested') === self::tested($s);
    }

    /** What the owner still has to do, or null when the assistant can work. */
    public static function problem(): ?string
    {
        $s = self::get();
        return match (true) {
            !function_exists('curl_init') => 'This server\'s PHP does not have the curl extension, which the assistant needs. Ask your host to switch it on.',
            $s['consent'] !== self::destination($s) => 'Confirm that what the assistant reads may be sent to ' . self::company($s) . '.',
            $s['model'] === '' => 'Choose a model.',
            $s['service'] === 'compatible' && $s['base'] === '' => 'Give the address of the AI service.',
            Models::key($s['service']) === '' && $s['service'] !== 'compatible' => 'Add the key of your account with ' . self::company($s) . '.',
            Models::price($s['model']) === null => 'Enter the prices of this model, so the spending limits can work.',
            !self::isTested() => 'Run the connection test.',
            default => null,
        };
    }

    /** May this person use the assistant? */
    public static function allowed(?array $user): bool
    {
        return feature_on('agent') && !user_is_scoped($user) && (user_can($user, 'super_admin') || (self::get()['who'] === 'staff' && is_staff($user) && ($user['status'] ?? '') === 'active'));
    }

    public static function provider(array $s, string $system, array $tools, ?Http $http = null): Provider
    {
        return Provider::make($s['service'], $http ?? new Http(300), $s['model'], Models::key($s['service']), $system, $tools, $s['effort'], $s['base']);
    }

    /**
     * One small request that proves the address, the key and the model, and that
     * the model uses tools. A model that cannot is refused. Costs a fraction of a cent.
     * @return ?string what is wrong, or null
     */
    public static function test(int $userId, ?Http $http = null): ?string
    {
        setting_set('agent.tested', null);
        $s = self::get();
        $price = Models::price($s['model']);
        if ($price === null) {
            return 'Enter the prices of this model first.';
        }
        if (Models::spentThisMonth() >= Models::monthlyLimit() * 1e6) {
            return 'The monthly limit is reached.';
        }
        $tool = new Tool('ready', 'Report that you are ready.', ['word' => ['type' => 'string', 'enum' => ['ready']]], ['word'], '', false, static fn (array $in, Context $c): Result => new Result([]));
        $run = Runner::open($userId, 'test', $s['service'], $s['model'], 'Connection test');
        $end = static function (string $status, ?string $why, ?array $usage = null) use ($run, $price): ?string {
            db_update('agent_runs', $run, ['status' => $status, 'note' => mb_substr((string) $why, 0, 500), 'finished_at' => utc_now(), 'steps' => 1] + ($usage === null ? [] : [
                'input_tokens' => $usage['input'], 'cached_tokens' => $usage['cached'], 'cache_write_tokens' => $usage['cache_write'], 'output_tokens' => $usage['output'], 'cost_microusd' => Models::cost($price, $usage)]));
            return $why;
        };
        try {
            $p = self::provider($s, 'You are being tested. Use the tool you are given.', [$tool], $http);
            $p->user('Call the tool "ready" with the word "ready". Do not answer in text.');
            $r = $p->send();
        } catch (ProviderError $e) {
            return $end('failed', $e->getMessage());
        }
        $call = $r->calls[0] ?? null;
        if ($r->stop !== 'tools' || $call['name'] !== 'ready' || Schema::errors($tool->schema(), $call['input']) !== []) {
            return $end('failed', 'The key works, but this model did not use the tool it was given, so it cannot work as the assistant. Choose another model.', $r->usage);
        }
        if (array_sum($r->usage) === 0) {
            return $end('failed', 'The key works, but the service does not say how much was used, so the spending limits cannot work.', $r->usage);
        }
        $end('done', null, $r->usage);
        setting_set('agent.tested', self::tested($s));
        return null;
    }
}
