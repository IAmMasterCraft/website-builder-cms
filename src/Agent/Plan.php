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

    /** Which version of the plan this is. */
    public static function mark(?array $plan = null): string
    {
        return hash('sha256', (string) json_encode($plan ?? self::current() ?? []));
    }

    /** Remember which version the person was shown: only that one can be approved. */
    public static function shown(): void
    {
        setting_set('agent.plan_shown', self::mark());
    }

    /** @param ?string $read mark() of the version on the person's screen; null: the one shown last */
    public static function approve(int $userId, string $answers = '', ?string $read = null): void
    {
        $p = self::current();
        if ($p === null) {
            throw new \DomainException('There is no plan to approve yet.');
        }
        if (($p['status'] ?? '') === 'approved') {
            throw new \DomainException('The plan is already approved.');
        }
        if (($read ?? setting('agent.plan_shown')) !== self::mark($p)) {
            throw new \DomainException($read === null ? 'Read the plan first: php bin/agent show-plan' : 'The plan has changed since you opened this page. Read the new version, then approve it.');
        }
        setting_set('agent.plan', ['status' => 'approved', 'approved_at' => utc_now(), 'approved_by' => $userId, 'answers' => $answers] + $p);
        audit('approve', 'agent_plan', null, 'plan approved');
    }
}
