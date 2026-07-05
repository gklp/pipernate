<?php

declare(strict_types=1);

namespace Pipernate\Exception;

/**
 * Thrown for model-mapping problems: unknown model class, missing primary key,
 * or an attempt to persist an unmappable object.
 */
final class ModelException extends PipernateException
{
    public static function notAModel(string $class): self
    {
        return new self(sprintf('Class "%s" must extend %s\\Model\\Model.', $class, 'Pipernate'));
    }

    public static function classNotFound(string $class): self
    {
        return new self(sprintf('Model class "%s" does not exist.', $class));
    }

    public static function noPrimaryKey(string $class): self
    {
        return new self(sprintf(
            'Model "%s" has no primary key. Add a #[Id] attribute to a property or name one "id".',
            $class,
        ));
    }

    public static function primaryKeyNotSet(string $class, string $pk): self
    {
        return new self(sprintf(
            'Cannot update/delete "%s": primary key "%s" is not set.',
            $class,
            $pk,
        ));
    }
}
