<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Cache\ArrayCache;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\TestClock;
use Pipernate\Tests\Fixtures\User;

final class QueryCacheTest extends TestCase
{
    private Pipernate $orm;
    private ArrayCache $cache;
    private TestClock $clock;
    private int $queries = 0;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->clock = new TestClock();
        $this->cache = new ArrayCache($this->clock);
        $this->orm = new Pipernate(Config::sqlite(':memory:'), $this->cache);
        $this->orm->connection()->setQueryLogger(function (): void {
            $this->queries++;
        });
        $this->orm->execute(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT,
                age INTEGER, active INTEGER, nickname TEXT NULL
            )',
        );
        $this->makeUser('Gokalp', 'active');
    }

    private function makeUser(string $name, string $status): void
    {
        $u = new User();
        $u->name = $name;
        $u->status = $status;
        $u->age = 30;
        $u->active = true;
        $u->nickname = null;
        $this->orm->save($u);
    }

    public function testSecondCachedCallHitsCacheNotDatabase(): void
    {
        $q = fn () => $this->orm->query(User::class)->where('status', 'active')->cache(300)->list();

        $this->queries = 0;
        $first = $q();
        self::assertCount(1, $first);
        self::assertSame(1, $this->queries, 'first call hits DB');

        $second = $q();
        self::assertCount(1, $second);
        self::assertSame(1, $this->queries, 'second call served from cache');
    }

    public function testWithoutCacheCallEveryQueryHitsDatabase(): void
    {
        $this->queries = 0;
        $this->orm->query(User::class)->where('status', 'active')->list();
        $this->orm->query(User::class)->where('status', 'active')->list();

        self::assertSame(2, $this->queries);
    }

    public function testWriteInvalidatesCachedQuery(): void
    {
        $count = fn () => $this->orm->query(User::class)->where('status', 'active')->cache(300)->count();

        self::assertSame(1, $count());
        self::assertSame(1, $count()); // cached

        $this->makeUser('Mikail', 'active'); // save() bumps the table version

        self::assertSame(2, $count(), 'cache invalidated after insert');
    }

    public function testTtlExpiryRefetches(): void
    {
        $q = fn () => $this->orm->query(User::class)->cache(300)->count();

        self::assertSame(1, $q());

        // Insert via raw execute() (does NOT bump the version) to prove staleness
        // is bounded by TTL, then advance past the TTL.
        $this->orm->execute("INSERT INTO users (name, status, age, active) VALUES ('Raw', 'active', 1, 1)");

        self::assertSame(1, $q(), 'still cached, raw write did not invalidate');

        $this->clock->advance(301);
        self::assertSame(2, $q(), 'refetched after TTL expiry');
    }
}
