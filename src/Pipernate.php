<?php

declare(strict_types=1);

namespace Pipernate;

use Pipernate\Cache\CacheInterface;
use Pipernate\Cache\QueryCache;
use Pipernate\Clock\Clock;
use Pipernate\Clock\SystemClock;
use Pipernate\Connection\Connection;
use Pipernate\Exception\ModelException;
use Pipernate\Exception\PipernateException;
use Pipernate\Model\Cast\DateTimeCaster;
use Pipernate\Model\Hydrator;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Model\Model;
use Pipernate\Model\ModelMetadata;
use Pipernate\Model\RelationLoader;
use Pipernate\Query\Condition;
use Pipernate\Query\Criteria;
use Pipernate\Query\NativeQuery;
use Pipernate\Query\NativeQueryRunner;
use Pipernate\Query\QueryRunner;
use Pipernate\Query\QuerySpec;
use Pipernate\Query\ReturnType;
use Pipernate\Sql\CompiledQuery;
use Pipernate\Sql\Grammar\Grammar;

/**
 * The ORM entry point and query runner — the modern successor to the legacy
 * Connector. Build one with a {@see Config}, then use query()/save()/update()/
 * delete().
 *
 *   $orm = new Pipernate(Config::sqlite());
 *   $orm->save($user);
 *   $active = $orm->query(User::class)->where('status', 'active')->list();
 */
final class Pipernate implements QueryRunner, NativeQueryRunner
{
    private readonly Connection $connection;
    private readonly Grammar $grammar;
    private readonly Hydrator $hydrator;
    private readonly ?QueryCache $queryCache;
    private readonly Clock $clock;
    private readonly int $maxBindParameters;
    private ?RelationLoader $relationLoader = null;

    /**
     * Table invalidations queued while a transaction is open.
     *
     * @var array<string, true>
     */
    private array $pendingInvalidations = [];

    public function __construct(Config $config, ?CacheInterface $cache = null, ?Clock $clock = null)
    {
        $this->connection = new Connection($config);
        $this->grammar = Grammar::forDriver($config->driver());
        $this->hydrator = new Hydrator();
        $this->queryCache = $cache !== null ? new QueryCache($cache) : null;
        $this->clock = $clock ?? new SystemClock();
        $this->maxBindParameters = $config->maxBindParameters ?? $this->grammar->maxBindParameters();
    }

    /**
     * Run $fn inside a database transaction, returning its result. Commits on
     * success, rolls back and rethrows on any exception. Nesting is supported via
     * savepoints, so calling transaction() inside another is safe.
     *
     * Cache invalidations from writes are deferred until the outermost commit and
     * discarded on an outermost rollback, so a rolled-back write never orphans a
     * valid cache entry.
     *
     * @template T
     * @param callable(self): T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        $this->connection->beginTransaction();

        try {
            $result = $fn($this);
            $this->connection->commit();
        } catch (\Throwable $e) {
            try {
                $this->connection->rollBack();
            } catch (\Pipernate\Exception\TransactionException) {
                // A lost connection already force-reset the transaction state;
                // best-effort rollback must not mask the original exception.
            }
            if (!$this->connection->hasActiveTransaction()) {
                $this->pendingInvalidations = []; // nothing persisted; drop queued bumps
            }
            throw $e;
        }

        if (!$this->connection->hasActiveTransaction()) {
            $this->flushPendingInvalidations();
        }

        return $result;
    }

    /**
     * Start a fluent query for a model class.
     *
     * @param class-string<Model> $modelClass
     */
    public function query(string $modelClass): Criteria
    {
        return new Criteria($this, $modelClass);
    }

    /**
     * INSERT a model. Any generated primary key is written back into the model,
     * which is returned for chaining.
     */
    public function save(Model $model): Model
    {
        $metadata = MetadataRegistry::for($model::class);
        if ($metadata->hasTimestamps()) {
            $metadata->applyTimestamps($model, $this->clock->now());
        }
        $values = $metadata->extract($model);
        $needsId = $metadata->primaryKey !== null && $metadata->primaryKeyValue($model) === null;

        if ($this->grammar->insertReturnsId() && $metadata->primaryKey !== null) {
            // Postgres: read the generated key back from a RETURNING clause.
            $rows = $this->connection->fetchAll(
                $this->grammar->compileInsert($metadata->table, $values, $metadata->primaryKey),
            );
            if ($needsId && isset($rows[0][$metadata->primaryKey])) {
                $metadata->setPrimaryKeyValue($model, $rows[0][$metadata->primaryKey]);
            }
        } else {
            $this->connection->execute($this->grammar->compileInsert($metadata->table, $values));
            if ($needsId) {
                $metadata->setPrimaryKeyValue($model, $this->connection->lastInsertId());
            }
        }

        $this->invalidateTable($metadata->table);

        return $model;
    }

