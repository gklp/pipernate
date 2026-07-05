<?php

declare(strict_types=1);

namespace Pipernate\Sql\Grammar;

use Pipernate\Exception\InvalidIdentifierException;
use Pipernate\Exception\PipernateException;
use Pipernate\Query\Condition;
use Pipernate\Query\ConditionGroup;
use Pipernate\Query\QuerySpec;
use Pipernate\Sql\CompiledQuery;

/**
 * Compiles query specifications into parameterized SQL. Subclasses differ only
 * in how identifiers are quoted and in LIMIT syntax.
 *
 * Successor to the legacy SqlProcessor + command/clause/helper tree and its
 * String builder — collapsed into one cohesive, injection-safe compiler.
 */
abstract class Grammar
{
    private const IDENTIFIER_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /** Select the grammar matching a PDO driver name ("mysql", "pgsql", "sqlite"). */
    public static function forDriver(string $driver): self
    {
        return match ($driver) {
            'mysql' => new MysqlGrammar(),
            'pgsql' => new PostgresGrammar(),
            'sqlite' => new SqliteGrammar(),
            default => throw new PipernateException(sprintf('Unsupported driver "%s".', $driver)),
        };
    }

    /**
     * Whether INSERT yields the generated id as a returned row (Postgres
     * RETURNING) instead of via lastInsertId(). Drivers that use lastInsertId
     * leave this false.
     */
    public function insertReturnsId(): bool
    {
        return false;
    }

    /**
     * How many bound parameters a single statement may safely carry — used by
     * saveAll() to chunk large batches. MySQL/Postgres allow 65535; keep a margin.
     */
    public function maxBindParameters(): int
    {
        return 60000;
    }

    /** Wrap an already-validated identifier in the driver's quote characters. */
    abstract protected function wrap(string $identifier): string;

    /**
     * Compile the LIMIT clause; both bounds are appended to $params as ints.
     *
     * @param list<mixed> $params
     * @param-out list<mixed> $params
     */
    abstract protected function compileLimit(int $offset, int $count, array &$params): string;

