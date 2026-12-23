<?php
declare(strict_types=1);

namespace Agent;

/** One answer of a model, in the same shape for every company. */
final class Reply
{
    /**
     * @param 'done'|'tools'|'stopped' $stop 'stopped': cut off, refused or failed, so no tool of it may run
     * @param list<array{id:string, name:string, input:mixed}> $calls
     * @param array{input:int, cached:int, cache_write:int, output:int} $usage input = not cached
     */
    public function __construct(
        public readonly string $text,
        public readonly array $calls,
        public readonly string $stop,
        public readonly string $why,
        public readonly array $usage,
    ) {
    }
}
