<?php
declare(strict_types=1);

namespace Agent;

/** Known models, their prices, the owner's keys and the monthly spending limit. */
final class Models
{
    public const SERVICES = ['anthropic' => 'Anthropic (Claude)', 'openai' => 'OpenAI (GPT)', 'google' => 'Google (Gemini)', 'compatible' => 'Another service in the OpenAI format'];
    private const ENV = ['anthropic' => 'ANTHROPIC_API_KEY', 'openai' => 'OPENAI_API_KEY', 'google' => 'GEMINI_API_KEY', 'compatible' => 'GATHER_AGENT_KEY'];
    public const DEFAULT_MODEL = ['anthropic' => 'claude-opus-5-6', 'openai' => 'gpt-6.2-sol', 'google' => 'gemini-4-carbon', 'compatible' => ''];
    /**
     * US dollars per million tokens: input, cached input, output; from the
     * companies' pages on 2026-12-23. Change or add one in config.php:
     * 'agent' => ['prices' => ['model-id' => [2, 0.2, 10]]].
     */
    private const PRICES = [
        'claude-opus-5-6' => [4, 0.20, 20], 'claude-sonnet-5-6' => [2, 0.10, 10],
        'gpt-6.3-astra' => [8, 0.40, 40], 'gpt-6.2-sol' => [2, 0.10, 10],
        'gemini-4-carbon' => [4, 0.20, 20], 'gemini-3.8-flash' => [1.50, 0.15, 7.50], // cheaper until 31 Dec 2026
    ];
    /** Writing to the cache costs a quarter more than plain input at Anthropic. */
    private const CACHE_WRITE = 1.25;
    public const MONTHLY_LIMIT_USD = 25;

    /** @return array{0:float,1:float,2:float}|null */
    public static function price(string $model): ?array
    {
        $p = ((array) config('agent.prices', []))[$model] ?? ((array) setting('agent.prices', []))[$model] ?? self::PRICES[$model] ?? null;
        return is_array($p) && count($p) === 3 ? array_map('floatval', array_values($p)) : null;
    }

    /** Models with a known price, for suggestions. @return list<string> */
    public static function known(string $service): array
    {
        $start = ['anthropic' => 'claude-', 'openai' => 'gpt-', 'google' => 'gemini-'][$service] ?? null;
        return $start === null ? [] : array_values(array_filter(array_keys(self::PRICES), static fn (string $m): bool => str_starts_with($m, $start)));
    }

    /** Millionths of a dollar. */
    public static function cost(array $price, array $usage): int
    {
        return (int) ceil($usage['input'] * $price[0] + $usage['cache_write'] * $price[0] * self::CACHE_WRITE + $usage['cached'] * $price[1] + $usage['output'] * $price[2]);
    }

    public static function monthlyLimit(): float
    {
        return (float) (setting('agent.monthly_limit_usd') ?? self::MONTHLY_LIMIT_USD);
    }

    public static function spentThisMonth(): int
    {
        return (int) q_val("SELECT COALESCE(SUM(cost_microusd), 0) FROM agent_runs WHERE created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')");
    }

    /** The key from the environment, else the sealed one. '' when there is none. */
    public static function key(string $service): string
    {
        $env = getenv(self::ENV[$service]);
        if (is_string($env) && $env !== '') {
            return $env;
        }
        $sealed = ((array) setting('agent.keys', []))[$service] ?? '';
        return is_string($sealed) && $sealed !== '' ? secret_open($sealed) : '';
    }

    public static function envName(string $service): string
    {
        return self::ENV[$service];
    }

    public static function saveKey(string $service, #[\SensitiveParameter] string $key): void
    {
        $keys = (array) setting('agent.keys', []);
        if ($key === '') {
            unset($keys[$service]);
        } else {
            $keys[$service] = secret_seal($key);
        }
        setting_set('agent.keys', $keys);
        audit($key === '' ? 'delete' : 'update', 'agent_key', null, $service);
    }
}
