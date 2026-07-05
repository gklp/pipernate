<?php

declare(strict_types=1);

namespace Pipernate\Exception;

/**
 * Thrown when a comparison operator isn't one of the supported set. Replaces the
 * old silent fallback to "=", which quietly turned a typo into a wrong query.
 */
final class InvalidOperatorException extends PipernateException
{
    public static function forOperator(string $operator): self
    {
        return new self(sprintf(
            'Unsupported comparison operator %s. Use one of: = != <> < <= > >= (or an Operator enum case).',
            var_export($operator, true),
        ));
    }
}
