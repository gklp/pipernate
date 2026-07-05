<?php

declare(strict_types=1);

namespace Pipernate\Model\Relation;

use Pipernate\Model\Model;

/**
 * Immutable description of one relation on a model.
 *
 * Key semantics by type:
 *  - ManyToOne: $foreignKey is a column on THIS model, referencing $referencedKey
 *    on the target (usually the target's primary key).
 *  - OneToMany / OneToOne: $foreignKey is a column on the TARGET, referencing
 *    $referencedKey on THIS model (usually this model's primary key).
 *  - ManyToMany: uses the pivot* fields; $referencedKey is this model's local key
 *    and $relatedKey is the target's key. $foreignKey is unused.
 */
final class RelationMetadata
{
    /**
     * @param class-string<Model> $target
     */
    public function __construct(
        public readonly string $name,
        public readonly RelationType $type,
        public readonly string $target,
        public readonly string $foreignKey,
        public readonly string $referencedKey,
        // ManyToMany only:
        public readonly ?string $pivotTable = null,
        public readonly ?string $foreignPivotKey = null,
        public readonly ?string $relatedPivotKey = null,
        public readonly ?string $relatedKey = null,
    ) {
    }

    public function isCollection(): bool
    {
        return $this->type === RelationType::OneToMany
            || $this->type === RelationType::ManyToMany;
    }
}
