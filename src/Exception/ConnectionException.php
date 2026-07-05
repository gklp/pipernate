<?php

declare(strict_types=1);

namespace Pipernate\Exception;

use Throwable;

/**
 * Thrown when a database connection cannot be established or configured.
 */
final class ConnectionException extends PipernateException
{
    public static function fromDsn(string $dsn, Throwable $previous): self
    {
        // Never echo the DSN back verbatim: it may embed a password. Report the
        // driver scheme only.
        $scheme = strstr($dsn, ':', true) ?: 'unknown';

        return new self(
            sprintf('Could not connect using the "%s" driver: %s', $scheme, $previous->getMessage()),
            0,
            $previous,
        );
    }
}