    /**
     * Validate then quote an identifier. Identifiers can't be bound as
     * parameters, so this regex gate is the injection guard for column/table
     * names.
     */
    final public function quoteIdentifier(string $identifier): string
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw InvalidIdentifierException::forIdentifier($identifier);
        }

        return $this->wrap($identifier);
    }

    public function compileSelect(QuerySpec $spec): CompiledQuery
    {
        $params = [];
        $sql = 'SELECT ' . $this->compileProjection($spec)
            . ' FROM ' . $this->quoteIdentifier($spec->table)
            . $this->compileWhere($spec->conditions, $params)
            . $this->compileOrder($spec->orders)
            . $this->compileLimitClause($spec, $params);

        return new CompiledQuery($sql, $params);
    }

    /**
     * Compile an aggregate SELECT (COUNT/SUM/MAX/MIN) reusing the spec's WHERE.
     * The result column is aliased "aggregate".
     */
    public function compileAggregate(QuerySpec $spec, string $function, string $column): CompiledQuery
    {
        $function = strtoupper($function);
        // COUNT(*) is the only aggregate that accepts the "*" wildcard; the
        // terminal methods enforce a real column for SUM/MAX/MIN.
        $inner = $column === '*' ? '*' : $this->quoteIdentifier($column);

        $params = [];
        $sql = 'SELECT ' . $function . '(' . $inner . ') AS ' . $this->wrap('aggregate')
            . ' FROM ' . $this->quoteIdentifier($spec->table)
            . $this->compileWhere($spec->conditions, $params);

        return new CompiledQuery($sql, $params);
    }

    /**
     * @param array<string, mixed> $values    column => value (already extracted from the model)
     * @param ?string              $returning primary-key column to return (Postgres); ignored
     *                                          by drivers that use lastInsertId()
     */
    public function compileInsert(string $table, array $values, ?string $returning = null): CompiledQuery
    {
        $columns = array_keys($values);
        $quoted = array_map(fn (string $c): string => $this->quoteIdentifier($c), $columns);
        $placeholders = array_fill(0, count($columns), '?');

        $sql = 'INSERT INTO ' . $this->quoteIdentifier($table)
            . ' (' . implode(', ', $quoted) . ')'
            . ' VALUES (' . implode(', ', $placeholders) . ')'
            . $this->compileReturning($returning);

        return new CompiledQuery($sql, array_values($values));
    }

    /** Hook for the RETURNING clause; empty except in Postgres. */
    protected function compileReturning(?string $column): string
    {
        return '';
    }

    /**
     * @param array<string, mixed> $values column => value (excludes the primary key)
     */
    public function compileUpdate(string $table, array $values, string $pkColumn, mixed $pkValue): CompiledQuery
    {
        $assignments = [];
        $params = [];
        foreach ($values as $column => $value) {
            $assignments[] = $this->quoteIdentifier($column) . ' = ?';
            $params[] = $value;
        }
        $params[] = $pkValue;

        $sql = 'UPDATE ' . $this->quoteIdentifier($table)
            . ' SET ' . implode(', ', $assignments)
            . ' WHERE ' . $this->quoteIdentifier($pkColumn) . ' = ?';

        return new CompiledQuery($sql, $params);
    }

    public function compileDelete(string $table, string $pkColumn, mixed $pkValue): CompiledQuery
    {
        $sql = 'DELETE FROM ' . $this->quoteIdentifier($table)
            . ' WHERE ' . $this->quoteIdentifier($pkColumn) . ' = ?';

        return new CompiledQuery($sql, [$pkValue]);
    }

    /**
     * INSERT that updates the existing row on a key conflict ("upsert").
     *
     * Base implementation emits the SQL-standard-ish ON CONFLICT form shared by
     * PostgreSQL and SQLite; MySQL overrides with ON DUPLICATE KEY UPDATE.
     *
     * @param array<string, mixed> $values          column => value
     * @param list<string>         $conflictColumns the conflict target (unique key columns)
     * @param list<string>         $updateColumns   columns to overwrite on conflict
     */
    public function compileUpsert(string $table, array $values, array $conflictColumns, array $updateColumns): CompiledQuery
    {
        $insert = $this->compileInsert($table, $values);

        $target = implode(', ', array_map(fn (string $c): string => $this->quoteIdentifier($c), $conflictColumns));
        $sets = array_map(
            fn (string $c): string => $this->quoteIdentifier($c) . ' = excluded.' . $this->quoteIdentifier($c),
            $updateColumns,
        );

        $sql = $insert->sql
            . ' ON CONFLICT (' . $target . ') DO '
            . ($sets === [] ? 'NOTHING' : 'UPDATE SET ' . implode(', ', $sets));

        return new CompiledQuery($sql, $insert->params);
    }

    /**
     * Multi-row INSERT: INSERT INTO t (c…) VALUES (?…),(?…). Every row must supply
     * a value for each of $columns, in order.
     *
     * @param list<string>       $columns
     * @param list<list<mixed>>  $rows
     */
    public function compileBulkInsert(string $table, array $columns, array $rows): CompiledQuery
    {
        $quoted = array_map(fn (string $c): string => $this->quoteIdentifier($c), $columns);
        $tuple = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        $params = [];
        foreach ($rows as $row) {
            foreach ($row as $value) {
                $params[] = $value;
            }
        }

        $sql = 'INSERT INTO ' . $this->quoteIdentifier($table)
            . ' (' . implode(', ', $quoted) . ')'
            . ' VALUES ' . implode(', ', array_fill(0, count($rows), $tuple));

        return new CompiledQuery($sql, $params);
    }

    /**
     * Criteria-based UPDATE: UPDATE t SET … WHERE <conditions>.
     *
     * @param array<string, mixed>           $values
     * @param list<Condition|ConditionGroup> $conditions
     */
    public function compileUpdateWhere(string $table, array $values, array $conditions): CompiledQuery
    {
        $assignments = [];
        $params = [];
        foreach ($values as $column => $value) {
            $assignments[] = $this->quoteIdentifier($column) . ' = ?';
            $params[] = $value;
        }

        $sql = 'UPDATE ' . $this->quoteIdentifier($table)
            . ' SET ' . implode(', ', $assignments)
            . $this->compileWhere($conditions, $params);

        return new CompiledQuery($sql, $params);
    }

    /**
     * Criteria-based DELETE: DELETE FROM t WHERE <conditions>.
     *
     * @param list<Condition|ConditionGroup> $conditions
     */
    public function compileDeleteWhere(string $table, array $conditions): CompiledQuery
    {
        $params = [];
        $sql = 'DELETE FROM ' . $this->quoteIdentifier($table) . $this->compileWhere($conditions, $params);

        return new CompiledQuery($sql, $params);
    }

    private function compileProjection(QuerySpec $spec): string
    {
        $prefix = $spec->distinct ? 'DISTINCT ' : '';

        if ($spec->fields === []) {
            return $prefix . '*';
        }

        $columns = array_map(fn (string $c): string => $this->quoteIdentifier($c), $spec->fields);

        return $prefix . implode(', ', $columns);
    }

    /**
     * @param list<Condition|ConditionGroup> $conditions
     * @param list<mixed>                     $params
     */
    private function compileWhere(array $conditions, array &$params): string
    {
        if ($conditions === []) {
            return '';
        }

        // Top-level predicates are ANDed; groups introduce parentheses and OR.
        return ' WHERE ' . $this->compileNodes($conditions, ConditionGroup::AND, $params);
    }

    /**
     * @param list<Condition|ConditionGroup> $nodes
     * @param 'AND'|'OR'                      $combinator
     * @param list<mixed>                     $params
     */
    private function compileNodes(array $nodes, string $combinator, array &$params): string
    {
        $parts = [];
        foreach ($nodes as $node) {
            $parts[] = $node instanceof ConditionGroup
                ? '(' . $this->compileNodes($node->children, $node->combinator, $params) . ')'
                : $this->compileCondition($node, $params);
        }

        return implode(' ' . $combinator . ' ', $parts);
    }

    /**
     * @param list<mixed> $params
     */
    private function compileCondition(Condition $condition, array &$params): string
    {
        $column = $this->quoteIdentifier($condition->column);

        switch ($condition->kind) {
            case Condition::KIND_NULL:
                return $column . ' IS NULL';

            case Condition::KIND_NOT_NULL:
                return $column . ' IS NOT NULL';

            case Condition::KIND_IN:
            case Condition::KIND_NOT_IN:
                $negated = $condition->kind === Condition::KIND_NOT_IN;
                if ($condition->values === []) {
                    // IN () / NOT IN () are invalid SQL; match nothing / everything.
                    return $negated ? '1 = 1' : '1 = 0';
                }
                $placeholders = array_fill(0, count($condition->values), '?');
                foreach ($condition->values as $value) {
                    $params[] = $value;
                }

                return $column . ($negated ? ' NOT IN (' : ' IN (') . implode(', ', $placeholders) . ')';

            case Condition::KIND_LIKE:
                $params[] = $condition->values[0];

                return $column . ' LIKE ?';

            case Condition::KIND_NOT_LIKE:
                $params[] = $condition->values[0];

                return $column . ' NOT LIKE ?';

            case Condition::KIND_BETWEEN:
                $params[] = $condition->values[0];
                $params[] = $condition->values[1];

                return $column . ' BETWEEN ? AND ?';

            case Condition::KIND_NOT_BETWEEN:
                $params[] = $condition->values[0];
                $params[] = $condition->values[1];

                return $column . ' NOT BETWEEN ? AND ?';

            case Condition::KIND_COMPARISON:
            default:
                $params[] = $condition->values[0];

                return $column . ' ' . $condition->operator . ' ?';
        }
    }

    /**
     * @param list<array{column: string, direction: \Pipernate\Query\OrderDirection}> $orders
     */
    private function compileOrder(array $orders): string
    {
        if ($orders === []) {
            return '';
        }

        $parts = [];
        foreach ($orders as $order) {
            $parts[] = $this->quoteIdentifier($order['column']) . ' ' . $order['direction']->value;
        }

        return ' ORDER BY ' . implode(', ', $parts);
    }

    /**
     * @param list<mixed> $params
     */
    private function compileLimitClause(QuerySpec $spec, array &$params): string
    {
        if ($spec->limitCount === null) {
            return '';
        }

        return ' ' . $this->compileLimit($spec->limitOffset ?? 0, $spec->limitCount, $params);
    }
}
