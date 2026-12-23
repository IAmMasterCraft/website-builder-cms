<?php
declare(strict_types=1);

namespace Agent;

/**
 * One tool the model may call. The handler receives input that already passed
 * the schema. $writes: changes the site (needs workspace mode and an approved plan).
 */
final class Tool
{
    /** @param array<string,array> $properties JSON Schema per argument @param list<string> $required */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $properties,
        public readonly array $required,
        public readonly string $permission,
        public readonly bool $writes,
        public readonly \Closure $handler,
        /** Tools of the planning step: they write only the agent's own notes. */
        public readonly bool $notes = false,
    ) {
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => $this->properties === [] ? new \stdClass() : $this->properties,
            'required' => $this->required,
            'additionalProperties' => false,
        ];
    }
}
