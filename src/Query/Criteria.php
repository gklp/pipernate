<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Exception\PipernateException;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Model\Model;

/**
 * Fluent, chainable query builder — the modern successor to the legacy Criteria
 * (which required a separate Connector to run and interpolated values into SQL).
 *
 * Builder methods return $this for chaining; terminal methods (list/one/count/
 * sum/max/min) execute the query through the injected {@see QueryRunner}.
 *
 *   $orm->query(User::class)
 *       ->where('status', 'active')      // 2-arg: equals shortcut
 *       ->where('age', '>=', 18)         // 3-arg: explicit operator (string or Operator enum)
 *       ->whereGte('age', 18)            // or a typed helper
 *       ->whereAny(fn ($q) => $q         // OR group: ( … OR … )
 *           ->where('role', 'admin')->whereGte('age', 65))
 *       ->orderBy('created_at', 'DESC')
 *       ->limit(0, 20)
 *       ->cache(300)
 *       ->list();
 *
 * The WHERE-building methods (where/in/like/between/whereAny/…) live in
 * {@see BuildsConditions}, shared with the group closure builder.
 */
final class Criteria
{
    use BuildsConditions;

    /** @var list<array{column: string, direction: OrderDirection}> */
    private array $orders = [];

    private ?int $limitOffset = null;
    private ?int $limitCount = null;
    private bool $distinct = false;

    /** @var list<string> */
    private array $fields = [];

    private ReturnType $returnType = ReturnType::AsModel;
    private ?int $cacheTtl = null;

    /** @var list<string> */
    private array $with = [];

    /**
     * @param class-string<Model> $modelClass
     */
    public function __construct(
        private readonly QueryRunner $runner,
        private readonly string $modelClass,
    ) {
    }

    public function orderBy(string $column, OrderDirection|string $direction = OrderDirection::Asc): self
    {
        $this->orders[] = ['column' => $column, 'direction' => OrderDirection::coerce($direction)];

        return $this;
    }

    public function limit(int $offset, int $count): self
    {
        $this->limitOffset = $offset;
        $this->limitCount = $count;

        return $this;
    }

    public function distinct(): self
    {
        $this->distinct = true;

        return $this;
    }

    public function fields(string ...$columns): self
    {
        $this->fields = array_values($columns);

        return $this;
    }

    public function asArray(): self
    {
        $this->returnType = ReturnType::AsArray;

        return $this;
    }

    /**
     * Eagerly load the named relations for the result models in one batched query
     * each — avoiding N+1. No effect with asArray().
     */
    public function with(string ...$relations): self
    {
        $this->with = array_values(array_unique([...$this->with, ...$relations]));

        return $this;
    }

    public function asModel(): self
    {
        $this->returnType = ReturnType::AsModel;

        return $this;
    }

    /**
     * Cache this query's result for $ttlSeconds. No-op unless a cache backend was
     * given to the ORM.
     */
    public function cache(int $ttlSeconds): self
    {
        if ($ttlSeconds < 0) {
            throw new PipernateException('Cache TTL must be >= 0.');
        }
        $this->cacheTtl = $ttlSeconds;

        return $this;
    }

    // ---- Terminals ------------------------------------------------------

    /**
     * @return list<Model>|list<array<string, mixed>>
     */
    public function list(): array
    {
        return $this->runner->runSelect($this);
    }

    /**
     * Execute and return the first matching row (as a model or array), or null.
     * Runs on a clone, so this Criteria is left untouched (no LIMIT leaks into
     * later reuse of the same builder).
     *
     * @return Model|array<string, mixed>|null
     */
    public function single(): Model|array|null
    {
        $c = clone $this;
        $c->limit(0, 1);
        $rows = $this->runner->runSelect($c);

        return $rows[0] ?? null;
    }

    /**
     * Whether at least one row matches — cheaper than count() on large sets
     * (compiles to a LIMIT 1 probe).
     */
    public function exists(): bool
    {
        $c = clone $this;
        $c->asArray()->limit(0, 1);

        return $this->runner->runSelect($c) !== [];
    }

    /**
     * Fetch one page of results plus pagination bookkeeping. $page is 1-based.
     * Issues two queries: a COUNT for the total and a LIMIT/OFFSET for the items.
     */
    public function paginate(int $page, int $perPage): Page
    {
        if ($page < 1 || $perPage < 1) {
            throw new PipernateException('paginate() requires page >= 1 and perPage >= 1.');
        }

        $total = (clone $this)->count();

        $items = [];
        if ($total > 0) {
            $c = clone $this;
            $c->limit(($page - 1) * $perPage, $perPage);
            $items = $this->runner->runSelect($c);
        }

        return new Page(
            items: $items,
            total: $total,
            page: $page,
            perPage: $perPage,
            lastPage: max(1, (int) ceil($total / $perPage)),
        );
    }

    public function count(string $column = '*'): int
    {
        $result = $this->runner->runAggregate($this, 'COUNT', $column);

        return is_numeric($result) ? (int) $result : 0;
    }

    public function sum(string $column): int|float
    {
        $result = $this->runner->runAggregate($this, 'SUM', $column);

        return is_numeric($result) ? $result + 0 : 0;
    }

    public function max(string $column): mixed
    {
        return $this->runner->runAggregate($this, 'MAX', $column);
    }

    public function min(string $column): mixed
    {
        return $this->runner->runAggregate($this, 'MIN', $column);
    }

    /**
     * Bulk UPDATE the matching rows; returns affected count. Timestamps and the
     * soft-delete scope are applied automatically.
     *
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        return $this->runner->runUpdate($this, $values);
    }

    /**
     * Bulk delete the matching rows; returns affected count.
     */
    public function delete(): int
    {
        return $this->runner->runDelete($this);
    }

    // ---- Accessors for the runner --------------------------------------

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return $this->modelClass;
    }

    public function returnType(): ReturnType
    {
        return $this->returnType;
    }

    public function cacheTtl(): ?int
    {
        return $this->cacheTtl;
    }

    /**
     * @return list<string>
     */
    public function withRelations(): array
    {
        return $this->with;
    }

    public function toSpec(): QuerySpec
    {
        return new QuerySpec(
            table: MetadataRegistry::for($this->modelClass)->table,
            conditions: $this->conditions,
            orders: $this->orders,
            limitOffset: $this->limitOffset,
            limitCount: $this->limitCount,
            distinct: $this->distinct,
            fields: $this->fields,
        );
    }
}
