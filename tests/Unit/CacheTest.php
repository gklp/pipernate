<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Cache\ArrayCache;
use Pipernate\Cache\CacheInterface;
use Pipernate\Cache\FileCache;
use Pipernate\Tests\Fixtures\TestClock;

final class CacheTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pipernate-cache-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->cacheDir)) {
            foreach (glob($this->cacheDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->cacheDir);
        }
    }

    /**
     * @return iterable<string, array{callable(TestClock): CacheInterface}>
     */
    public static function backends(): iterable
    {
        yield 'array' => [fn (TestClock $c) => new ArrayCache($c)];
        yield 'file' => [function (TestClock $c) {
            $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pipernate-cache-' . bin2hex(random_bytes(6));

            return new FileCache($dir, $c);
        }];
    }

    /**
     * @dataProvider backends
     * @param callable(TestClock): CacheInterface $factory
     */
    public function testSetGetHasDelete(callable $factory): void
    {
        $cache = $factory(new TestClock());

        self::assertNull($cache->get('missing'));
        self::assertFalse($cache->has('missing'));
        self::assertSame('default', $cache->get('missing', 'default'));

        $cache->set('k', ['a' => 1]);
        self::assertTrue($cache->has('k'));
        self::assertSame(['a' => 1], $cache->get('k'));

        $cache->delete('k');
        self::assertFalse($cache->has('k'));
    }

    /**
     * @dataProvider backends
     * @param callable(TestClock): CacheInterface $factory
     */
    public function testCachedNullIsDistinctFromMiss(callable $factory): void
    {
        $cache = $factory(new TestClock());
        $cache->set('k', null);

        self::assertTrue($cache->has('k'));
        self::assertNull($cache->get('k', 'default'));
    }

    /**
     * @dataProvider backends
     * @param callable(TestClock): CacheInterface $factory
     */
    public function testTtlExpiry(callable $factory): void
    {
        $clock = new TestClock();
        $cache = $factory($clock);

        $cache->set('k', 'v', 300);
        self::assertSame('v', $cache->get('k'));

        $clock->advance(299);
        self::assertSame('v', $cache->get('k'));

        $clock->advance(2); // now 301s elapsed
        self::assertNull($cache->get('k'));
    }

    public function testFileCachePersistsAcrossInstances(): void
    {
        $clock = new TestClock();
        (new FileCache($this->cacheDir, $clock))->set('k', 'persisted', 300);

        // A fresh instance (simulating another process) sees the value.
        $second = new FileCache($this->cacheDir, $clock);
        self::assertSame('persisted', $second->get('k'));
    }
}
