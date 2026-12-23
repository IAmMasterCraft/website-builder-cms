<?php
declare(strict_types=1);

namespace Agent;

/** A tool call that was refused. Nothing was saved; the message goes back to the model. */
final class ToolError extends \RuntimeException
{
    /** @param array<string,string> $errors by field */
    public static function fields(array $errors): self
    {
        $lines = [];
        foreach ($errors as $k => $m) {
            $lines[] = "- $k: $m";
        }
        return new self("Nothing was saved. Fix these and call the tool again:\n" . implode("\n", $lines));
    }
}
