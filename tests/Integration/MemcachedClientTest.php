<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Cache\MemcachedClient;
use Pipernate\Exception\CacheException;
use Pipernate\Tests\Support\StubMemcachedServer;

final class MemcachedClientTest extends TestCase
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

    private function client(): MemcachedClient
    {
        return new MemcachedClient($this->server->host, $this->server->port);
    }

    public function testSetThenGetRoundTripsFlagsAndPayload(): void
    {
        $client = $this->client();

        self::assertTrue($client->set('greeting', 'merhaba', 42, 0));

        $result = $client->get('greeting');
        self::assertNotNull($result);
        self::assertSame([42, 'merhaba'], $result);
    }

    public function testGetMissReturnsNull(): void
    {
        self::assertNull($this->client()->get('absent'));
    }

    public function testPayloadWithCrlfAndBinaryIsFramedByByteCount(): void
    {
        $client = $this->client();
        $payload = "line1\r\nline2\x00\x01END\r\nmore";

        $client->set('binary', $payload, 0, 0);

        self::assertSame([0, $payload], $client->get('binary'));
    }

    public function testDelete(): void
    {
        $client = $this->client();
        $client->set('temp', 'x', 0, 0);

        self::assertTrue($client->delete('temp'));
        self::assertNull($client->get('temp'));
        self::assertTrue($client->delete('temp')); // NOT_FOUND still reported as success
    }

    public function testFlushAll(): void
    {
        $client = $this->client();
        $client->set('a', '1', 0, 0);
        $client->set('b', '2', 0, 0);

        self::assertTrue($client->flushAll());
        self::assertNull($client->get('a'));
        self::assertNull($client->get('b'));
    }

    public function testInvalidKeyIsRejected(): void
    {
        $this->expectException(CacheException::class);
        $this->client()->get('has space');
    }

    public function testConnectionRefusedThrows(): void
    {
        // Take the stub's port, then kill it so nothing is listening there.
        $deadPort = $this->server->port;
        $this->server->shutdown();

        $client = new MemcachedClient('127.0.0.1', $deadPort, 0.5, 0.5);

        $this->expectException(CacheException::class);
        $client->get('anything');
    }
}
