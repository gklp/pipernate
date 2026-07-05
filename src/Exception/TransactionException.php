<?php

declare(strict_types=1);

namespace Pipernate\Exception;

/**
 * Thrown for transaction control problems (e.g. committing/rolling back when no
 * transaction is active).
 */
final class TransactionException extends PipernateException
{
    public static function notActive(string $operation): self
    {
        return new self(sprintf('Cannot %s: no transaction is active.', $operation));
    }
}
