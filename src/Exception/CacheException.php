<?php

declare(strict_types=1);

namespace Pipernate\Exception;

/**
 * Thrown by cache backends on protocol/IO/serialization errors.
 *
 * The MemcachedCache adapter catches this internally and degrades to a cache
 * miss, so a dead cache never breaks a query. FileCache surfaces it for genuine
 * filesystem failures.
 */
final class CacheException extends PipernateException
{
}
