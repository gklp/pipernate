<?php

declare(strict_types=1);

namespace Pipernate\Cache;

/**
 * In-process cache backed by a plain array. Ideal for tests and single-request
 * memoization; nothing survives the process.
 */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, array{value: mixed, expiresAt: ?int}> */
    private array $store = [];

    public function __construct(private readonly ?ClockInterface $clock = null)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $entry = $this->store[$key] ?? null;
        if ($entry === null) {
            return $default;
        }
        if ($entry['expiresAt'] !== null && $entry['expiresAt'] <= $this->now()) {
            unset($this->store[$key]);

            return $default;
        }

        return $entry['value'];
    }

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $this->store[$key] = [
            'value' => $value,
            'expiresAt' => $ttl !== null && $ttl > 0 ? $this->now() + $ttl : null,
        ];

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->store[$key]);

        return true;
    }

    public function clear(): bool
    {
        $this->store = [];

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    private function now(): int
    {
        return $this->clock?->now() ?? time();
    }
}
