<?php

declare(strict_types=1);

namespace Pipernate\Cache;

use Pipernate\Exception\CacheException;

/**
 * A tiny memcached client speaking the classic ASCII text protocol over a raw
 * socket. Deliberately dependency-free: no ext-memcached / ext-memcache, which
 * are painful to install on Windows.
 *
 * Supports the handful of commands the cache layer needs: get, set, delete,
 * flush_all. The connection is opened lazily on first command.
 *
 * @see https://github.com/memcached/memcached/blob/master/doc/protocol.txt
 */
final class MemcachedClient
{
    private const MAX_KEY_LENGTH = 250;

    /** @var resource|null */
    private $socket = null;

    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 11211,
        private readonly float $connectTimeout = 1.0,
        private readonly float $ioTimeout = 1.0,
    ) {
    }

    /**
     * Fetch a key. Returns [flags, payload] on hit, or null on miss.
     *
     * @return array{int, string}|null
     */
    public function get(string $key): ?array
    {
        $this->assertKey($key);
        $this->send('get ' . $key . "\r\n");

        $line = $this->readLine();
        if ($line === 'END') {
            return null;
        }
        // VALUE <key> <flags> <bytes>
        if (!str_starts_with($line, 'VALUE ')) {
            throw new CacheException('Unexpected memcached response: ' . $line);
        }
        $parts = explode(' ', $line);
        $flags = (int) ($parts[2] ?? 0);
        $bytes = (int) ($parts[3] ?? 0);

        $payload = $this->readBytes($bytes);
        $this->readLine(); // trailing CRLF after the data block
        $end = $this->readLine();
        if ($end !== 'END') {
            throw new CacheException('Malformed memcached VALUE block; expected END, got: ' . $end);
        }

        return [$flags, $payload];
    }

    public function set(string $key, string $payload, int $flags, int $ttl): bool
    {
        $this->assertKey($key);
        $bytes = strlen($payload);
        $this->send("set {$key} {$flags} {$ttl} {$bytes}\r\n{$payload}\r\n");

        return $this->readLine() === 'STORED';
    }

    public function delete(string $key): bool
    {
        $this->assertKey($key);
        $this->send('delete ' . $key . "\r\n");
        $response = $this->readLine();

        return $response === 'DELETED' || $response === 'NOT_FOUND';
    }

    public function flushAll(): bool
    {
        $this->send("flush_all\r\n");

        return $this->readLine() === 'OK';
    }

    public function close(): void
    {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
        $this->socket = null;
    }

    /**
     * @return resource
     */
    private function connection()
    {
        if (is_resource($this->socket)) {
            return $this->socket;
        }

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            sprintf('tcp://%s:%d', $this->host, $this->port),
            $errno,
            $errstr,
            $this->connectTimeout,
        );
        if ($socket === false) {
            throw new CacheException(sprintf(
                'Could not connect to memcached at %s:%d (%d %s).',
                $this->host,
                $this->port,
                $errno,
                $errstr,
            ));
        }

        $seconds = (int) $this->ioTimeout;
        $micros = (int) (($this->ioTimeout - $seconds) * 1_000_000);
        stream_set_timeout($socket, $seconds, $micros);

        return $this->socket = $socket;
    }

    private function send(string $command): void
    {
        $socket = $this->connection();
        $written = @fwrite($socket, $command);
        if ($written === false || $written < strlen($command)) {
            throw new CacheException('Failed to write to memcached socket.');
        }
    }

    private function readLine(): string
    {
        $socket = $this->connection();
        $line = @fgets($socket);
        if ($line === false) {
            $this->assertNotTimedOut($socket);
            throw new CacheException('Failed to read from memcached socket.');
        }

        return rtrim($line, "\r\n");
    }

    private function readBytes(int $length): string
    {
        $socket = $this->connection();
        $buffer = '';
        while (true) {
            $remaining = $length - strlen($buffer);
            if ($remaining <= 0) {
                break;
            }
            $chunk = @fread($socket, $remaining);
            if ($chunk === false || $chunk === '') {
                $this->assertNotTimedOut($socket);
                throw new CacheException('Failed to read payload from memcached socket.');
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * @param resource $socket
     */
    private function assertNotTimedOut($socket): void
    {
        $info = stream_get_meta_data($socket);
        if ($info['timed_out'] === true) {
            throw new CacheException('memcached socket timed out.');
        }
    }

    private function assertKey(string $key): void
    {
        if ($key === '' || strlen($key) > self::MAX_KEY_LENGTH || preg_match('/[\x00-\x20\x7f]/', $key) === 1) {
            throw new CacheException(sprintf('Invalid memcached key: %s', var_export($key, true)));
        }
    }
}
