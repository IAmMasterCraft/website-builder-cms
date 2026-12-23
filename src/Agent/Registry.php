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
        foreach ([Tools\Notes::class, Tools\Site::class, Tools\Pages::class, Tools\Content::class, Tools\Media::class, Tools\Check::class] as $c) {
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
        return ($this->ctx->readOnly && $t->writes) || ($this->ctx->review && ($t->writes || $t->notes));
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
        if ($user === null || (int) $user['id'] !== $this->ctx->userId || !user_can($user, $tool->permission)) {
            throw new ToolError('The person you work for does not have permission to do this.');
        }
        if (user_is_scoped($user)) {
            throw new ToolError('The person you work for looks after one chapter only. The agent works for administrators of the whole site.');
        }
        if (Context::mode() !== 'workspace') {
            throw new ToolError('This is not a local draft site. The agent does not work on live sites yet.');
        }
        if ($tool->writes) {
            if (!Plan::approved()) {
                throw new ToolError('The plan is not approved yet. Submit it with plan_submit, then stop and wait for the person.');
            }
            $this->ctx->spend('writes');
        }
        try {
            return ($tool->handler)($input, $this->ctx);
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
        }
    }
}
