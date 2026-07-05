<?php

declare(strict_types=1);

namespace Pipernate\Tests\Support;

use RuntimeException;

/**
 * Launches {@see memcached_stub_server.php} in a child PHP process and discovers
 * the ephemeral port it bound. Portable across Windows/Linux (no pcntl needed).
 */
final class StubMemcachedServer
{
    /** @var resource */
    private $process;

    /** @var array<int, resource> */
    private array $pipes = [];

    public readonly string $host;
    public readonly int $port;

    public function __construct()
    {
        $script = __DIR__ . DIRECTORY_SEPARATOR . 'memcached_stub_server.php';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open([PHP_BINARY, $script], $descriptors, $this->pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start stub memcached server.');
        }
        $this->process = $process;

        $this->host = '127.0.0.1';
        $this->port = $this->readPort();
    }

    private function readPort(): int
    {
        $line = fgets($this->pipes[1]);
        if ($line === false || !str_starts_with($line, 'PORT=')) {
            $this->shutdown();
            throw new RuntimeException('Stub server did not announce its port.');
        }

        return (int) trim(substr($line, strlen('PORT=')));
    }

    public function shutdown(): void
    {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                @fclose($pipe);
            }
        }
        if (is_resource($this->process)) {
            @proc_terminate($this->process);
            @proc_close($this->process);
        }
    }
}
