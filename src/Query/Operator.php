<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Exception\InvalidOperatorException;

/**
 * A whitelisted SQL comparison operator. Being an enum, it can't carry injected
 * SQL and gives IDE autocompletion; strings are accepted too and validated via
 * {@see coerce()}.
 */
enum Operator: string
{
    case Eq = '=';
    case NotEq = '!=';
    case Lt = '<';
    case Lte = '<=';
    case Gt = '>';
    case Gte = '>=';

    /**
     * Resolve an enum case or a raw operator string into an Operator. Unknown
     * strings throw — there is no silent default.
     */
    public static function coerce(self|string $operator): self
    {
        if ($operator instanceof self) {
            return $operator;
        }

        return match (trim($operator)) {
            '=', '==' => self::Eq,
            '!=', '<>' => self::NotEq,
            '<' => self::Lt,
            '<=' => self::Lte,
            '>' => self::Gt,
            '>=' => self::Gte,
            default => throw InvalidOperatorException::forOperator($operator),
        };
    }
}
