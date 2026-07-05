<?php

declare(strict_types=1);

namespace Pipernate\Model\Cast;

use BackedEnum;

/**
 * Casts a column to/from a PHP backed enum.
 */
final class EnumCaster implements Caster
{
    /**
     * @param class-string<BackedEnum> $enumClass
     */
    public function __construct(private readonly string $enumClass)
    {
    }

    public function toDatabase(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    public function fromDatabase(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value;
        }
        if (is_int($value) || is_string($value)) {
            return ($this->enumClass)::from($value);
        }

        return $value; // not a backing value we recognize; pass through
    }
}