    /**
     * Bulk INSERT many models of the same class. All models must expose the same
     * set of columns. Returns the inserted row count.
     *
     * Batches larger than the driver's bind-parameter budget are automatically
     * split into chunks, executed atomically inside a transaction.
     *
     * Note: generated ids are NOT written back (unreliable across dialects for
     * multi-row inserts) — use save() in a loop if you need each id.
     *
     * @param list<Model> $models
     */
    public function saveAll(array $models): int
    {
        if ($models === []) {
            return 0;
        }

        $class = $models[0]::class;
        $metadata = MetadataRegistry::for($class);

        $columns = null;
        $rows = [];
        foreach ($models as $model) {
            if ($model::class !== $class) {
                throw new PipernateException('saveAll() requires all models to be the same class.');
            }
            if ($metadata->hasTimestamps()) {
                $metadata->applyTimestamps($model, $this->clock->now());
            }
            $values = $metadata->extract($model);
            $columns ??= array_keys($values);
            if (array_keys($values) !== $columns) {
                throw new PipernateException('saveAll() requires every model to set the same columns.');
            }
            $rows[] = array_values($values);
        }

        /** @var list<string> $columns */
        $chunkSize = max(1, intdiv($this->maxBindParameters, max(1, count($columns))));
        $chunks = array_chunk($rows, $chunkSize);

        $insert = function () use ($metadata, $columns, $chunks): int {
            $affected = 0;
            foreach ($chunks as $chunk) {
                $affected += $this->connection->execute(
                    $this->grammar->compileBulkInsert($metadata->table, $columns, $chunk),
                );
            }

            return $affected;
        };

        // Multiple chunks are wrapped in a transaction so a mid-batch failure
        // never leaves a partial insert behind.
        $affected = count($chunks) > 1 ? $this->transaction($insert) : $insert();
        $this->invalidateTable($metadata->table);

        return $affected;
    }

    /**
     * INSERT the model, or UPDATE the existing row when it collides with a unique
     * key ("upsert"). Returns the driver's affected-row count (MySQL reports 2 for
     * an update, 1 for an insert — that's MySQL semantics, not a bug).
     *
     * $by names the conflict-target columns for PostgreSQL/SQLite (their
     * ON CONFLICT clause requires one); it defaults to the primary key. MySQL
     * matches against ANY unique index and ignores $by.
     *
     * On conflict, every set column is overwritten EXCEPT the conflict columns,
     * the primary key, and created_at (an update must not rewrite creation time);
     * updated_at is stamped as usual for #[Timestamps] models.
     *
     * @param list<string> $by
     */
    public function upsert(Model $model, array $by = []): int
    {
        $metadata = MetadataRegistry::for($model::class);
        if ($metadata->hasTimestamps()) {
            $metadata->applyTimestamps($model, $this->clock->now());
        }
        $values = $metadata->extract($model);

        $conflictColumns = $by !== [] ? $by : [$metadata->requirePrimaryKey()];

        $excluded = [...$conflictColumns, $metadata->primaryKey, $metadata->createdAtColumn];
        $updateColumns = array_values(array_filter(
            array_keys($values),
            static fn (string $c): bool => !in_array($c, $excluded, true),
        ));

        $affected = $this->connection->execute(
            $this->grammar->compileUpsert($metadata->table, $values, $conflictColumns, $updateColumns),
        );
        $this->invalidateTable($metadata->table);

        return $affected;
    }

    /**
     * UPDATE a model by its primary key. Returns the affected row count.
     */
    public function update(Model $model): int
    {
        $metadata = MetadataRegistry::for($model::class);
        $pk = $metadata->requirePrimaryKey();
        $pkValue = $metadata->primaryKeyValue($model);
        if ($pkValue === null) {
            throw ModelException::primaryKeyNotSet($model::class, $pk);
        }

        if ($metadata->hasTimestamps()) {
            $metadata->applyTimestamps($model, $this->clock->now());
        }
        $values = $metadata->extract($model);
        unset($values[$pk]); // never update the primary key itself

        $affected = $this->connection->execute(
            $this->grammar->compileUpdate($metadata->table, $values, $pk, $pkValue),
        );
        $this->invalidateTable($metadata->table);

        return $affected;
    }

