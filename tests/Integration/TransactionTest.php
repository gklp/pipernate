<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Cache\ArrayCache;
use Pipernate\Config;
use Pipernate\Exception\TransactionException;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\TestClock;
use Pipernate\Tests\Fixtures\User;
use RuntimeException;

final class TransactionTest extends TestCase
{
    private Pipernate $orm;
    private ArrayCache $cache;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->cache = new ArrayCache(new TestClock());
        $this->orm = new Pipernate(Config::sqlite(':memory:'), $this->cache);
        $this->orm->execute(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT,
                age INTEGER, active INTEGER, nickname TEXT NULL
            )',
        );
    }

    private function makeUser(string $name): User
    {
        $u = new User();
        $u->name = $name;
        $u->status = 'active';
        $u->age = 30;
        $u->active = true;
        $u->nickname = null;

        return $u;
    }

    public function testCommitPersistsAllWrites(): void
    {
        $result = $this->orm->transaction(function (Pipernate $orm): string {
            $orm->save($this->makeUser('Gokalp'));
            $orm->save($this->makeUser('Mikail'));

            return 'ok';
        });

        self::assertSame('ok', $result);
        self::assertSame(2, $this->orm->query(User::class)->count());
    }

    public function testExceptionRollsBackEverythingAndRethrows(): void
    {
        try {
            $this->orm->transaction(function (Pipernate $orm): void {
                $orm->save($this->makeUser('Gokalp'));
                throw new RuntimeException('boom');
            });
            self::fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        }

        self::assertSame(0, $this->orm->query(User::class)->count());
    }

    public function testNestedSavepointInnerRollbackKeepsOuterWork(): void
    {
        $this->orm->transaction(function (Pipernate $orm): void {
            $orm->save($this->makeUser('Outer'));

            // Inner transaction rolls back independently via a savepoint.
            try {
                $orm->transaction(function (Pipernate $orm): void {
                    $orm->save($this->makeUser('Inner'));
                    throw new RuntimeException('rollback inner');
                });
            } catch (RuntimeException) {
                // swallowed: only the inner savepoint is undone
            }
        });

        $names = array_map(fn (User $u) => $u->name, $this->orm->query(User::class)->orderBy('name')->list());
        self::assertSame(['Outer'], $names);
    }

    public function testCommitFlushesDeferredCacheInvalidation(): void
    {
        $this->orm->save($this->makeUser('Seed'));
        $count = fn () => $this->orm->query(User::class)->cache(300)->count();
        self::assertSame(1, $count()); // primes the cache

        $this->orm->transaction(function (Pipernate $orm): void {
            $orm->save($this->makeUser('Added'));
            // Still inside the transaction: cache not yet invalidated.
        });

        // After commit, the deferred invalidation has fired.
        self::assertSame(2, $count());
    }

    public function testRollbackDropsDeferredCacheInvalidation(): void
    {
        $this->orm->save($this->makeUser('Seed'));
        $count = fn () => $this->orm->query(User::class)->cache(300)->count();
        self::assertSame(1, $count()); // primes the cache

        try {
            $this->orm->transaction(function (Pipernate $orm): void {
                $orm->save($this->makeUser('Ghost'));
                throw new RuntimeException('abort');
            });
        } catch (RuntimeException) {
        }

        // Write was rolled back AND its cache bump was dropped: cached 1 still valid.
        self::assertSame(1, $count());
        // And it genuinely matches the DB.
        self::assertSame(1, $this->orm->query(User::class)->count());
    }

    public function testCommitWithoutActiveTransactionThrows(): void
    {
        $this->expectException(TransactionException::class);
        $this->orm->connection()->commit();
    }
}
