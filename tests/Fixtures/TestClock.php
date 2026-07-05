<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Cache\ClockInterface;

/**
 * A hand-cranked clock so TTL-expiry tests don't have to sleep.
 */
final class TestClock implements ClockInterface
{
    public function __construct(private int $now = 1_000_000)
    {
    }

    public function now(): int
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $this->now += $seconds;
    }
}
