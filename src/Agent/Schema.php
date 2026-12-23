<?php
declare(strict_types=1);

namespace Agent;

/**
 * The part of JSON Schema the tools use: type, properties, required,
 * additionalProperties, items, enum, min/maxLength, minimum/maximum, min/maxItems.
 * Providers check arguments loosely or not at all, so this check is the one that counts.
 */
final class Schema
{
    /** @return array<string,string> errors by path */
    public static function errors(array $schema, mixed $value, string $path = 'input', int $depth = 0): array
    {
        if ($depth > 12) {
            return [$path => 'is nested too deeply'];
        }
        $type = $schema['type'] ?? null;
        $ok = match ($type) {
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            default => true,
        };
        if (!$ok) {
            return [$path => 'must be ' . match ($type) { 'object' => 'an object', 'array' => 'a list', 'integer' => 'a whole number', default => 'a ' . $type }];
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return [$path => 'must be one of: ' . implode(', ', array_map('strval', $schema['enum']))];
        }
        $errors = [];
        if (is_string($value)) {
            if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                $errors[$path] = 'has characters that are not text';
            } elseif (isset($schema['minLength']) && mb_strlen(trim($value)) < $schema['minLength']) {
                $errors[$path] = 'must not be empty';
            } elseif (isset($schema['maxLength']) && mb_strlen($value) > $schema['maxLength']) {
                $errors[$path] = 'must be at most ' . $schema['maxLength'] . ' characters';
            }
        } elseif (is_int($value) || is_float($value)) {
            if ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum'])) {
                $errors[$path] = 'is out of range';
            }
        } elseif ($type === 'array') {
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                return [$path => 'can have at most ' . $schema['maxItems'] . ' items'];
            }
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                return [$path => 'needs at least ' . $schema['minItems']];
            }
            foreach ($value as $i => $v) {
                $errors += self::errors($schema['items'] ?? [], $v, "$path.$i", $depth + 1);
            }
        } elseif ($type === 'object') {
            $props = (array) ($schema['properties'] ?? []);
            foreach ($schema['required'] ?? [] as $k) {
                if (!array_key_exists($k, $value)) {
                    $errors["$path.$k"] = 'is required';
                }
            }
            foreach ($value as $k => $v) {
                if (isset($props[$k])) {
                    $errors += self::errors($props[$k], $v, "$path.$k", $depth + 1);
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors["$path.$k"] = 'is not an argument of this tool' . ($props ? ' (use: ' . implode(', ', array_keys($props)) . ')' : '');
                }
            }
        }
        return $errors;
    }
}
