<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Cache\MemcachedCache;
use Pipernate\Cache\MemcachedClient;
use Pipernate\Tests\Support\StubMemcachedServer;

final class MemcachedCacheTest extends TestCase
{
    private StubMemcachedServer $server;

    protected function setUp(): void
    {
        $this->server = new StubMemcachedServer();
    }

    protected function tearDown(): void
    {
        $this->server->shutdown();
    }

    private function cache(): MemcachedCache
    {
        return new MemcachedCache(new MemcachedClient($this->server->host, $this->server->port));
    }

    public function testRoundTripsStructuredValues(): void
    {
        $cache = $this->cache();
        $value = ['rows' => [['id' => 1, 'name' => 'Gokalp']], 'count' => 1];

        self::assertTrue($cache->set('k', $value));
        self::assertSame($value, $cache->get('k'));
        self::assertTrue($cache->has('k'));
    }

    public function testCachedNullIsDistinctFromMiss(): void
    {
        $cache = $this->cache();
        $cache->set('k', null);

        self::assertTrue($cache->has('k'));
        self::assertNull($cache->get('k', 'sentinel'));
        self::assertSame('sentinel', $cache->get('never-set', 'sentinel'));
    }

    public function testFalseValueRoundTrips(): void
    {
        $cache = $this->cache();
        $cache->set('flag', false);

        self::assertFalse($cache->get('flag', 'default'));
        self::assertTrue($cache->has('flag'));
    }

    public function testDeleteAndClear(): void
    {
        $cache = $this->cache();
        $cache->set('a', 1);
        $cache->set('b', 2);

        self::assertTrue($cache->delete('a'));
        self::assertNull($cache->get('a'));

        self::assertTrue($cache->clear());
        self::assertNull($cache->get('b'));
    }

    public function testDeadServerDegradesToMissInsteadOfThrowing(): void
    {
        $deadPort = $this->server->port;
        $this->server->shutdown();

        $cache = new MemcachedCache(new MemcachedClient('127.0.0.1', $deadPort, 0.3, 0.3));

        // None of these may throw; reads miss and writes report false.
        self::assertSame('fallback', $cache->get('k', 'fallback'));
        self::assertFalse($cache->set('k', 'v'));
        self::assertFalse($cache->has('k'));
        self::assertFalse($cache->delete('k'));
        self::assertFalse($cache->clear());
    }
}
