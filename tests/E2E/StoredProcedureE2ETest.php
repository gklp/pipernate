<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use Pipernate\Tests\Fixtures\User;

/**
 * End-to-end coverage for MySQL stored procedures through the native-query API:
 * result-set hydration, multiple scalars, OUT parameters, and multiple result
 * sets — plus the cursor-hygiene guarantee that a query right after a CALL still
 * works.
 *
 * Procedure DDL is created via pdo()->exec() because CREATE/DROP PROCEDURE isn't
 * supported by the prepared-statement protocol; the CALLs themselves go through
 * the real ORM path.
 */
#[Group('e2e')]
final class StoredProcedureE2ETest extends E2ETestCase
{
    public function testProcedureReturningResultSetHydratesToModels(): void
    {
        $this->seedCohort();

        $this->pdoExec('DROP PROCEDURE IF EXISTS active_users');
        $this->pdoExec(
            "CREATE PROCEDURE active_users()
             BEGIN
                SELECT * FROM users WHERE status = 'active' ORDER BY age DESC;
             END",
        );

        $users = $this->orm->sql('CALL active_users()')->asModel(User::class)->list();
        self::assertSame(
            ['Gokalp', 'Mikail', 'Zeynep', 'Zero'],
            array_map(fn (User $u) => $u->name, $users),
        );

        // Regression guard: a normal query right after a CALL must still work
        // (this is exactly what the closeCursor() fix protects).
        self::assertSame(5, $this->orm->query(User::class)->count());
    }

    public function testProcedureReturningMultipleScalarsInOneRow(): void
    {
        $this->seedCohort();

        $this->pdoExec('DROP PROCEDURE IF EXISTS user_stats');
        $this->pdoExec(
            'CREATE PROCEDURE user_stats()
             BEGIN
                SELECT COUNT(*) AS total, MAX(age) AS max_age, MIN(age) AS min_age, SUM(age) AS sum_age
                FROM users;
             END',
        );

        $stats = $this->orm->sql('CALL user_stats()')->single();

        self::assertSame(5, (int) $stats['total']);
        self::assertSame(34, (int) $stats['max_age']);
        self::assertSame(0, (int) $stats['min_age']);
        self::assertSame(114, (int) $stats['sum_age']);
    }

    public function testProcedureWithOutParameters(): void
    {
        $this->seedCohort();

        $this->pdoExec('DROP PROCEDURE IF EXISTS count_status');
        $this->pdoExec(
            'CREATE PROCEDURE count_status(IN wanted VARCHAR(20), OUT cnt INT)
             BEGIN
                SELECT COUNT(*) INTO cnt FROM users WHERE status = wanted;
             END',
        );

        // OUT params are read back through a session variable — the connection is
        // reused, so @cnt persists between the CALL and the follow-up SELECT.
        $this->orm->sql('CALL count_status(?, @cnt)', ['active'])->run();
        $out = $this->orm->sql('SELECT @cnt AS cnt')->single();

        self::assertSame(4, (int) $out['cnt']);
    }

    public function testProcedureWithMultipleResultSets(): void
    {
        $this->seedCohort();

        $this->pdoExec('DROP PROCEDURE IF EXISTS split_users');
        $this->pdoExec(
            "CREATE PROCEDURE split_users()
             BEGIN
                SELECT name FROM users WHERE status = 'active' ORDER BY name;
                SELECT name FROM users WHERE status = 'inactive' ORDER BY name;
             END",
        );

        $sets = $this->orm->sql('CALL split_users()')->listSets();

        self::assertCount(2, $sets);
        self::assertSame(
            ['Gokalp', 'Mikail', 'Zero', 'Zeynep'], // ORDER BY name: 'Zer'o < 'Zey'nep
            array_map(fn (array $r) => $r['name'], $sets[0]),
        );
        self::assertSame(['Ada'], array_map(fn (array $r) => $r['name'], $sets[1]));

        // And the connection is still usable afterwards.
        self::assertSame(5, $this->orm->query(User::class)->count());
    }
}
