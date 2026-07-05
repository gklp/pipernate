<?php

declare(strict_types=1);

namespace Pipernate\Clock;

use DateTimeImmutable;

/**
 * Source of the current time. Abstracted so timestamp behavior is deterministic
 * in tests (inject a fixed clock).
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
