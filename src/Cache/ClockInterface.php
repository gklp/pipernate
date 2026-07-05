<?php

declare(strict_types=1);

namespace Pipernate\Cache;

/**
 * A source of the current Unix timestamp. Lets tests drive TTL expiry
 * deterministically instead of sleeping.
 */
interface ClockInterface
{
    public function now(): int;
}
