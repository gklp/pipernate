<?php

declare(strict_types=1);

namespace Pipernate\Clock;

use DateTimeImmutable;

/**
 * The default clock — the real wall-clock time.
 */
final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
