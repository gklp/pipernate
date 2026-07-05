<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use Pipernate\Tests\Fixtures\User;

/**
 * Core end-to-end coverage: CRUD, query caching against real memcached, and the
 * native-query escape hatch. Complex SQL lives in {@see ComplexQueryE2ETest} and
 * stored procedures in {@see StoredProcedureE2ETest}.
 */
#[Group('e2e')]
final class MysqlMemcachedE2ETest extends E2ETestCase
{
    public function testFullCrudCycle(): void
    {
        $gokalp = $this->makeUser('Gokalp', 'active', 34, true);
        self::assertGreaterThan(0, $gokalp->id);

        $this->makeUser('Mikail', 'active', 33, true);
        $this->makeUser('Zero', 'active', 0, false);

        // Read via fluent chain.
        $active = $this->orm->query(User::class)
            ->where('status', 'active')
            ->whereGte('age', 18)
            ->orderBy('age', 'DESC')
            ->list();
        self::assertSame(['Gokalp', 'Mikail'], array_map(fn (User $u) => $u->name, $active));

        // age=0 survived the round trip (legacy empty() bug regression guard).
        $zero = $this->orm->query(User::class)->where('name', 'Zero')->single();
        self::assertSame(0, $zero->age);

        // Update.
        $gokalp->status = 'retired';
        self::assertSame(1, $this->orm->update($gokalp));
        self::assertSame('retired', $this->orm->query(User::class)->where('id', $gokalp->id)->single()->status);

        // Delete.
        self::assertSame(1, $this->orm->delete($zero));
        self::assertSame(2, $this->orm->query(User::class)->count());
    }

    public function testCachingAgainstRealMemcached(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);

        $count = fn () => $this->orm->query(User::class)->where('status', 'active')->cache(300)->count();

        self::assertSame(1, $count());
        self::assertSame(1, $count()); // served from memcached

        // A write bumps the table version, invalidating the cached count.
        $this->makeUser('Mikail', 'active', 33, true);
        self::assertSame(2, $count());
    }

    public function testNativeQueryAgainstRealMysql(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);
        $this->makeUser('Ada', 'inactive', 19, false);

        // Hydrated native read.
        $active = $this->orm->sql('SELECT * FROM users WHERE status = ? ORDER BY age DESC', ['active'])
            ->asModel(User::class)
            ->list();
        self::assertSame(['Gokalp'], array_map(fn (User $u) => $u->name, $active));

        // Scalar.
        self::assertSame(2, (int) $this->orm->sql('SELECT COUNT(*) FROM users')->scalar());

        // Cached native read + manual invalidation.
        $count = fn () => (int) $this->orm->sql('SELECT COUNT(*) AS c FROM users', [])
            ->cache(300, 'users')->scalar();
        self::assertSame(2, $count());
        $this->orm->sql('DELETE FROM users WHERE name = ?', ['Ada'])->run();
        self::assertSame(2, $count(), 'still cached');
        $this->orm->invalidate('users');
        self::assertSame(1, $count());
    }
}
