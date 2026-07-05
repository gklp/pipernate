<?php

declare(strict_types=1);

namespace Pipernate\Query;

/**
 * A parenthesized group of conditions combined with a single boolean operator.
 * Children may be leaf {@see Condition}s or nested groups, forming the WHERE tree
 * that lets `whereAny()` / `whereAll()` express OR and grouping.
 */
final readonly class ConditionGroup
{
    public const AND = 'AND';
    public const OR = 'OR';

    /**
     * @param 'AND'|'OR'                       $combinator
     * @param list<Condition|ConditionGroup>   $children
     */
    public function __construct(
        public string $combinator,
        public array $children,
    ) {
    }
}
