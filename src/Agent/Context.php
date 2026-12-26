<?php
declare(strict_types=1);

namespace Agent;

/** Who the agent acts for, where, and how much it may still do in this run. */
final class Context
{
    public const LIMITS = ['writes' => 400, 'pages' => 40, 'pictures' => 80];

    /** @var array<string,int> */
    private array $used = [];

    public function __construct(
        public readonly int $userId,
        public readonly ?Brief $brief = null,
        public ?int $runId = null,
        /** Planning and review runs get no tools that change the site. */
        public readonly bool $readOnly = false,
        /** What the person typed for this run: also a source for facts. */
        public readonly string $said = '',
        /** A review also gets no tools that write notes: site text must not become a fact. */
        public readonly bool $review = false,
        /** The assistant in the admin area of a live site: drafts alone, everything visitors see is proposed (Live). */
        public readonly bool $live = false,
        public readonly ?int $taskId = null,
        /** The model that asked, for the audit log. */
        public readonly string $model = '',
        /** A person approved this change after reading it: carry it out as shown. */
        public readonly bool $approved = false,
    ) {
    }

    /**
     * 'workspace' only when config.php says so and both the site address and the
     * database are on this computer; everything else is a real site.
     */
    public static function mode(): string
    {
        $local = static fn (string $h): bool => in_array(strtolower($h), ['localhost', '127.0.0.1', '::1', '[::1]'], true) || str_ends_with(strtolower($h), '.localhost');
        $site = (string) parse_url((string) config('base_url', ''), PHP_URL_HOST);
        return config('agent.workspace') === true && $local($site) && $local((string) config('db.host', '')) ? 'workspace' : 'managed';
    }

    public function spend(string $what, int $n = 1): void
    {
        $this->used[$what] = ($this->used[$what] ?? 0) + $n;
        if ($this->used[$what] > self::LIMITS[$what]) {
            throw new ToolError('The limit of ' . self::LIMITS[$what] . " $what for one run is reached. Stop and report to the user.");
        }
    }

    /** What this run has used of its limits; set it when a run goes on in another process. @return array<string,int> */
    public function spent(?array $used = null): array
    {
        return $this->used = $used ?? $this->used;
    }

    public function brief(): Brief
    {
        return $this->brief ?? throw new ToolError('This site has no brief folder.');
    }
}
