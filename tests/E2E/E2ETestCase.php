<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Pipernate\Cache\MemcachedCache;
use Pipernate\Cache\MemcachedClient;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\User;
use Throwable;

/**
 * Shared setup for the end-to-end suites, which run against real MySQL +
 * memcached (docker-compose):
 *
 *   docker compose up -d
 *   vendor/bin/phpunit --group e2e
 *
 * Each test class extending this gets a fresh `users` table and skips gracefully
 * when the services aren't reachable.
 */
#[Group('e2e')]
abstract class E2ETestCase extends TestCase
{
    protected Pipernate $orm;

    /** Override to point a subclass at a different database (e.g. MariaDB). */
    protected function makeConfig(): Config
    {
        return Config::mysql(
            host: getenv('PIPERNATE_MYSQL_HOST') ?: '127.0.0.1',
            database: getenv('PIPERNATE_MYSQL_DB') ?: 'pipernate_test',
            username: getenv('PIPERNATE_MYSQL_USER') ?: 'root',
            password: getenv('PIPERNATE_MYSQL_PASS') ?: '',
            port: (int) (getenv('PIPERNATE_MYSQL_PORT') ?: 3307),
        );
    }

    protected function setUp(): void
    {
        MetadataRegistry::clear();

        $config = $this->makeConfig();

        $cache = new MemcachedCache(new MemcachedClient(
            getenv('PIPERNATE_MEMCACHED_HOST') ?: '127.0.0.1',
            (int) (getenv('PIPERNATE_MEMCACHED_PORT') ?: 11211),
        ));

        $this->orm = new Pipernate($config, $cache);

        try {
            $this->orm->execute('DROP TABLE IF EXISTS users');
            $this->orm->execute(
                'CREATE TABLE users (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    status VARCHAR(20) NOT NULL,
                    age INT NOT NULL,
                    active TINYINT(1) NOT NULL,
                    nickname VARCHAR(100) NULL
                ) ENGINE=InnoDB',
            );
        } catch (Throwable $e) {
            self::markTestSkipped('MySQL not reachable for e2e: ' . $e->getMessage());
        }

        $cache->clear();
    }

    protected function makeUser(string $name, string $status, int $age, bool $active): User
    {
        $u = new User();
        $u->name = $name;
        $u->status = $status;
        $u->age = $age;
        $u->active = $active;
        $u->nickname = null;

        return $this->orm->save($u);
    }

    /** Five users spanning the age bands used by the analytical/procedure tests. */
    protected function seedCohort(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);
        $this->makeUser('Mikail', 'active', 33, true);
        $this->makeUser('Zeynep', 'active', 28, true);
        $this->makeUser('Ada', 'inactive', 19, false);
        $this->makeUser('Zero', 'active', 0, false);
    }

    /** Run DDL the prepared-statement protocol rejects (CREATE/DROP PROCEDURE). */
    protected function pdoExec(string $sql): void
    {
        $this->orm->connection()->pdo()->exec($sql);
    }
}
