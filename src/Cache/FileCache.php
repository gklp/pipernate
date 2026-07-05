<?php

declare(strict_types=1);

namespace Pipernate\Cache;

use Pipernate\Exception\CacheException;

/**
 * Filesystem cache: one file per key, contents = serialize([expiresAt, value]).
 * A no-extension fallback when memcached isn't available.
 *
 * Writes go through a temp file + rename() for atomicity (works on Windows too).
 */
final class FileCache implements CacheInterface
{
    private readonly string $directory;

    public function __construct(string $directory, private readonly ?ClockInterface $clock = null)
    {
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new CacheException(sprintf('Cache directory "%s" could not be created.', $directory));
        }
        $this->directory = rtrim($directory, '/\\');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $path = $this->pathFor($key);
        if (!is_file($path)) {
            return $default;
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            return $default;
        }

        $entry = @unserialize($raw, ['allowed_classes' => true]);
        if (!is_array($entry) || !array_key_exists(0, $entry) || !array_key_exists(1, $entry)) {
            @unlink($path);

            return $default;
        }

        $expiresAt = is_int($entry[0]) ? $entry[0] : null;
        $value = $entry[1];
        if ($expiresAt !== null && $expiresAt <= $this->now()) {
            @unlink($path);

            return $default;
        }

        return $value;
    }

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $expiresAt = $ttl !== null && $ttl > 0 ? $this->now() + $ttl : null;
        $raw = serialize([$expiresAt, $value]);

        $path = $this->pathFor($key);
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $raw, LOCK_EX) === false) {
            throw new CacheException(sprintf('Failed to write cache file for key "%s".', $key));
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new CacheException(sprintf('Failed to commit cache file for key "%s".', $key));
        }

        return true;
    }

    public function delete(string $key): bool
    {
        $path = $this->pathFor($key);
        if (is_file($path)) {
            @unlink($path);
        }

        return true;
    }

    public function clear(): bool
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*.cache') ?: [] as $file) {
            @unlink($file);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }

    private function pathFor(string $key): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . sha1($key) . '.cache';
    }

    private function now(): int
    {
        return $this->clock?->now() ?? time();
    }
}
