<?php

declare(strict_types=1);

namespace Pipernate\Exception;

/**
 * Thrown when a table/column identifier fails validation. This is the guard that
 * keeps identifiers (which cannot be bound as parameters) free of injection.
 */
final class InvalidIdentifierException extends PipernateException
{
    public static function forIdentifier(string $identifier): self
    {
        return new self(sprintf(
            'Invalid SQL identifier %s: identifiers must match /^[A-Za-z_][A-Za-z0-9_]*$/.',
            var_export($identifier, true),
        ));
    }
}
