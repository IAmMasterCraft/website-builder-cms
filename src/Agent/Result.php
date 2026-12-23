<?php
declare(strict_types=1);

namespace Agent;

/** What a tool returns: data for the model and, for previews, pictures. */
final class Result
{
    /** @param list<array{mime:string, data:string}> $images raw bytes */
    public function __construct(public readonly array $data, public readonly array $images = [])
    {
    }

    public function json(): string
    {
        return json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
