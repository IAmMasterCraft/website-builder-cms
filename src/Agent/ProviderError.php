<?php
declare(strict_types=1);

namespace Agent;

/** The AI service refused or failed. The message is safe to show: it never holds the key. */
final class ProviderError extends \RuntimeException
{
    /** The request was sent but its answer was lost, so the service may have charged for it. */
    public const MAYBE_BILLED = 1;
}
