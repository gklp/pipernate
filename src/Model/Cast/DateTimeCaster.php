<?php

declare(strict_types=1);

namespace Pipernate\Model\Cast;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Casts a datetime column to/from a DateTimeImmutable, using a format every
 * supported driver accepts.
 */
final class DateTimeCaster implements Caster
{
    public const FORMAT = 'Y-m-d H:i:s';

    public function toDatabase(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(self::FORMAT);
        }

        return $value; // already a string
    }

    public function fromDatabase(mixed $value): mixed
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if (is_string($value)) {
            return new DateTimeImmutable($value);
        }

        return $value; // not a datetime representation we recognize; pass through
    }
}
