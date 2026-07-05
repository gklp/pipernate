<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Model\Model;

/**
 * Execution backend for {@see NativeQuery}, implemented by {@see \Pipernate\Pipernate}.
 */
interface NativeQueryRunner
{
    /**
     * @return list<Model>|list<array<string, mixed>>
     */
    public function runNativeFetch(NativeQuery $query): array;

    /**
     * @return list<list<array<string, mixed>>>
     */
    public function runNativeFetchSets(NativeQuery $query): array;

    public function runNativeScalar(NativeQuery $query): mixed;

    public function runNativeExecute(NativeQuery $query): int;
}
