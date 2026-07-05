<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use Pipernate\Config;
use Pipernate\Tests\Fixtures\User;

/**
 * Proves MariaDB compatibility. MariaDB rides on pdo_mysql and shares the MySQL
 * grammar + DDL, so this reuses the base setup with only a different Config.
 */
#[Group('e2e')]
final class MariaDbE2ETest extends E2ETestCase
{
    protected function makeConfig(): Config
    {
        return Config::mariadb(
            host: getenv('PIPERNATE_MARIADB_HOST') ?: '127.0.0.1',
            database: getenv('PIPERNATE_MARIADB_DB') ?: 'pipernate_test',
            username: getenv('PIPERNATE_MARIADB_USER') ?: 'root',
            password: getenv('PIPERNATE_MARIADB_PASS') ?: '',
            port: (int) (getenv('PIPERNATE_MARIADB_PORT') ?: 3308),
        );
    }

    public function testCrudAndBooleanRoundTrip(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);
        $this->makeUser('Zero', 'active', 0, false);

        self::assertSame(2, $this->orm->query(User::class)->count());

        $zero = $this->orm->query(User::class)->where('name', 'Zero')->single();
        self::assertSame(0, $zero->age);       // legacy empty() bug guard
        self::assertFalse($zero->active);      // boolean round-trip

        $active = $this->orm->query(User::class)->where('active', true)->list();
        self::assertSame(['Gokalp'], array_map(fn (User $u) => $u->name, $active));
    }

    public function testCachingAndNativeQuery(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);

        $count = fn () => (int) $this->orm->sql('SELECT COUNT(*) FROM users')->cache(300, 'users')->scalar();
        self::assertSame(1, $count());
        $this->makeUser('Mikail', 'active', 33, true);
        self::assertSame(2, $count()); // save() invalidated the cached count
    }
}
