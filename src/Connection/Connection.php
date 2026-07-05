<?php

declare(strict_types=1);

namespace Pipernate\Connection;

use PDO;
use PDOException;
use PDOStatement;
use Pipernate\Config;
use Pipernate\Exception\ConnectionException;
use Pipernate\Exception\QueryException;
use Pipernate\Exception\TransactionException;
use Pipernate\Sql\CompiledQuery;

/**
 * Lazy PDO wrapper. Connects on first use, forces exception error mode and real
 * (non-emulated) prepared statements, and translates PDOExceptions into typed
 * Pipernate exceptions.
 *
 */
final class Connection
{
    private ?PDO $pdo = null;

    /** @var (callable(string, list<mixed>): void)|null */
    private $queryLogger = null;

    /** Nesting depth: 0 = no transaction, 1 = real transaction, >1 = savepoints. */
    private int $transactionDepth = 0;

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Optional observability hook, replacing the legacy debug echo/var_dump calls.
     * The callback receives (sql, params) for every executed statement.
     *
     * @param callable(string, list<mixed>): void $logger
     */
    public function setQueryLogger(callable $logger): void
    {
        $this->queryLogger = $logger;
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = $this->connect();
        }

        return $this->pdo;
    }

    public function driver(): string
    {
        return $this->config->driver();
    }

    /**
     * Run a SELECT and return all rows as associative arrays.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchAll(CompiledQuery $query): array
    {
        $statement = $this->run($query);
        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        // Free the cursor so the connection is ready for the next statement. This
        // matters for stored-procedure CALLs, which leave a trailing status packet
        // that would otherwise trigger "commands out of sync" on the next query.
        $statement->closeCursor();

        return $rows;
    }

    /**
     * Run a statement that yields several result sets (e.g. a stored procedure
     * with multiple SELECTs) and return each NON-EMPTY set's rows, in order.
     *
     * Empty sets are dropped on purpose: a MySQL CALL appends a trailing empty
     * "status" rowset that reports a stale column count, and PDO offers no
     * reliable way to tell it apart from a genuinely empty SELECT. Filtering to
     * non-empty sets gives a predictable contract — the result sets that carry
     * data. (For raw rowsets, drop to connection()->pdo() directly.)
     *
     * @return list<list<array<string, mixed>>>
     */
    public function fetchAllSets(CompiledQuery $query): array
    {
        $statement = $this->run($query);

        $sets = [];
        do {
            /** @var list<array<string, mixed>> $rows */
            $rows = $statement->columnCount() > 0 ? $statement->fetchAll() : [];
            if ($rows !== []) {
                $sets[] = $rows;
            }

            try {
                $hasMore = $statement->nextRowset();
            } catch (PDOException) {
                // Some drivers (e.g. SQLite) don't implement nextRowset at all —
                // there simply is only ever one result set.
                $hasMore = false;
            }
        } while ($hasMore);

        $statement->closeCursor();

        return $sets;
    }

    /**
     * Run an INSERT/UPDATE/DELETE and return the affected row count.
     */
    public function execute(CompiledQuery $query): int
    {
        $statement = $this->run($query);
        $affected = $statement->rowCount();
        $statement->closeCursor();

        return $affected;
    }

    public function lastInsertId(): string
    {
        $id = $this->pdo()->lastInsertId();

        return $id === false ? '0' : $id;
    }

    public function hasActiveTransaction(): bool
    {
        return $this->transactionDepth > 0;
    }

    /**
     * Begin a transaction, or open a nested savepoint if one is already active.
     */
    public function beginTransaction(): void
    {
        if ($this->transactionDepth === 0) {
            $this->pdo()->beginTransaction();
        } else {
            $this->pdo()->exec('SAVEPOINT ' . $this->savepointName($this->transactionDepth));
        }
        $this->transactionDepth++;
    }

    /**
     * Commit the current level: release the innermost savepoint, or commit the
     * real transaction when the outermost level closes.
     */
    public function commit(): void
    {
        if ($this->transactionDepth === 0) {
            throw TransactionException::notActive('commit');
        }

        $this->transactionDepth--;
        if ($this->transactionDepth === 0) {
            $this->pdo()->commit();
        } else {
            $this->pdo()->exec('RELEASE SAVEPOINT ' . $this->savepointName($this->transactionDepth));
        }
    }

    /**
     * Roll back the current level: undo to the innermost savepoint, or roll back
     * the whole transaction at the outermost level.
     *
     * If the server connection was lost mid-transaction, the server has already
     * discarded the transaction — treat the rollback as done and reset local
     * state instead of failing on the dead handle.
     */
    public function rollBack(): void
    {
        if ($this->transactionDepth === 0) {
            throw TransactionException::notActive('roll back');
        }

        $this->transactionDepth--;

        try {
            if ($this->transactionDepth === 0) {
                $this->pdo()->rollBack();
            } else {
                $this->pdo()->exec('ROLLBACK TO SAVEPOINT ' . $this->savepointName($this->transactionDepth));
            }
        } catch (PDOException $e) {
            if (self::isLostConnection($e)) {
                $this->transactionDepth = 0;   // server already rolled everything back
                $this->pdo = null;

                return;
            }

            throw $e;
        }
    }

    private function savepointName(int $depth): string
    {
        return 'pipernate_sp' . $depth;
    }

    private function run(CompiledQuery $query): PDOStatement
    {
        if ($this->queryLogger !== null) {
            ($this->queryLogger)($query->sql, $query->params);
        }

        try {
            return $this->prepareAndExecute($query);
        } catch (PDOException $e) {
            // A dropped server connection (idle timeout, restart, killed session)
            // is recovered transparently by reconnecting and retrying ONCE — but
            // never inside a transaction, where a silent retry would lose the
            // already-executed statements.
            if ($this->transactionDepth === 0 && self::isLostConnection($e)) {
                $this->pdo = null; // force a fresh connection

                try {
                    return $this->prepareAndExecute($query);
                } catch (PDOException $retryError) {
                    throw QueryException::fromDriver($query->sql, $query->params, $retryError);
                }
            }

            throw QueryException::fromDriver($query->sql, $query->params, $e);
        }
    }

    private function prepareAndExecute(CompiledQuery $query): PDOStatement
    {
        $statement = $this->pdo()->prepare($query->sql);
        $statement->execute($this->normalizeParams($query->params));

        return $statement;
    }

    /**
     * Whether the exception indicates the server connection was lost (as opposed
     * to a SQL error). PDO exposes no dedicated signal, so this matches the known
     * driver messages — the same approach Doctrine uses.
     *
     * @internal public for unit testing
     */
    public static function isLostConnection(PDOException $e): bool
    {
        $message = $e->getMessage();

        foreach ([
            'server has gone away',              // MySQL 2006
            'Lost connection',                    // MySQL 2013
            'no connection to the server',        // Postgres
            'server closed the connection unexpectedly', // Postgres 57P01
            'terminating connection',             // Postgres admin shutdown
            'Broken pipe',
            'Connection reset by peer',
            'Packets out of order',               // MySQL stale handle
        ] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize bound values for portable binding. With emulation off, PDO binds
     * everything as a string, turning PHP false into '' — which strict drivers
     * reject. Booleans are cast to the driver's spelling: 't'/'f' for Postgres,
     * 0/1 elsewhere.
     *
     * @param list<mixed> $params
     * @return list<mixed>
     */
    private function normalizeParams(array $params): array
    {
        $isPostgres = $this->config->driver() === 'pgsql';

        return array_map(
            static function (mixed $value) use ($isPostgres): mixed {
                if (is_bool($value)) {
                    return $isPostgres ? ($value ? 't' : 'f') : (int) $value;
                }
                // Ergonomics for WHERE values: where('status', Status::Active), where('d', $dt).
                if ($value instanceof \BackedEnum) {
                    return $value->value;
                }
                if ($value instanceof \DateTimeInterface) {
                    return $value->format(\Pipernate\Model\Cast\DateTimeCaster::FORMAT);
                }

                return $value;
            },
            $params,
        );
    }

    private function connect(): PDO
    {
        $options = $this->config->pdoOptions + [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        // Real prepared statements are a MySQL-specific concern; the flag isn't
        // meaningful for pgsql/sqlite (and pgsql can reject it).
        if ($this->config->driver() === 'mysql') {
            $options[PDO::ATTR_EMULATE_PREPARES] = false;
        }

        try {
            return new PDO(
                $this->config->dsn,
                $this->config->username,
                $this->config->password,
                $options,
            );
        } catch (PDOException $e) {
            throw ConnectionException::fromDsn($this->config->dsn, $e);
        }
    }
}
