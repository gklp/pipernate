<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Exception\InvalidIdentifierException;
use Pipernate\Query\Condition;
use Pipernate\Query\OrderDirection;
use Pipernate\Query\QuerySpec;
use Pipernate\Sql\Grammar\Grammar;
use Pipernate\Sql\Grammar\PostgresGrammar;

final class PostgresGrammarTest extends TestCase
{
    public function testForDriverReturnsPostgresGrammar(): void
    {
        self::assertInstanceOf(PostgresGrammar::class, Grammar::forDriver('pgsql'));
    }

    public function testSelectUsesDoubleQuotesAndLimitOffset(): void
    {
        $spec = new QuerySpec(
            table: 'users',
            conditions: [Condition::comparison('status', '=', 'active')],
            orders: [['column' => 'age', 'direction' => OrderDirection::Desc]],
            limitOffset: 20,
            limitCount: 10,
        );

        $compiled = (new PostgresGrammar())->compileSelect($spec);

        self::assertSame(
            'SELECT * FROM "users" WHERE "status" = ? ORDER BY "age" DESC LIMIT ? OFFSET ?',
            $compiled->sql,
        );
        self::assertSame(['active', 10, 20], $compiled->params);
    }

    public function testInsertAppendsReturningWhenPkGiven(): void
    {
        $grammar = new PostgresGrammar();

        self::assertTrue($grammar->insertReturnsId());

        $compiled = $grammar->compileInsert('users', ['name' => 'Gokalp', 'age' => 0], 'id');

        self::assertSame(
            'INSERT INTO "users" ("name", "age") VALUES (?, ?) RETURNING "id"',
            $compiled->sql,
        );
        self::assertSame(['Gokalp', 0], $compiled->params);
    }

    public function testInsertWithoutReturningColumnOmitsClause(): void
    {
        $compiled = (new PostgresGrammar())->compileInsert('users', ['name' => 'Ada']);

        self::assertSame('INSERT INTO "users" ("name") VALUES (?)', $compiled->sql);
    }

    public function testAggregateAliasIsDoubleQuoted(): void
    {
        $compiled = (new PostgresGrammar())->compileAggregate(new QuerySpec('users'), 'count', '*');

        self::assertSame('SELECT COUNT(*) AS "aggregate" FROM "users"', $compiled->sql);
    }

    public function testIdentifierInjectionStillRejected(): void
    {
        $this->expectException(InvalidIdentifierException::class);
        (new PostgresGrammar())->compileSelect(new QuerySpec('users"; DROP TABLE users;--'));
    }

    public function testMysqlAndSqliteDoNotReturnId(): void
    {
        self::assertFalse(Grammar::forDriver('mysql')->insertReturnsId());
        self::assertFalse(Grammar::forDriver('sqlite')->insertReturnsId());
    }
}
