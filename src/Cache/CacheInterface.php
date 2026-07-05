<?php

declare(strict_types=1);

namespace Pipernate\Cache;

/**
 * A minimal cache contract with PSR-16 (SimpleCache) identical method shapes, so
 * Pipernate carries zero runtime dependencies while remaining a 5-line bridge
 * away from any psr/simple-cache implementation.
 */
interface CacheInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value, ?int $ttl = null): bool;

    public function delete(string $key): bool;

    public function clear(): bool;

    public function has(string $key): bool;
}
