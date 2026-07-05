<?php

declare(strict_types=1);

/**
 * A minimal in-memory memcached stub speaking the ASCII text protocol, used to
 * test {@see \Pipernate\Cache\MemcachedClient} without a real memcached (and
 * without ext-memcached). Run as a standalone process:
 *
 *   php memcached_stub_server.php
 *
 * It binds 127.0.0.1 on an ephemeral port, prints "PORT=<n>\n" to stdout so the
 * parent can discover it, then serves connections until killed.
 *
 * Supports: get, set, delete, flush_all. Not for production — no LRU, no CAS.
 */

$server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "stub: cannot listen: {$errno} {$errstr}\n");
    exit(1);
}

$name = stream_socket_get_name($server, false);
$port = (int) substr((string) $name, (int) strrpos((string) $name, ':') + 1);
fwrite(STDOUT, "PORT={$port}\n");

/** @var array<string, array{flags: int, payload: string}> $store */
$store = [];

while (true) {
    $conn = @stream_socket_accept($server, -1);
    if ($conn === false) {
        continue;
    }

    while (!feof($conn)) {
        $line = fgets($conn);
        if ($line === false) {
            break;
        }
        $line = rtrim($line, "\r\n");
        if ($line === '') {
            continue;
        }

        $parts = explode(' ', $line);
        $command = $parts[0];

        switch ($command) {
            case 'set':
                $key = $parts[1];
                $flags = (int) $parts[2];
                $bytes = (int) $parts[4];
                $payload = readExactly($conn, $bytes);
                fgets($conn); // consume trailing CRLF
                $store[$key] = ['flags' => $flags, 'payload' => $payload];
                fwrite($conn, "STORED\r\n");
                break;

            case 'get':
                $key = $parts[1];
                if (isset($store[$key])) {
                    $entry = $store[$key];
                    $len = strlen($entry['payload']);
                    fwrite($conn, "VALUE {$key} {$entry['flags']} {$len}\r\n{$entry['payload']}\r\n");
                }
                fwrite($conn, "END\r\n");
                break;

            case 'delete':
                $key = $parts[1];
                if (isset($store[$key])) {
                    unset($store[$key]);
                    fwrite($conn, "DELETED\r\n");
                } else {
                    fwrite($conn, "NOT_FOUND\r\n");
                }
                break;

            case 'flush_all':
                $store = [];
                fwrite($conn, "OK\r\n");
                break;

            case 'quit':
                break 2;

            default:
                fwrite($conn, "ERROR\r\n");
        }
    }

    fclose($conn);
}

/**
 * @param resource $conn
 */
function readExactly($conn, int $length): string
{
    $buffer = '';
    while (strlen($buffer) < $length) {
        $chunk = fread($conn, $length - strlen($buffer));
        if ($chunk === false || $chunk === '') {
            break;
        }
        $buffer .= $chunk;
    }

    return $buffer;
}
