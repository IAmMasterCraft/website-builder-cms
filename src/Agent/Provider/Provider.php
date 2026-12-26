<?php
declare(strict_types=1);

namespace Agent\Provider;

use Agent\Http;
use Agent\ProviderError;
use Agent\Reply;
use Agent\Result;
use Agent\Tool;

/**
 * A conversation with one model. Each adapter keeps the history in its own
 * company's format and sends the model's answers back exactly as they came
 * (reasoning included), only ever adding at the end. Answers are decoded as
 * objects, so an empty {} does not come back as [].
 */
abstract class Provider
{
    public const MAX_OUTPUT = 16000;
    public const EFFORTS = ['low', 'medium', 'high'];

    /** @var list<mixed> */
    protected array $history = [];

    /** @param list<Tool> $tools */
    public function __construct(
        protected readonly Http $http,
        protected readonly string $model,
        #[\SensitiveParameter] private readonly string $key,
        protected readonly string $system,
        protected readonly array $tools,
        protected readonly string $effort = 'medium',
        protected readonly string $base = '',
    ) {
    }

    public static function make(string $service, Http $http, string $model, #[\SensitiveParameter] string $key, string $system, array $tools, string $effort = 'medium', string $base = ''): self
    {
        $class = match ($service) {
            'anthropic' => Anthropic::class,
            'openai' => OpenAi::class,
            'google' => Google::class,
            'compatible' => OpenAiCompatible::class,
            default => throw new ProviderError('Unknown AI service: ' . $service),
        };
        return new $class($http, $model, $key, $system, $tools, $effort, $base);
    }

    public function __debugInfo(): array
    {
        return ['model' => $this->model, 'turns' => count($this->history)];
    }

    abstract public function user(string $text): void;

    /** @param list<array{id:string, name:string, result:Result|string}> $results a string is a refusal */
    abstract public function results(array $results): void;

    abstract protected function url(): string;

    /** @return array<string,string> */
    abstract protected function headers(string $key): array;

    abstract protected function body(): array;

    /** Read an answer and add it to the history. */
    abstract protected function read(\stdClass $r): Reply;

    /** The conversation so far, to continue in another process. */
    public function export(): string
    {
        return self::encode($this->history);
    }

    /** Continue an exported conversation: decoded as objects, so it is sent again exactly as it was. */
    public function import(string $history): void
    {
        $this->history = json_decode($history, false, 256, JSON_THROW_ON_ERROR);
    }

    private static function encode(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    public function send(): Reply
    {
        return $this->read($this->http->post($this->url(), $this->headers($this->key), self::encode($this->body())));
    }

    /** About how many tokens the next request has to read, rather too many than too few. */
    public function size(): int
    {
        // A picture costs by its size on the screen, not by its bytes.
        $text = (string) preg_replace('~[A-Za-z0-9+/=]{3000,}~', str_repeat('x', 6000), self::encode($this->body()));
        return (int) ceil(strlen($text) / 3);
    }

    /** Arguments as PHP arrays; a JSON text (OpenAI) or an object. Null when it is not JSON. */
    protected static function input(mixed $args): mixed
    {
        return is_string($args) ? json_decode($args === '' ? '{}' : $args, true, 64) : json_decode((string) json_encode($args), true, 64);
    }

    protected static function num(mixed $v): int
    {
        return is_int($v) || is_float($v) ? max(0, (int) $v) : 0;
    }

    protected static function dataUri(array $image): string
    {
        return 'data:' . $image['mime'] . ';base64,' . base64_encode($image['data']);
    }

    /** @return array{0:string, 1:list<array{mime:string,data:string}>, 2:bool} text, pictures, failed */
    protected static function parts(Result|string $r): array
    {
        return $r instanceof Result ? [$r->json(), $r->images, false] : [$r, [], true];
    }
}
