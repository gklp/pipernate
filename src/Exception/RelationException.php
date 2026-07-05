<?php

declare(strict_types=1);

namespace Pipernate\Exception;

/**
 * Thrown for relation problems: an unknown relation name, or a lazy access on a
 * model that has no loader (i.e. wasn't produced by the ORM).
 */
final class RelationException extends PipernateException
{
    public static function unknown(string $class, string $name): self
    {
        return new self(sprintf('Model "%s" has no relation "%s".', $class, $name));
    }

    public static function notLoadable(string $class, string $name): self
    {
        return new self(sprintf(
            'Relation "%s" on "%s" is not loaded and cannot be lazy-loaded: this model '
            . 'was not produced by the ORM. Load it eagerly with ->with(\'%s\').',
            $name,
            $class,
            $name,
        ));
    }
}
