<?php

declare(strict_types=1);

namespace Pipernate\Model;

use Pipernate\Exception\RelationException;
use Pipernate\Model\Relation\RelationMetadata;
use Pipernate\Model\Relation\RelationType;
use Pipernate\Pipernate;

/**
 * Loads relations for a batch of models with a single query per relation — the
 * mechanism behind both eager loading (Criteria::with) and lazy access (__get).
 *
 * Because a whole batch is resolved in one IN(...) query, eager loading a list
 * of parents never degrades into the N+1 problem.
 */
final class RelationLoader
{
    public function __construct(private readonly Pipernate $orm)
    {
    }

    /**
     * Eager-load a set of (possibly nested, dot-notated) relation paths onto a
     * batch of models — e.g. ['post.author', 'comments']. Each path segment is
     * one batched query, so nesting stays N+1-free.
     *
     * @param list<Model>  $models
     * @param list<string> $paths
     */
    public function loadPaths(array $models, array $paths): void
    {
        if ($models === []) {
            return;
        }

        // Group paths by their first segment: 'post.author' -> head 'post', tail 'author'.
        $groups = [];
        foreach ($paths as $path) {
            $segments = explode('.', $path, 2);
            $head = $segments[0];
            $groups[$head][] = $segments[1] ?? null;
        }

        foreach ($groups as $relation => $tails) {
            $this->loadInto($models, $relation);

            $nested = array_values(array_filter($tails, static fn (?string $t): bool => $t !== null));
            if ($nested !== []) {
                $related = $this->collectRelated($models, $relation);
                $this->loadPaths($related, $nested);
            }
        }
    }

    /**
     * Flatten the loaded related models of $relation across $models into one list.
     *
     * @param list<Model> $models
     * @return list<Model>
     */
    private function collectRelated(array $models, string $relation): array
    {
        $related = [];
        foreach ($models as $model) {
            $value = $model->getLoadedRelation($relation);
            if ($value instanceof Model) {
                $related[] = $value;
            } elseif (is_array($value)) {
                foreach ($value as $item) {
                    if ($item instanceof Model) {
                        $related[] = $item;
                    }
                }
            }
        }

        return $related;
    }

    /**
     * Resolve $relationName for every model in $models and store it on each via
     * setRelation(). All models must be of the same class.
     *
     * @param list<Model> $models
     */
    public function loadInto(array $models, string $relationName): void
    {
        if ($models === []) {
            return;
        }

        $parentClass = $models[0]::class;
        $relation = MetadataRegistry::for($parentClass)->relation($relationName)
            ?? throw RelationException::unknown($parentClass, $relationName);

        match ($relation->type) {
            RelationType::ManyToOne => $this->loadManyToOne($models, $relation),
            RelationType::OneToMany, RelationType::OneToOne => $this->loadOneToMany($models, $relation),
            RelationType::ManyToMany => $this->loadManyToMany($models, $relation),
        };
    }

    /**
     * @param list<Model> $models
     */
    private function loadManyToOne(array $models, RelationMetadata $relation): void
    {
        $parentMeta = MetadataRegistry::for($models[0]::class);

        // Gather the foreign keys held on the parents.
        $keys = [];
        foreach ($models as $model) {
            $fk = self::scalarKey($parentMeta->columnValue($model, $relation->foreignKey));
            if ($fk !== null) {
                $keys[] = $fk;
            }
        }

        $targetsByKey = $this->fetchIndexed($relation->target, $relation->referencedKey, $keys);

        foreach ($models as $model) {
            $fk = self::scalarKey($parentMeta->columnValue($model, $relation->foreignKey));
            $model->setRelation($relation->name, $fk === null ? null : ($targetsByKey[$fk] ?? null));
        }
    }

    /**
     * Keys used for indexing/IN() must be int|string; anything else is treated as
     * absent (null).
     */
    private static function scalarKey(mixed $value): int|string|null
    {
        return is_int($value) || is_string($value) ? $value : null;
    }

