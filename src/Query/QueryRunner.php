<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Model\Model;

/**
 * The execution backend a {@see Criteria} delegates its terminal operations to.
 * Implemented by {@see \Pipernate\Pipernate}; abstracted so Criteria stays
 * decoupled from connection/cache concerns.
 */
interface QueryRunner
{
    /**
     * @return list<Model>|list<array<string, mixed>>
     */
    public function runSelect(Criteria $criteria): array;

    public function runAggregate(Criteria $criteria, string $function, string $column): mixed;

    /**
     * @param array<string, mixed> $values
     */
    public function runUpdate(Criteria $criteria, array $values): int;

    public function runDelete(Criteria $criteria): int;
}
