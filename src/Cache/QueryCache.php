<?php

declare(strict_types=1);

namespace Pipernate\Cache;

use Pipernate\Sql\CompiledQuery;

/**
 * Query-result caching with per-table version invalidation.
 *
 * Each table has a version counter under "pipernate:v:{table}". A cached query's
 * key embeds the current version, so bumping the version on a write instantly
 * orphans every previously cached query for that table (TTL then reaps them).
 *
 * Raw Pipernate::execute() writes do NOT bump versions — TTL is the staleness
 * ceiling there (documented in the README).
 */
final class QueryCache
{
    private const QUERY_PREFIX = 'pipernate:q:';
    private const VERSION_PREFIX = 'pipernate:v:';

    /** Sentinel distinguishing a genuine cached null from a cache miss. */
    private readonly object $miss;

    public function __construct(private readonly CacheInterface $cache)
    {
        $this->miss = new \stdClass();
    }

    /**
     * Return the cached result for a single-table query, or compute+store it.
     *
     * @param callable(): mixed $producer
     */
    public function remember(string $table, CompiledQuery $query, int $ttl, callable $producer): mixed
    {
        return $this->rememberTagged([$table], $query, $ttl, $producer);
    }

    /**
     * Like {@see remember()} but the cache entry is tagged with several tables,
     * so bumping any of their versions invalidates it. An empty $tables list
     * means the entry is TTL-only (not tied to any table version).
     *
     * @param list<string>      $tables
     * @param callable(): mixed $producer
     */
    public function rememberTagged(array $tables, CompiledQuery $query, int $ttl, callable $producer): mixed
    {
        $key = $this->keyFor($tables, $query);

        $cached = $this->cache->get($key, $this->miss);
        if ($cached !== $this->miss) {
            return $cached;
        }

        $value = $producer();
        $this->cache->set($key, $value, $ttl);

        return $value;
    }

    /** Invalidate every cached query tagged with a table by advancing its version. */
    public function invalidateTable(string $table): void
    {
        $this->cache->set(self::VERSION_PREFIX . $table, $this->versionOf($table) + 1);
    }

    private function versionOf(string $table): int
    {
        $version = $this->cache->get(self::VERSION_PREFIX . $table);

        return is_int($version) ? $version : 1;
    }

    /**
     * @param list<string> $tables
     */
    private function keyFor(array $tables, CompiledQuery $query): string
    {
        sort($tables);

        $versions = [];
        foreach ($tables as $table) {
            $versions[] = $table . 'v' . $this->versionOf($table);
        }

        $namespace = $tables === [] ? 'native' : implode(',', $tables);
        $fingerprint = $query->sql . '|' . serialize($query->params) . '|' . implode(';', $versions);

        return self::QUERY_PREFIX . $namespace . ':' . sha1($fingerprint);
    }
}
