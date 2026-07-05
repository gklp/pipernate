<?php

declare(strict_types=1);

namespace Pipernate\Model\Cast;

use BackedEnum;
use DateTimeInterface;
use Pipernate\Exception\ModelException;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Resolves the {@see Caster} for a column: an explicit #[Cast] type string, or
 * inferred from the property's declared type (backed enums and DateTime).
 */
final class CasterFactory
{
    public static function forType(string $type): Caster
    {
        return match ($type) {
            'json' => new JsonCaster(),
            'datetime' => new DateTimeCaster(),
            default => self::enumCaster($type),
        };
    }

    /**
     * Infer a caster from the property type, or null when no cast applies.
     */
    public static function infer(ReflectionProperty $property): ?Caster
    {
        $type = $property->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $name = $type->getName();
        if (is_subclass_of($name, BackedEnum::class)) {
            return new EnumCaster($name);
        }
        if (is_a($name, DateTimeInterface::class, true)) {
            return new DateTimeCaster();
        }

        return null;
    }

    private static function enumCaster(string $type): Caster
    {
        if (is_subclass_of($type, BackedEnum::class)) {
            return new EnumCaster($type);
        }

        throw new ModelException(sprintf(
            'Unknown cast type "%s". Use "json", "datetime", or a backed-enum class-string.',
            $type,
        ));
    }
}
