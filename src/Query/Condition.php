<?php

declare(strict_types=1);

namespace Pipernate\Query;

/**
 * One WHERE predicate. Conditions are always combined with AND (matching the
 * legacy behavior). The column is an identifier (quoted by the grammar); every
 * value is emitted as a bound parameter, never interpolated.
 */
final readonly class Condition
{
    public const KIND_COMPARISON = 'comparison';
    public const KIND_NULL = 'null';
    public const KIND_NOT_NULL = 'not_null';
    public const KIND_IN = 'in';
    public const KIND_NOT_IN = 'not_in';
    public const KIND_LIKE = 'like';
    public const KIND_NOT_LIKE = 'not_like';
    public const KIND_BETWEEN = 'between';
    public const KIND_NOT_BETWEEN = 'not_between';

    /**
     * @param list<mixed> $values operator operands (empty for NULL kind)
     */
    private function __construct(
        public string $kind,
        public string $column,
        public string $operator,
        public array $values,
    ) {
    }

    public static function comparison(string $column, string $operator, mixed $value): self
    {
        return new self(self::KIND_COMPARISON, $column, $operator, [$value]);
    }

    public static function null(string $column): self
    {
        return new self(self::KIND_NULL, $column, 'IS NULL', []);
    }

    public static function notNull(string $column): self
    {
        return new self(self::KIND_NOT_NULL, $column, 'IS NOT NULL', []);
    }

    /**
     * @param array<mixed> $values any array shape; values are re-indexed
     */
    public static function in(string $column, array $values): self
    {
        return new self(self::KIND_IN, $column, 'IN', array_values($values));
    }

    /**
     * @param array<mixed> $values any array shape; values are re-indexed
     */
    public static function notIn(string $column, array $values): self
    {
        return new self(self::KIND_NOT_IN, $column, 'NOT IN', array_values($values));
    }

    public static function like(string $column, string $pattern): self
    {
        return new self(self::KIND_LIKE, $column, 'LIKE', [$pattern]);
    }

    public static function notLike(string $column, string $pattern): self
    {
        return new self(self::KIND_NOT_LIKE, $column, 'NOT LIKE', [$pattern]);
    }

    public static function between(string $column, mixed $min, mixed $max): self
    {
        return new self(self::KIND_BETWEEN, $column, 'BETWEEN', [$min, $max]);
    }

    public static function notBetween(string $column, mixed $min, mixed $max): self
    {
        return new self(self::KIND_NOT_BETWEEN, $column, 'NOT BETWEEN', [$min, $max]);
    }
}
