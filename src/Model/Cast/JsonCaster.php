<?php

declare(strict_types=1);

namespace Pipernate\Model\Cast;

/**
 * Casts a JSON column to/from a PHP array (or scalar/object graph).
 */
final class JsonCaster implements Caster
{
    public function toDatabase(mixed $value): mixed
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    public function fromDatabase(mixed $value): mixed
    {
        if (is_string($value)) {
            return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        }

        return $value;
    }
}
