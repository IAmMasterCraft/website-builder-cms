<?php
declare(strict_types=1);

namespace Core;

/** The same work is running already: not a failure, and nothing to report. */
final class Busy extends \RuntimeException
{
}