    /**
     * DELETE a model by its primary key. Returns the affected row count.
     */
    public function delete(Model $model): int
    {
        $metadata = MetadataRegistry::for($model::class);
        $pk = $metadata->requirePrimaryKey();
        $pkValue = $metadata->primaryKeyValue($model);
        if ($pkValue === null) {
            throw ModelException::primaryKeyNotSet($model::class, $pk);
        }

        $affected = $this->connection->execute($this->grammar->compileDelete($metadata->table, $pk, $pkValue));
        $this->invalidateTable($metadata->table);

        return $affected;
    }

    /**
     * Start a fluent native (raw SQL) query — for joins, CTEs, procedures and
     * anything the Criteria builder can't express. Values must be bound $params.
     *
     *   $orm->sql('SELECT * FROM users WHERE age > ?', [18])->asModel(User::class)->list();
     *
     * @param list<mixed> $params
     */
    public function sql(string $sql, array $params = []): NativeQuery
    {
        return new NativeQuery($this, $sql, $params);
    }

    /**
     * Manually invalidate cached queries tagged with the given tables. Use after
     * a native write, which — unlike save()/update()/delete() — cannot know which
     * tables it touched.
     */
    public function invalidate(string ...$tables): void
    {
        foreach ($tables as $table) {
            $this->invalidateTable($table);
        }
    }

    /**
     * Invalidate one table's cached queries, honoring transaction deferral: while
     * a transaction is open the bump is queued and only applied on the outermost
     * commit (or dropped on rollback).
     */
    private function invalidateTable(string $table): void
    {
        if ($this->queryCache === null) {
            return;
        }

        if ($this->connection->hasActiveTransaction()) {
            $this->pendingInvalidations[$table] = true;
        } else {
            $this->queryCache->invalidateTable($table);
        }
    }

    private function flushPendingInvalidations(): void
    {
        foreach (array_keys($this->pendingInvalidations) as $table) {
            $this->queryCache?->invalidateTable($table);
        }
        $this->pendingInvalidations = [];
    }

    /**
     * Run a raw SQL statement directly. Row-returning statements (SELECT, WITH,
     * SHOW, PRAGMA, EXPLAIN, VALUES, DESCRIBE) return their rows; everything else
     * returns the affected row count. For richer control (hydration, scalars,
     * caching) prefer {@see sql()}.
     *
     * Note: writes made this way do NOT invalidate cached queries — call
     * {@see invalidate()} yourself (see README).
     *
     * @param list<mixed> $params
     * @return list<array<string, mixed>>|int
     */
    public function execute(string $sql, array $params = []): array|int
    {
        $query = new CompiledQuery($sql, $params);
        if (preg_match('/^\s*(SELECT|WITH|SHOW|PRAGMA|EXPLAIN|VALUES|DESCRIBE|DESC)\b/i', $sql) === 1) {
            return $this->connection->fetchAll($query);
        }

        return $this->connection->execute($query);
    }

    public function connection(): Connection
    {
        return $this->connection;
    }

    // ---- QueryRunner ----------------------------------------------------

    public function runSelect(Criteria $criteria): array
    {
        $spec = $criteria->toSpec();
        $compiled = $this->grammar->compileSelect($spec);

        // Cache the raw DB rows (plain arrays, cheap+safe to serialize), then
        // hydrate on the way out — so the return type never affects the cache.
        $rows = $this->fetchMaybeCached($spec->table, $compiled, $criteria->cacheTtl());

        if ($criteria->returnType() === ReturnType::AsArray) {
            return $rows;
        }

        $models = $this->hydrator->hydrateAll($rows, $criteria->modelClass());

        // Attach the loader so relations can be lazily accessed later.
        foreach ($models as $model) {
            $model->setRelationLoader($this->relationLoader());
        }

        // Eagerly load requested relations (dot-notation nesting supported) —
        // one batched query per segment, so it never becomes N+1.
        if ($criteria->withRelations() !== []) {
            $this->relationLoader()->loadPaths($models, $criteria->withRelations());
        }

        return $models;
    }

    private function relationLoader(): RelationLoader
    {
        return $this->relationLoader ??= new RelationLoader($this);
    }

