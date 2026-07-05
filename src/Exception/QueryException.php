<?php

declare(strict_types=1);

namespace Pipernate\Exception;

use Throwable;

/**
 * Thrown when a query fails to execute. Carries the offending SQL and the bound
 * parameters for debugging (values are parameters, never interpolated into SQL).
 */
final class QueryException extends PipernateException
{
    /**
     * @param list<mixed> $params
     */
    public function __construct(
        string $message,
        public readonly string $sql = '',
        public readonly array $params = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * @param list<mixed> $params
     */
    public static function fromDriver(string $sql, array $params, Throwable $previous): self
    {
        return new self(
            sprintf('Query failed: %s', $previous->getMessage()),
            $sql,
            $params,
            $previous,
        );
    }
}
