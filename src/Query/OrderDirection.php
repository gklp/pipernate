<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Exception\PipernateException;

enum OrderDirection: string
{
    case Asc = 'ASC';
    case Desc = 'DESC';

    /**
     * Coerce a user-supplied direction (enum or case-insensitive string) into a
     * safe enum value. Anything unrecognized is rejected, so the direction can
     * never carry injected SQL.
     */
    public static function coerce(self|string $direction): self
    {
        if ($direction instanceof self) {
            return $direction;
        }

        return match (strtoupper($direction)) {
            'ASC' => self::Asc,
            'DESC' => self::Desc,
            default => throw new PipernateException(
                sprintf('Invalid order direction "%s"; expected ASC or DESC.', $direction),
            ),
        };
    }
}