    /**
     * @param list<Model> $models
     */
    private function loadOneToMany(array $models, RelationMetadata $relation): void
    {
        $parentMeta = MetadataRegistry::for($models[0]::class);
        $targetMeta = MetadataRegistry::for($relation->target);

        // Gather the local keys (usually PKs) of the parents.
        $keys = [];
        foreach ($models as $model) {
            $key = self::scalarKey($parentMeta->columnValue($model, $relation->referencedKey));
            if ($key !== null) {
                $keys[] = $key;
            }
        }

        // Group children by their foreign key.
        $children = $keys === [] ? [] : $this->orm->query($relation->target)
            ->in($relation->foreignKey, array_values(array_unique($keys)))
            ->list();

        $grouped = [];
        foreach ($children as $child) {
            if (!$child instanceof Model) {
                continue;
            }
            $childKey = self::scalarKey($targetMeta->columnValue($child, $relation->foreignKey));
            if ($childKey !== null) {
                $grouped[$childKey][] = $child;
            }
        }

        $single = $relation->type === RelationType::OneToOne;
        foreach ($models as $model) {
            $key = self::scalarKey($parentMeta->columnValue($model, $relation->referencedKey));
            $group = $key === null ? [] : ($grouped[$key] ?? []);
            $model->setRelation($relation->name, $single ? ($group[0] ?? null) : $group);
        }
    }

    /**
     * @param list<Model> $models
     */
    private function loadManyToMany(array $models, RelationMetadata $relation): void
    {
        $parentMeta = MetadataRegistry::for($models[0]::class);

        /** @var string $pivotTable */
        $pivotTable = $relation->pivotTable;
        /** @var string $foreignPivotKey */
        $foreignPivotKey = $relation->foreignPivotKey;
        /** @var string $relatedPivotKey */
        $relatedPivotKey = $relation->relatedPivotKey;
        /** @var string $relatedKey */
        $relatedKey = $relation->relatedKey;

        // Local keys (usually PKs) of the parents.
        $localKeys = [];
        foreach ($models as $model) {
            $key = self::scalarKey($parentMeta->columnValue($model, $relation->referencedKey));
            if ($key !== null) {
                $localKeys[] = $key;
            }
        }

        // Query 1: pivot rows for these parents.
        $pivotRows = $this->orm->fetchWhereIn($pivotTable, $foreignPivotKey, $localKeys);

        $relatedKeysByParent = [];
        $allRelatedKeys = [];
        foreach ($pivotRows as $row) {
            $parentKey = self::scalarKey($row[$foreignPivotKey] ?? null);
            $targetKey = self::scalarKey($row[$relatedPivotKey] ?? null);
            if ($parentKey === null || $targetKey === null) {
                continue;
            }
            $relatedKeysByParent[$parentKey][] = $targetKey;
            $allRelatedKeys[] = $targetKey;
        }

        // Query 2: the target models referenced by the pivot.
        $targetsByKey = $this->fetchIndexed($relation->target, $relatedKey, $allRelatedKeys);

        foreach ($models as $model) {
            $key = self::scalarKey($parentMeta->columnValue($model, $relation->referencedKey));
            $related = [];
            foreach ($key === null ? [] : ($relatedKeysByParent[$key] ?? []) as $targetKey) {
                if (isset($targetsByKey[$targetKey])) {
                    $related[] = $targetsByKey[$targetKey];
                }
            }
            $model->setRelation($relation->name, $related);
        }
    }

    /**
     * Fetch target models keyed by a column value.
     *
     * @param class-string<Model> $target
     * @param list<int|string>    $keys
     * @return array<int|string, Model>
     */
    private function fetchIndexed(string $target, string $column, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $targetMeta = MetadataRegistry::for($target);
        $rows = $this->orm->query($target)->in($column, array_values(array_unique($keys)))->list();

        $indexed = [];
        foreach ($rows as $row) {
            if (!$row instanceof Model) {
                continue;
            }
            $rowKey = self::scalarKey($targetMeta->columnValue($row, $column));
            if ($rowKey !== null) {
                $indexed[$rowKey] = $row;
            }
        }

        return $indexed;
    }
}
