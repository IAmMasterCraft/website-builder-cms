<?php
declare(strict_types=1);

namespace Agent;

/** The plan for the site: the agent submits it, a person approves it outside the agent (bin/agent approve). */
final class Plan
{
    public static function current(): ?array
    {
        $p = setting('agent.plan');
        return is_array($p) ? $p : null;
    }

    public static function approved(): bool
    {
        return (self::current()['status'] ?? '') === 'approved';
    }

    public static function submit(array $plan): void
    {
        setting_set('agent.plan', ['status' => 'submitted', 'submitted_at' => utc_now()] + $plan);
    }

    private static function mark(array $plan): string
    {
        return hash('sha256', (string) json_encode($plan));
    }

    /** Remember which version the person was shown: only that one can be approved. */
    public static function shown(): void
    {
        setting_set('agent.plan_shown', self::mark(self::current() ?? []));
    }

    public static function approve(int $userId, string $answers = ''): void
    {
        $p = self::current();
        if ($p === null) {
            throw new \DomainException('There is no plan to approve yet.');
        }
        if (setting('agent.plan_shown') !== self::mark($p)) {
            throw new \DomainException('Read the plan first: php bin/agent show-plan');
        }
        setting_set('agent.plan', ['status' => 'approved', 'approved_at' => utc_now(), 'approved_by' => $userId, 'answers' => $answers] + $p);
        audit('approve', 'agent_plan', null, 'plan approved');
    }
}
