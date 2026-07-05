<?php

declare(strict_types=1);

namespace Pipernate\Query;

/**
 * An immutable snapshot of a SELECT to be compiled. {@see Criteria} builds one of
 * these and hands it to a grammar, keeping the grammar free of any coupling to
 * the fluent builder or to execution.
 */
final readonly class QuerySpec
{
    /**
     * @param list<Condition|ConditionGroup>             $conditions ANDed WHERE predicates (groups add OR/parens)
     * @param list<array{column: string, direction: OrderDirection}> $orders
     * @param list<string>                               $fields projection columns (empty = all columns)
     */
    public function __construct(
        public string $table,
        public array $conditions = [],
        public array $orders = [],
        public ?int $limitOffset = null,
        public ?int $limitCount = null,
        public bool $distinct = false,
        public array $fields = [],
    ) {
    }
}
