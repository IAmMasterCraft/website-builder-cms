<?php
declare(strict_types=1);

namespace Agent;

/**
 * Every tool the model has, and the one way to run them. The safety rules are
 * applied here, whichever model or connection asks: schema, the person's own
 * permissions, workspace mode, an approved plan, limits, audit log.
 */
final class Registry
{
    /** @var array<string,Tool> */
    private array $tools = [];

    public function __construct(private readonly Context $ctx)
    {
        foreach ([Tools\Notes::class, Tools\Site::class, Tools\Pages::class, Tools\Content::class, Tools\Media::class, Tools\Check::class, Tools\Find::class,
            Tools\Office::class, Tools\Enquiries::class, Tools\Decisions::class, Tools\Letters::class, Tools\Station::class] as $c) {
            foreach ($c::tools() as $t) {
                $this->tools[$t->name] = $t;
            }
        }
    }

    /** @return list<Tool> the tools this run may use */
    public function available(): array
    {
        return array_values(array_filter($this->tools, fn (Tool $t): bool => !$this->hidden($t)));
    }

    private function hidden(Tool $t): bool
    {
        return ($this->ctx->live && in_array($t->name, Live::NOT_HERE, true)) || ($this->ctx->readOnly && $t->writes) || ($this->ctx->review && ($t->writes || $t->notes))
            || ($t->when !== null && (!$this->ctx->live || !($t->when)()));
    }

    /** Run a tool. Refusals are ToolError; anything else unexpected is logged and hidden. */
    public function call(string $name, mixed $input): Result
    {
        $tool = $this->tools[$name] ?? null;
        if ($tool === null || $this->hidden($tool)) {
            throw new ToolError('There is no tool called ' . mb_substr($name, 0, 60) . ' in this run.');
        }
        if (!is_array($input)) {
            throw new ToolError('The arguments must be a JSON object.');
        }
        if ($errors = Schema::errors($tool->schema(), $input)) {
            throw ToolError::fields($errors);
        }
        $user = current_user(true);
        if ($user === null || (int) $user['id'] !== $this->ctx->userId || ($tool->permission !== '' && !user_can($user, $tool->permission))) {
            throw new ToolError('The person you work for does not have permission to do this.');
        }
        if (user_is_scoped($user)) {
            throw new ToolError('The person you work for looks after one chapter only. The agent works for administrators of the whole site.');
        }
        // Without the live rules, only a local draft site; a draft site never gets the live rules.
        if (Context::mode() !== ($this->ctx->live ? 'managed' : 'workspace')) {
            throw new ToolError($this->ctx->live ? 'This is a local draft site.' : 'This is not a local draft site. On a live site the agent works through the assistant in the admin area.');
        }
        if ($tool->writes) {
            if (!$this->ctx->live && !Plan::approved()) {
                throw new ToolError('The plan is not approved yet. Submit it with plan_submit, then stop and wait for the person.');
            }
            $this->ctx->spend('writes');
        }
        return $this->guarded($name, function () use ($tool, $input): Result {
            if (!$this->ctx->live) {
                return ($tool->handler)($input, $this->ctx);
            }
            if (!$tool->writes) {
                return self::screened(($tool->handler)($input, $this->ctx));
            }
            [$propose, $input, $note] = Live::decide($tool, $input);
            if ($propose) {
                return Proposals::add($tool, $input, $this->ctx);
            }
            $r = ($tool->handler)($input, $this->ctx);
            return $note === '' ? $r : new Result($r->data + ['note' => $note], $r->images);
        });
    }

    /** A password, or a list of people that visitors cannot see, does not go to the AI service. */
    private static function screened(Result $r): Result
    {
        $texts = [];
        $data = $r->data;
        array_walk_recursive($data, static function (mixed $v) use (&$texts): void {
            if (is_string($v)) {
                $texts[] = Facts::untag($v);
            }
        });
        $why = Brief::unsafe("\n" . implode("\n", $texts));
        $fields = $r->data['fields'] ?? $r->data;
        $open = ($fields['status'] ?? 'published') === 'published' && ($r->data['visibility'] ?? $fields['visibility'] ?? 'public') === 'public';
        if ($why !== null && ($why === Brief::SECRET || !$open)) {
            throw new ToolError("This was not opened: it looks like it holds $why. Tell the person, and leave it alone.");
        }
        return $r;
    }

    /** A tool by name, for carrying out an approved proposal. */
    public function tool(string $name): Tool
    {
        $t = $this->tools[$name] ?? throw new ToolError('This step does not exist any more.');
        if ($t->when !== null && !($t->when)()) {
            throw new ToolError('This part of the site is switched off, or you may not decide on it.');
        }
        return $t;
    }

    /** Facts come from the right place while $fn runs, and unexpected errors stay hidden. */
    public function guarded(string $name, callable $fn): mixed
    {
        Facts::source($this->ctx);
        try {
            return $fn();
        } catch (ToolError $e) {
            throw $e;
        } catch (\Core\ConflictException) {
            throw new ToolError('Someone else changed this item at the same time. Read it again and retry.');
        } catch (\DomainException | \Core\UploadException $e) {
            throw new ToolError($e->getMessage());
        } catch (\Throwable $e) {
            settings_all([]);
            error_log("agent tool $name: " . $e);
            throw new ToolError('The tool failed for an internal reason. It was logged. Do not repeat the same call; tell the user if it blocks you.');
        } finally {
            Facts::source(null);
        }
    }
}
