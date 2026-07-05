<?php

declare(strict_types=1);

namespace Pipernate\Generator;

use Pipernate\Connection\Connection;
use Pipernate\Exception\PipernateException;
use Pipernate\Sql\CompiledQuery;
use Pipernate\Sql\Grammar\Grammar;

/**
 * Generates typed model classes from a live database schema. Works on every
 * supported driver, each through its native introspection:
 *
 *  - MySQL / MariaDB: information_schema (COLUMN_KEY for the primary key)
 *  - PostgreSQL:      information_schema + key_column_usage (public schema)
 *  - SQLite:          sqlite_master + PRAGMA table_info
 *
 * The DB-facing counterpart to the pure {@see ModelClassPrinter}.
 */
final class ModelGenerator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelClassPrinter $printer = new ModelClassPrinter(),
    ) {
    }

    /**
     * The base-table names in the schema. $database is only meaningful for
     * MySQL/MariaDB; PostgreSQL and SQLite introspect the connected database.
     *
     * @return list<string>
     */
    public function tables(string $database = ''): array
    {
        $rows = match ($this->connection->driver()) {
            'pgsql' => $this->connection->fetchAll(new CompiledQuery(
                "SELECT table_name AS name FROM information_schema.tables
                 WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY table_name",
            )),
            'sqlite' => $this->connection->fetchAll(new CompiledQuery(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name",
            )),
            default => $this->connection->fetchAll(new CompiledQuery(
                'SELECT TABLE_NAME AS name FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME',
                [$database, 'BASE TABLE'],
            )),
        };

        return array_map(static fn (array $r): string => self::str($r['name'] ?? null), $rows);
    }

    /**
     * Generate one model class source for a table.
     */
    public function generate(string $database, string $table, string $namespace): string
    {
        $columns = match ($this->connection->driver()) {
            'pgsql' => $this->columnsFromPostgres($table),
            'sqlite' => $this->columnsFromSqlite($table),
            default => $this->columnsFromMysql($database, $table),
        };

        if ($columns === []) {
            throw new PipernateException(sprintf('Table "%s" not found.', $table));
        }

        return $this->printer->render($table, $this->classNameFor($table), $namespace, $columns);
    }

    /**
     * @return list<array{name: string, type: string, primary: bool}>
     */
    private function columnsFromMysql(string $database, string $table): array
    {
        $rows = $this->connection->fetchAll(new CompiledQuery(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS data_type, COLUMN_TYPE AS column_type,
                    IS_NULLABLE AS nullable, COLUMN_KEY AS col_key
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
             ORDER BY ORDINAL_POSITION',
            [$database, $table],
        ));

        $columns = [];
        foreach ($rows as $row) {
            $columns[] = [
                'name' => self::str($row['name'] ?? null),
                'type' => $this->phpType(
                    self::str($row['data_type'] ?? null),
                    self::str($row['column_type'] ?? null),
                    strtoupper(self::str($row['nullable'] ?? null)) === 'YES',
                ),
                'primary' => strtoupper(self::str($row['col_key'] ?? null)) === 'PRI',
            ];
        }

        return $columns;
    }

    /**
     * @return list<array{name: string, type: string, primary: bool}>
     */
    private function columnsFromPostgres(string $table): array
    {
        $rows = $this->connection->fetchAll(new CompiledQuery(
            "SELECT c.column_name AS name, c.data_type AS data_type, c.is_nullable AS nullable,
                    CASE WHEN k.column_name IS NOT NULL THEN 1 ELSE 0 END AS pk
             FROM information_schema.columns c
             LEFT JOIN information_schema.table_constraints t
               ON t.table_schema = c.table_schema AND t.table_name = c.table_name
              AND t.constraint_type = 'PRIMARY KEY'
             LEFT JOIN information_schema.key_column_usage k
               ON k.constraint_name = t.constraint_name AND k.table_schema = c.table_schema
              AND k.table_name = c.table_name AND k.column_name = c.column_name
             WHERE c.table_schema = 'public' AND c.table_name = ?
             ORDER BY c.ordinal_position",
            [$table],
        ));

        $columns = [];
        foreach ($rows as $row) {
            $columns[] = [
                'name' => self::str($row['name'] ?? null),
                'type' => $this->phpType(
                    self::str($row['data_type'] ?? null),
                    '',
                    strtoupper(self::str($row['nullable'] ?? null)) === 'YES',
                ),
                'primary' => self::flag($row['pk'] ?? null),
            ];
        }

        return $columns;
    }

    /**
     * @return list<array{name: string, type: string, primary: bool}>
     */
    private function columnsFromSqlite(string $table): array
    {
        // PRAGMA doesn't accept bound parameters; the identifier is validated and
        // quoted by the grammar (same injection guard as everywhere else).
        $quoted = Grammar::forDriver('sqlite')->quoteIdentifier($table);
        $rows = $this->connection->fetchAll(new CompiledQuery('PRAGMA table_info(' . $quoted . ')'));

        $columns = [];
        foreach ($rows as $row) {
            $primary = self::flag($row['pk'] ?? null);
            // PRAGMA reports INTEGER PRIMARY KEY columns as notnull=0, but a
            // primary key can never actually be NULL — force non-nullable.
            $nullable = !$primary && !self::flag($row['notnull'] ?? null);

            $columns[] = [
                'name' => self::str($row['name'] ?? null),
                'type' => $this->phpType(self::str($row['type'] ?? null), '', $nullable),
                'primary' => $primary,
            ];
        }

        return $columns;
    }

    /** Column values from introspection are strings; anything else becomes ''. */
    private static function str(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** Truthy 0/1-style flags, whether the driver returns them as int or string. */
    private static function flag(mixed $value): bool
    {
        return is_numeric($value) && (int) $value > 0;
    }

    private function phpType(string $dataType, string $columnType, bool $nullable): string
    {
        // tinyint(1) is MySQL's conventional boolean.
        if (strtolower($columnType) === 'tinyint(1)') {
            $base = 'bool';
        } else {
            // Normalize: lowercase and strip any "(size)" suffix (SQLite declared
            // types like VARCHAR(100) carry it in the type string).
            $t = strtolower(trim($dataType));
            $t = trim(preg_replace('/\(.*$/', '', $t) ?? $t);

            $base = match ($t) {
                'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint',
                'int2', 'int4', 'int8', 'serial', 'bigserial', 'year' => 'int',
                'decimal', 'dec', 'numeric', 'float', 'double', 'real', 'double precision' => 'float',
                'boolean', 'bool' => 'bool',
                default => 'string',
            };
        }

        return $nullable ? '?' . $base : $base;
    }

    private function classNameFor(string $table): string
    {
        $parts = preg_split('/[_\s]+/', $table) ?: [$table];

        return implode('', array_map(static fn (string $p): string => ucfirst(strtolower($p)), $parts));
    }
}
