<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Exception\InvalidIdentifierException;
use Pipernate\Query\Condition;
use Pipernate\Query\ConditionGroup;
use Pipernate\Query\OrderDirection;
use Pipernate\Query\QuerySpec;
use Pipernate\Sql\Grammar\Grammar;
use Pipernate\Sql\Grammar\MysqlGrammar;
use Pipernate\Sql\Grammar\SqliteGrammar;

final class GrammarTest extends TestCase
{
    public function testSelectAllMysql(): void
    {
        $spec = new QuerySpec('users');
        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame('SELECT * FROM `users`', $compiled->sql);
        self::assertSame([], $compiled->params);
    }

    public function testSelectWithEveryClauseMysql(): void
    {
        $spec = new QuerySpec(
            table: 'users',
            conditions: [
                Condition::comparison('status', '=', 'active'),
                Condition::comparison('age', '>=', 18),
                Condition::like('name', 'gok%'),
                Condition::in('role', ['admin', 'editor']),
                Condition::null('deleted_at'),
            ],
            orders: [
                ['column' => 'created_at', 'direction' => OrderDirection::Desc],
                ['column' => 'name', 'direction' => OrderDirection::Asc],
            ],
            limitOffset: 20,
            limitCount: 10,
        );

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame(
            'SELECT * FROM `users`'
            . ' WHERE `status` = ? AND `age` >= ? AND `name` LIKE ? AND `role` IN (?, ?) AND `deleted_at` IS NULL'
            . ' ORDER BY `created_at` DESC, `name` ASC'
            . ' LIMIT ?, ?',
            $compiled->sql,
        );
        self::assertSame(['active', 18, 'gok%', 'admin', 'editor', 20, 10], $compiled->params);
    }

    public function testLimitSyntaxDiffersForSqlite(): void
    {
        $spec = new QuerySpec('users', limitOffset: 20, limitCount: 10);

        $compiled = (new SqliteGrammar())->compileSelect($spec);

        self::assertSame('SELECT * FROM "users" LIMIT ? OFFSET ?', $compiled->sql);
        self::assertSame([10, 20], $compiled->params);
    }

    public function testDistinctAndFieldsProjection(): void
    {
        $spec = new QuerySpec('users', distinct: true, fields: ['status', 'age']);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame('SELECT DISTINCT `status`, `age` FROM `users`', $compiled->sql);
    }

    public function testBetween(): void
    {
        $spec = new QuerySpec('users', conditions: [Condition::between('age', 18, 65)]);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame('SELECT * FROM `users` WHERE `age` BETWEEN ? AND ?', $compiled->sql);
        self::assertSame([18, 65], $compiled->params);
    }

    public function testNegatedConditions(): void
    {
        $spec = new QuerySpec('users', conditions: [
            Condition::notNull('nickname'),
            Condition::notIn('role', ['banned', 'guest']),
            Condition::notLike('name', 'test%'),
            Condition::notBetween('age', 13, 17),
        ]);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame(
            'SELECT * FROM `users`'
            . ' WHERE `nickname` IS NOT NULL'
            . ' AND `role` NOT IN (?, ?)'
            . ' AND `name` NOT LIKE ?'
            . ' AND `age` NOT BETWEEN ? AND ?',
            $compiled->sql,
        );
        self::assertSame(['banned', 'guest', 'test%', 13, 17], $compiled->params);
    }

    public function testEmptyNotInMatchesEverything(): void
    {
        $spec = new QuerySpec('users', conditions: [Condition::notIn('id', [])]);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame('SELECT * FROM `users` WHERE 1 = 1', $compiled->sql);
        self::assertSame([], $compiled->params);
    }

    public function testOrGroupIsParenthesized(): void
    {
        // status = ? AND (role = ? OR age >= ?)
        $spec = new QuerySpec('users', conditions: [
            Condition::comparison('status', '=', 'active'),
            new ConditionGroup(ConditionGroup::OR, [
                Condition::comparison('role', '=', 'admin'),
                Condition::comparison('age', '>=', 65),
            ]),
        ]);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame(
            'SELECT * FROM `users` WHERE `status` = ? AND (`role` = ? OR `age` >= ?)',
            $compiled->sql,
        );
        self::assertSame(['active', 'admin', 65], $compiled->params);
    }

    public function testNestedGroups(): void
    {
        // status = ? AND ((role = ? AND verified = ?) OR age >= ?)
        $spec = new QuerySpec('users', conditions: [
            Condition::comparison('status', '=', 'active'),
            new ConditionGroup(ConditionGroup::OR, [
                new ConditionGroup(ConditionGroup::AND, [
                    Condition::comparison('role', '=', 'admin'),
                    Condition::comparison('verified', '=', 1),
                ]),
                Condition::comparison('age', '>=', 65),
            ]),
        ]);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame(
            'SELECT * FROM `users` WHERE `status` = ? AND ((`role` = ? AND `verified` = ?) OR `age` >= ?)',
            $compiled->sql,
        );
        self::assertSame(['active', 'admin', 1, 65], $compiled->params);
    }

    public function testEmptyInMatchesNothing(): void
    {
        $spec = new QuerySpec('users', conditions: [Condition::in('id', [])]);

        $compiled = (new MysqlGrammar())->compileSelect($spec);

        self::assertSame('SELECT * FROM `users` WHERE 1 = 0', $compiled->sql);
        self::assertSame([], $compiled->params);
    }

    public function testAggregateCount(): void
    {
        $spec = new QuerySpec('users', conditions: [Condition::comparison('status', '=', 'active')]);

        $compiled = (new MysqlGrammar())->compileAggregate($spec, 'count', '*');

        self::assertSame('SELECT COUNT(*) AS `aggregate` FROM `users` WHERE `status` = ?', $compiled->sql);
        self::assertSame(['active'], $compiled->params);
    }

