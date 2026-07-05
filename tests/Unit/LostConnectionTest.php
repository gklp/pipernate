<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PDOException;
use PHPUnit\Framework\TestCase;
use Pipernate\Connection\Connection;

final class LostConnectionTest extends TestCase
{
    /**
     * @dataProvider lostConnectionMessages
     */
    public function testDetectsLostConnections(string $message): void
    {
        self::assertTrue(Connection::isLostConnection(new PDOException($message)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lostConnectionMessages(): iterable
    {
        yield 'mysql gone away' => ['SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'];
        yield 'mysql lost connection' => ['SQLSTATE[HY000] [2013] Lost connection to MySQL server during query'];
        yield 'pg closed unexpectedly' => ['SQLSTATE[HY000]: General error: 7 server closed the connection unexpectedly'];
        yield 'pg no connection' => ['SQLSTATE[HY000]: General error: 7 no connection to the server'];
        yield 'pg terminating' => ['SQLSTATE[57P01]: Admin shutdown: 7 FATAL: terminating connection due to administrator command'];
        yield 'broken pipe' => ['SQLSTATE[HY000]: General error: 2006 Broken pipe'];
    }

    /**
     * @dataProvider ordinaryErrorMessages
     */
    public function testDoesNotFlagOrdinaryErrors(string $message): void
    {
        self::assertFalse(Connection::isLostConnection(new PDOException($message)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryErrorMessages(): iterable
    {
        yield 'syntax error' => ["SQLSTATE[42000]: Syntax error or access violation: 1064 You have an error in your SQL syntax"];
        yield 'unknown table' => ["SQLSTATE[42S02]: Base table or view not found: 1146 Table 'shop.nope' doesn't exist"];
        yield 'duplicate key' => ["SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'a' for key 'users.email'"];
        yield 'deadlock' => ['SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock'];
    }
}
