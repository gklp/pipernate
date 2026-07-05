<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use DateTimeImmutable;
use Pipernate\Clock\Clock;

/**
 * A clock returning a controllable fixed time, for deterministic timestamp tests.
 */
final class FixedClock implements Clock
{
    public function __construct(private DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(string $iso): void
    {
        $this->now = new DateTimeImmutable($iso);
    }
}
