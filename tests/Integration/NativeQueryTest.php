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

final class NativeQueryTest extends TestCase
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
        foreach ([['Gokalp', 'active', 34], ['Mikail', 'active', 33], ['Ada', 'inactive', 19]] as [$n, $s, $a]) {
            $u = new User();
            $u->name = $n;
            $u->status = $s;
            $u->age = $a;
            $u->active = true;
            $u->nickname = null;
            $this->orm->save($u);
        }
    }

    public function testFetchAsArrayByDefault(): void
    {
        $rows = $this->orm->sql('SELECT name, age FROM users WHERE age > ? ORDER BY age', [30])->list();

        self::assertSame(
            [['name' => 'Mikail', 'age' => 33], ['name' => 'Gokalp', 'age' => 34]],
            $rows,
        );
    }

    public function testNamedParameters(): void
    {
        // Named placeholders (:name) work alongside positional ? — params are an
        // associative array passed straight through to PDO.
        $rows = $this->orm->sql(
            'SELECT name FROM users WHERE age >= :min AND status = :st ORDER BY name',
            ['min' => 30, 'st' => 'active'],
        )->list();
        self::assertSame(['Gokalp', 'Mikail'], array_map(fn (array $r) => $r['name'], $rows));

        // Also on scalar/hydrated reads and writes.
        $count = (int) $this->orm->sql('SELECT COUNT(*) FROM users WHERE age < :max', ['max' => 34])->scalar();
        self::assertSame(2, $count);

        $affected = $this->orm->sql('UPDATE users SET status = :new WHERE name = :name', ['new' => 'vip', 'name' => 'Ada'])->run();
        self::assertSame(1, $affected);
    }

    public function testFetchHydratedAsModel(): void
    {
        $users = $this->orm->sql('SELECT * FROM users WHERE status = ? ORDER BY age DESC', ['active'])
            ->asModel(User::class)
            ->list();

        self::assertContainsOnlyInstancesOf(User::class, $users);
        self::assertSame(['Gokalp', 'Mikail'], array_map(fn (User $u) => $u->name, $users));
        self::assertSame(34, $users[0]->age); // coerced to int by the hydrator
    }

    public function testSingleReturnsFirstRowOrNull(): void
    {
        $row = $this->orm->sql('SELECT name FROM users WHERE name = ?', ['Ada'])->single();
        self::assertSame(['name' => 'Ada'], $row);

        $none = $this->orm->sql('SELECT name FROM users WHERE name = ?', ['Nobody'])->single();
        self::assertNull($none);
    }

    public function testListSetsReturnsEachResultSet(): void
    {
        // SQLite yields a single result set per statement; the multi-set path is
        // exercised end-to-end against MySQL stored procedures in the e2e suite.
        $sets = $this->orm->sql('SELECT name FROM users ORDER BY name')->listSets();

        self::assertCount(1, $sets);
        self::assertSame(['Ada', 'Gokalp', 'Mikail'], array_map(fn (array $r) => $r['name'], $sets[0]));
    }

    public function testQueryStillWorksAfterAFetch(): void
    {
        // closeCursor() must leave the connection ready for the next statement.
        $this->orm->sql('SELECT * FROM users')->list();
        self::assertSame(3, $this->orm->query(User::class)->count());
    }

    public function testScalar(): void
    {
        $count = $this->orm->sql('SELECT COUNT(*) FROM users WHERE status = ?', ['active'])->scalar();
        self::assertSame(2, (int) $count);

        $max = $this->orm->sql('SELECT MAX(age) FROM users')->scalar();
        self::assertSame(34, (int) $max);

        $empty = $this->orm->sql('SELECT name FROM users WHERE 1 = 0')->scalar();
        self::assertNull($empty);
    }

    public function testRunExecutesWriteAndReturnsAffectedRows(): void
    {
        $affected = $this->orm->sql('UPDATE users SET status = ? WHERE age < ?', ['minor', 20])->run();
        self::assertSame(1, $affected);

        $ada = $this->orm->sql('SELECT status FROM users WHERE name = ?', ['Ada'])->scalar();
        self::assertSame('minor', $ada);
    }

    public function testCachedNativeReadHitsCacheNotDatabase(): void
    {
        $q = fn () => $this->orm->sql('SELECT COUNT(*) AS c FROM users', [])->cache(300, 'users')->scalar();

        $this->queries = 0;
        self::assertSame(3, (int) $q());
        self::assertSame(1, $this->queries);

        self::assertSame(3, (int) $q());
        self::assertSame(1, $this->queries, 'second call served from cache');
    }

    public function testManualInvalidateDropsTaggedNativeCache(): void
    {
        $q = fn () => (int) $this->orm->sql('SELECT COUNT(*) AS c FROM users', [])->cache(300, 'users')->scalar();

        self::assertSame(3, $q());

        // Native write does not auto-invalidate...
        $this->orm->sql("INSERT INTO users (name, status, age, active) VALUES ('Zoe', 'active', 22, 1)")->run();
        self::assertSame(3, $q(), 'still cached until invalidated');

        // ...until we say so.
        $this->orm->invalidate('users');
        self::assertSame(4, $q());
    }

    public function testOrmSaveAlsoInvalidatesNativeCacheTaggedWithSameTable(): void
    {
        // Native cache tagged with 'users' shares the version key that save() bumps.
        $q = fn () => (int) $this->orm->sql('SELECT COUNT(*) AS c FROM users', [])->cache(300, 'users')->scalar();
        self::assertSame(3, $q());

        $u = new User();
        $u->name = 'Newbie';
        $u->status = 'active';
        $u->age = 25;
        $u->active = true;
        $u->nickname = null;
        $this->orm->save($u); // bumps users version -> native cache invalidated too

        self::assertSame(4, $q());
    }
}
