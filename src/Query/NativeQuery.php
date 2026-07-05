<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Exception\PipernateException;
use Pipernate\Model\Model;

/**
 * A raw SQL query with a fluent result API — for joins, CTEs, stored procedures
 * and anything the {@see Criteria} builder can't express. The successor to the
 * legacy Connector's executeQuery()/getQueryResult*() family.
 *
 * Intent is explicit at the call site (list/one/scalar for reads, run for
 * writes), so no SELECT-vs-write guessing is needed. Values must be bound
 * params — never interpolate.
 *
 *   $orm->sql('SELECT * FROM users u JOIN orders o ON o.user_id = u.id WHERE u.age > ?', [18])
 *       ->cache(300, 'users', 'orders')
 *       ->asModel(User::class)
 *       ->list();
 */
final class NativeQuery
{
    private ReturnType $returnType = ReturnType::AsArray;

    /** @var class-string<Model>|null */
    private ?string $modelClass = null;

    private ?int $cacheTtl = null;

    /** @var list<string> */
    private array $cacheTables = [];

    /**
     * @param list<mixed> $params
     */
    public function __construct(
        private readonly NativeQueryRunner $runner,
        private readonly string $sql,
        private readonly array $params = [],
    ) {
    }

    /**
     * Hydrate result rows into a model class.
     *
     * @param class-string<Model> $modelClass
     */
    public function asModel(string $modelClass): self
    {
        $this->modelClass = $modelClass;
        $this->returnType = ReturnType::AsModel;

        return $this;
    }

    /** Return plain associative-array rows (the default). */
    public function asArray(): self
    {
        $this->modelClass = null;
        $this->returnType = ReturnType::AsArray;

        return $this;
    }

    /**
     * Cache this read for $ttlSeconds. List the tables it depends on so that
     * {@see \Pipernate\Pipernate::invalidate()} can drop it after a native write;
     * with no tables given the entry is TTL-only.
     */
    public function cache(int $ttlSeconds, string ...$tables): self
    {
        if ($ttlSeconds < 0) {
            throw new PipernateException('Cache TTL must be >= 0.');
        }
        $this->cacheTtl = $ttlSeconds;
        $this->cacheTables = array_values($tables);

        return $this;
    }

    // ---- Terminals ------------------------------------------------------

    /**
     * @return list<Model>|list<array<string, mixed>>
     */
    public function list(): array
    {
        return $this->runner->runNativeFetch($this);
    }

    /**
     * The first result row (as a model or array), or null when empty.
     *
     * @return Model|array<string, mixed>|null
     */
    public function single(): Model|array|null
    {
        return $this->runner->runNativeFetch($this)[0] ?? null;
    }

    /** First column of the first row (e.g. a COUNT/SUM), or null when empty. */
    public function scalar(): mixed
    {
        return $this->runner->runNativeScalar($this);
    }

    /**
     * Each non-empty result set produced by the statement, in order — for stored
     * procedures that emit multiple SELECTs. Returned as raw arrays (sets may
     * have different shapes); not cached. Empty sets (including the trailing
     * status set a MySQL CALL appends) are omitted.
     *
     * @return list<list<array<string, mixed>>>
     */
    public function listSets(): array
    {
        return $this->runner->runNativeFetchSets($this);
    }

    /** Execute a write (INSERT/UPDATE/DELETE/DDL/CALL) and return affected rows. */
    public function run(): int
    {
        return $this->runner->runNativeExecute($this);
    }

    // ---- Accessors for the runner --------------------------------------

    public function sql(): string
    {
        return $this->sql;
    }

    /**
     * @return list<mixed>
     */
    public function params(): array
    {
        return $this->params;
    }

    public function returnType(): ReturnType
    {
        return $this->returnType;
    }

    /**
     * @return class-string<Model>|null
     */
    public function modelClass(): ?string
    {
        return $this->modelClass;
    }

    public function cacheTtl(): ?int
    {
        return $this->cacheTtl;
    }

    /**
     * @return list<string>
     */
    public function cacheTables(): array
    {
        return $this->cacheTables;
    }
}
