<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use Pipernate\Exception\QueryException;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\User;
use RuntimeException;

/**
 * Auto-reconnect against real MySQL: the server-side session is KILLed from a
 * second connection, then the first connection must transparently recover —
 * except inside a transaction, where retrying would silently lose work.
 */
#[Group('e2e')]
final class ReconnectE2ETest extends E2ETestCase
{
    private function killSession(Pipernate $victim): void
    {
        $id = (int) $victim->sql('SELECT CONNECTION_ID()')->scalar();

        // KILL from a completely separate connection.
        $killer = new Pipernate($this->makeConfig());
        try {
            $killer->execute("KILL {$id}");
        } catch (QueryException) {
            // MySQL may report "Unknown thread id" style noise if timing races; ignore.
        }
    }

    public function testQueryAfterKilledConnectionReconnects(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);

        self::assertSame(1, $this->orm->query(User::class)->count());   // connection warm

        $this->killSession($this->orm);

        // Next query hits the dead session -> lost-connection -> one retry succeeds.
        self::assertSame(1, $this->orm->query(User::class)->count());
    }

    public function testNoRetryInsideTransaction(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);

        try {
            $this->orm->transaction(function (Pipernate $orm): void {
                $orm->query(User::class)->count();     // open the tx, warm it
                $this->killSession($orm);
                $orm->query(User::class)->count();     // must FAIL, not silently retry
                throw new RuntimeException('unreachable');
            });
            self::fail('Expected QueryException from inside the transaction');
        } catch (QueryException) {
            // Expected: the lost connection surfaced instead of a silent retry,
            // and transaction() cleaned up the (force-reset) transaction state.
            self::assertFalse($this->orm->connection()->hasActiveTransaction());
        }
    }
}