    public function testAggregateSumOnColumn(): void
    {
        $compiled = (new MysqlGrammar())->compileAggregate(new QuerySpec('orders'), 'sum', 'total');

        self::assertSame('SELECT SUM(`total`) AS `aggregate` FROM `orders`', $compiled->sql);
    }

    public function testCompileInsert(): void
    {
        $compiled = (new MysqlGrammar())->compileInsert('users', ['name' => 'Gokalp', 'age' => 0]);

        self::assertSame('INSERT INTO `users` (`name`, `age`) VALUES (?, ?)', $compiled->sql);
        self::assertSame(['Gokalp', 0], $compiled->params);
    }

    public function testCompileUpdateExcludesPkFromSetAndBindsItLast(): void
    {
        $compiled = (new MysqlGrammar())->compileUpdate('users', ['name' => 'Mike', 'age' => 40], 'id', 7);

        self::assertSame('UPDATE `users` SET `name` = ?, `age` = ? WHERE `id` = ?', $compiled->sql);
        self::assertSame(['Mike', 40, 7], $compiled->params);
    }

    public function testCompileDelete(): void
    {
        $compiled = (new MysqlGrammar())->compileDelete('users', 'id', 7);

        self::assertSame('DELETE FROM `users` WHERE `id` = ?', $compiled->sql);
        self::assertSame([7], $compiled->params);
    }

    public function testCompileBulkInsert(): void
    {
        $compiled = (new MysqlGrammar())->compileBulkInsert(
            'users',
            ['name', 'age'],
            [['Gokalp', 34], ['Mikail', 33]],
        );

        self::assertSame('INSERT INTO `users` (`name`, `age`) VALUES (?, ?), (?, ?)', $compiled->sql);
        self::assertSame(['Gokalp', 34, 'Mikail', 33], $compiled->params);
    }

    public function testCompileUpsertMysql(): void
    {
        $compiled = (new MysqlGrammar())->compileUpsert(
            'users',
            ['email' => 'a@b.c', 'name' => 'Gokalp', 'age' => 34],
            ['email'],                 // ignored by MySQL syntax
            ['name', 'age'],
        );

        self::assertSame(
            'INSERT INTO `users` (`email`, `name`, `age`) VALUES (?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `age` = VALUES(`age`)',
            $compiled->sql,
        );
        self::assertSame(['a@b.c', 'Gokalp', 34], $compiled->params);
    }

    public function testCompileUpsertSqliteAndPostgres(): void
    {
        foreach ([new SqliteGrammar(), Grammar::forDriver('pgsql')] as $grammar) {
            $compiled = $grammar->compileUpsert(
                'users',
                ['email' => 'a@b.c', 'name' => 'Gokalp'],
                ['email'],
                ['name'],
            );

            self::assertSame(
                'INSERT INTO "users" ("email", "name") VALUES (?, ?)'
                . ' ON CONFLICT ("email") DO UPDATE SET "name" = excluded."name"',
                $compiled->sql,
            );
            self::assertSame(['a@b.c', 'Gokalp'], $compiled->params);
        }
    }

    public function testCompileUpsertWithNoUpdateColumnsDoesNothingOnConflict(): void
    {
        $sqlite = (new SqliteGrammar())->compileUpsert('users', ['email' => 'a@b.c'], ['email'], []);
        self::assertStringEndsWith('ON CONFLICT ("email") DO NOTHING', $sqlite->sql);

        $mysql = (new MysqlGrammar())->compileUpsert('users', ['email' => 'a@b.c'], ['email'], []);
        self::assertStringEndsWith('ON DUPLICATE KEY UPDATE `email` = `email`', $mysql->sql);
    }

    public function testCompileUpdateWhere(): void
    {
        $compiled = (new MysqlGrammar())->compileUpdateWhere(
            'users',
            ['status' => 'minor'],
            [Condition::comparison('age', '<', 18)],
        );

        self::assertSame('UPDATE `users` SET `status` = ? WHERE `age` < ?', $compiled->sql);
        self::assertSame(['minor', 18], $compiled->params);
    }

    public function testCompileDeleteWhere(): void
    {
        $compiled = (new MysqlGrammar())->compileDeleteWhere(
            'users',
            [Condition::comparison('status', '=', 'active')],
        );

        self::assertSame('DELETE FROM `users` WHERE `status` = ?', $compiled->sql);
        self::assertSame(['active'], $compiled->params);
    }

    public function testForDriverSelectsGrammar(): void
    {
        self::assertInstanceOf(MysqlGrammar::class, Grammar::forDriver('mysql'));
        self::assertInstanceOf(SqliteGrammar::class, Grammar::forDriver('sqlite'));
    }

    /**
     * @dataProvider maliciousIdentifiers
     */
    public function testInjectionInIdentifierIsRejected(string $identifier): void
    {
        $this->expectException(InvalidIdentifierException::class);
        (new MysqlGrammar())->compileSelect(new QuerySpec($identifier));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function maliciousIdentifiers(): iterable
    {
        yield 'backtick break-out' => ['users`; DROP TABLE users;--'];
        yield 'space' => ['user table'];
        yield 'quote' => ["users'"];
        yield 'leading digit' => ['1users'];
        yield 'empty' => [''];
    }

    public function testInjectionInColumnConditionIsRejected(): void
    {
        $spec = new QuerySpec('users', conditions: [
            Condition::comparison('age = 1 OR 1=1 --', '=', 1),
        ]);

        $this->expectException(InvalidIdentifierException::class);
        (new MysqlGrammar())->compileSelect($spec);
    }
}
