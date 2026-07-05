<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;

final class ConfigTest extends TestCase
{
    public function testMysqlFactoryBuildsDsnAndExposesDriver(): void
    {
        $config = Config::mysql('db.local', 'shop', 'app', 'secret', 3307);

        self::assertSame(
            'mysql:host=db.local;port=3307;dbname=shop;charset=utf8mb4',
            $config->dsn,
        );
        self::assertSame('app', $config->username);
        self::assertSame('secret', $config->password);
        self::assertSame('mysql', $config->driver());
    }

    public function testSqliteFactoryDefaultsToMemory(): void
    {
        $config = Config::sqlite();

        self::assertSame('sqlite::memory:', $config->dsn);
        self::assertSame('sqlite', $config->driver());
        self::assertNull($config->username);
    }

    public function testMariadbUsesTheMysqlDriverAndDsn(): void
    {
        $config = Config::mariadb('db.local', 'shop', 'app', 'secret', 3308);

        // MariaDB rides on pdo_mysql, so the DSN scheme is "mysql".
        self::assertSame('mysql:host=db.local;port=3308;dbname=shop;charset=utf8mb4', $config->dsn);
        self::assertSame('mysql', $config->driver());
    }

    public function testPostgresFactoryBuildsPgsqlDsn(): void
    {
        $config = Config::postgres('db.local', 'shop', 'app', 'secret', 5433);

        self::assertSame('pgsql:host=db.local;port=5433;dbname=shop', $config->dsn);
        self::assertSame('pgsql', $config->driver());
        self::assertSame('app', $config->username);
    }

    public function testWithMaxBindParametersReturnsNewConfigKeepingEverythingElse(): void
    {
        $base = Config::mysql('db.local', 'shop', 'app', 'secret');
        self::assertNull($base->maxBindParameters);   // default: driver decides

        $tuned = $base->withMaxBindParameters(20000);

        self::assertNotSame($base, $tuned);           // immutable — new instance
        self::assertSame(20000, $tuned->maxBindParameters);
        self::assertNull($base->maxBindParameters);   // original untouched
        self::assertSame($base->dsn, $tuned->dsn);
        self::assertSame($base->username, $tuned->username);
        self::assertSame($base->password, $tuned->password);
    }

    public function testInvalidMaxBindParametersThrows(): void
    {
        $this->expectException(\Pipernate\Exception\PipernateException::class);
        Config::sqlite()->withMaxBindParameters(0);
    }
}
