<?php

declare(strict_types=1);

namespace Pipernate\Cache;

use Pipernate\Exception\CacheException;

/**
 * CacheInterface backed by {@see MemcachedClient}.
 *
 * Values are serialized (so arrays/objects/null round-trip). Logical keys are
 * namespaced and hashed into valid memcached keys.
 *
 * Resilience: any MemcachedClient failure (dead server, timeout, protocol error)
 * is swallowed and reported as a cache miss / failed write, so an unavailable
 * memcached degrades performance but never breaks a query.
 *
 * Security: unserialize() trusts the cache contents — treat the memcached server
 * at the same trust level as your database (documented in the README).
 */
final class MemcachedCache implements CacheInterface
{
    private const FLAG_SERIALIZED = 1;
    private const KEY_PREFIX = 'pn:';

    public function __construct(private readonly MemcachedClient $client)
    {
    }

    public static function connect(
        string $host = '127.0.0.1',
        int $port = 11211,
        float $connectTimeout = 1.0,
        float $ioTimeout = 1.0,
    ): self {
        return new self(new MemcachedClient($host, $port, $connectTimeout, $ioTimeout));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        try {
            $result = $this->client->get($this->mapKey($key));
        } catch (CacheException) {
            return $default;
        }

        if ($result === null) {
            return $default;
        }

        [$flags, $payload] = $result;
        if (($flags & self::FLAG_SERIALIZED) === self::FLAG_SERIALIZED) {
            $value = @unserialize($payload, ['allowed_classes' => true]);

            return $value === false && $payload !== serialize(false) ? $default : $value;
        }

        return $payload;
    }

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        try {
            return $this->client->set(
                $this->mapKey($key),
                serialize($value),
                self::FLAG_SERIALIZED,
                $ttl !== null && $ttl > 0 ? $ttl : 0,
            );
        } catch (CacheException) {
            return false;
        }
    }

    public function delete(string $key): bool
    {
        try {
            return $this->client->delete($this->mapKey($key));
        } catch (CacheException) {
            return false;
        }
    }

    public function clear(): bool
    {
        try {
            return $this->client->flushAll();
        } catch (CacheException) {
            return false;
        }
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    /** Map an arbitrary logical key to a valid, collision-resistant memcached key. */
    private function mapKey(string $key): string
    {
        return self::KEY_PREFIX . sha1($key);
    }
}
