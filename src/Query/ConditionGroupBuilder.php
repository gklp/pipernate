<?php

declare(strict_types=1);

namespace Pipernate\Query;

/**
 * The builder handed to a whereAny()/whereAll() closure. It exposes the full
 * condition API (where/in/like/between/whereNull/... and nested whereAny/whereAll)
 * but nothing else — a group only holds WHERE predicates.
 */
final class ConditionGroupBuilder
{
    use BuildsConditions;

    /**
     * @return list<Condition|ConditionGroup>
     */
    public function conditions(): array
    {
        return $this->conditions;
    }
}
