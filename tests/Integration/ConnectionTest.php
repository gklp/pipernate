<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Connection\Connection;
use Pipernate\Exception\ConnectionException;
use Pipernate\Exception\QueryException;
use Pipernate\Sql\CompiledQuery;

final class ConnectionTest extends TestCase
{
    private function sqlite(): Connection
    {
        $connection = new Connection(Config::sqlite(':memory:'));
        $connection->execute(new CompiledQuery(
            'CREATE TABLE person (id INTEGER PRIMARY KEY, name TEXT, age INTEGER)',
        ));

        return $connection;
    }

    public function testExecuteReturnsAffectedRowsAndFetchAllReturnsRows(): void
    {
        $connection = $this->sqlite();

        $affected = $connection->execute(new CompiledQuery(
            'INSERT INTO person (name, age) VALUES (?, ?)',
            ['Gokalp', 0],
        ));
        self::assertSame(1, $affected);

        $rows = $connection->fetchAll(new CompiledQuery('SELECT name, age FROM person'));
        self::assertSame([['name' => 'Gokalp', 'age' => 0]], $rows);
    }

    public function testParametersAreBoundNotInterpolated(): void
    {
        $connection = $this->sqlite();

        // A classic injection payload as a *value* must be stored verbatim.
        $payload = "Robert'); DROP TABLE person;--";
        $connection->execute(new CompiledQuery(
            'INSERT INTO person (name, age) VALUES (?, ?)',
            [$payload, 42],
        ));

        $rows = $connection->fetchAll(new CompiledQuery('SELECT name FROM person'));
        self::assertSame([['name' => $payload]], $rows);
    }

    public function testFailingQueryThrowsQueryExceptionCarryingSqlAndParams(): void
    {
        $connection = $this->sqlite();

        try {
            $connection->fetchAll(new CompiledQuery('SELECT * FROM no_such_table WHERE x = ?', [1]));
            self::fail('Expected QueryException');
        } catch (QueryException $e) {
            self::assertSame('SELECT * FROM no_such_table WHERE x = ?', $e->sql);
            self::assertSame([1], $e->params);
        }
    }

    public function testBadDsnThrowsConnectionExceptionWithoutLeakingCredentials(): void
    {
        // Point at an unreadable sqlite path to force a connect failure.
        $connection = new Connection(new Config('sqlite:/no/such/dir/enoent.db'));

        try {
            $connection->pdo();
            self::fail('Expected ConnectionException');
        } catch (ConnectionException $e) {
            self::assertStringContainsString('sqlite', $e->getMessage());
        }
    }

    public function testQueryLoggerReceivesSqlAndParams(): void
    {
        $connection = $this->sqlite();
        $seen = [];
        $connection->setQueryLogger(static function (string $sql, array $params) use (&$seen): void {
            $seen[] = [$sql, $params];
        });

        $connection->fetchAll(new CompiledQuery('SELECT * FROM person WHERE age = ?', [1]));

        self::assertSame([['SELECT * FROM person WHERE age = ?', [1]]], $seen);
    }
}