    /**
     * Dialect-safe `SELECT * FROM <table> WHERE <column> IN (...)` for tables
     * that have no model (e.g. many-to-many pivot tables). Identifiers are
     * validated/quoted by the grammar and values are bound.
     *
     * @internal used by {@see RelationLoader}
     * @param list<int|string> $values
     * @return list<array<string, mixed>>
     */
    public function fetchWhereIn(string $table, string $column, array $values): array
    {
        if ($values === []) {
            return [];
        }

        $spec = new QuerySpec(
            table: $table,
            conditions: [Condition::in($column, array_values(array_unique($values)))],
        );

        return $this->connection->fetchAll($this->grammar->compileSelect($spec));
    }

    public function runAggregate(Criteria $criteria, string $function, string $column): mixed
    {
        $spec = $criteria->toSpec();
        $compiled = $this->grammar->compileAggregate($spec, $function, $column);

        $rows = $this->fetchMaybeCached($spec->table, $compiled, $criteria->cacheTtl());

        return $rows[0]['aggregate'] ?? null;
    }

    public function runUpdate(Criteria $criteria, array $values): int
    {
        $spec = $criteria->toSpec();   // includes the soft-delete scope
        $metadata = MetadataRegistry::for($criteria->modelClass());

        $values = $this->castValues($metadata, $values);
        if ($metadata->hasTimestamps() && $metadata->updatedAtColumn !== null) {
            $values[$metadata->updatedAtColumn] = $this->clock->now()->format(DateTimeCaster::FORMAT);
        }

        $affected = $this->connection->execute(
            $this->grammar->compileUpdateWhere($spec->table, $values, $spec->conditions),
        );
        $this->invalidateTable($spec->table);

        return $affected;
    }

    public function runDelete(Criteria $criteria): int
    {
        $spec = $criteria->toSpec();

        $affected = $this->connection->execute($this->grammar->compileDeleteWhere($spec->table, $spec->conditions));
        $this->invalidateTable($spec->table);

        return $affected;
    }

    /**
     * Apply column casters to user-supplied write values (e.g. enum -> scalar,
     * array -> json, DateTime -> string) so they bind correctly.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function castValues(ModelMetadata $metadata, array $values): array
    {
        foreach ($values as $column => $value) {
            $caster = $metadata->caster($column);
            if ($caster !== null && $value !== null) {
                $values[$column] = $caster->toDatabase($value);
            }
        }

        return $values;
    }

    /**
     * Fetch rows, going through the query cache when a TTL was requested and a
     * cache backend is configured.
     *
     * @return list<array<string, mixed>>
     */
    private function fetchMaybeCached(string $table, CompiledQuery $compiled, ?int $ttl): array
    {
        if ($this->queryCache === null || $ttl === null) {
            return $this->connection->fetchAll($compiled);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->queryCache->remember(
            $table,
            $compiled,
            $ttl,
            fn (): array => $this->connection->fetchAll($compiled),
        );

        return $rows;
    }

    // ---- NativeQueryRunner ---------------------------------------------

    public function runNativeFetch(NativeQuery $query): array
    {
        $rows = $this->fetchNativeMaybeCached($query);

        if ($query->returnType() === ReturnType::AsModel) {
            /** @var class-string<Model> $modelClass */
            $modelClass = $query->modelClass();

            return $this->hydrator->hydrateAll($rows, $modelClass);
        }

        return $rows;
    }

    public function runNativeFetchSets(NativeQuery $query): array
    {
        return $this->connection->fetchAllSets(new CompiledQuery($query->sql(), $query->params()));
    }

    public function runNativeScalar(NativeQuery $query): mixed
    {
        $rows = $this->fetchNativeMaybeCached($query);
        if ($rows === []) {
            return null;
        }

        $first = $rows[0];

        return $first === [] ? null : reset($first);
    }

    public function runNativeExecute(NativeQuery $query): int
    {
        return $this->connection->execute(new CompiledQuery($query->sql(), $query->params()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchNativeMaybeCached(NativeQuery $query): array
    {
        $compiled = new CompiledQuery($query->sql(), $query->params());
        $ttl = $query->cacheTtl();

        if ($this->queryCache === null || $ttl === null) {
            return $this->connection->fetchAll($compiled);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->queryCache->rememberTagged(
            $query->cacheTables(),
            $compiled,
            $ttl,
            fn (): array => $this->connection->fetchAll($compiled),
        );

        return $rows;
    }
}
