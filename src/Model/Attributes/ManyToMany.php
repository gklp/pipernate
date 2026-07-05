<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * Many-to-many relation (JPA-style) through a pivot/junction table.
 *
 *   #[ManyToMany(
 *       target: Tag::class,
 *       pivotTable: 'post_tag',
 *       foreignPivotKey: 'post_id',   // pivot column referencing THIS model
 *       relatedPivotKey: 'tag_id',    // pivot column referencing the target
 *   )]
 *   protected array $tags = [];
 *
 * Relation properties must be declared `protected` (see {@see ManyToOne}).
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class ManyToMany
{
    /**
     * @param class-string<\Pipernate\Model\Model> $target
     * @param string $pivotTable      the junction table
     * @param string $foreignPivotKey pivot column referencing this model
     * @param string $relatedPivotKey pivot column referencing the target
     * @param string $localKey        this model's referenced key (its primary key)
     * @param string $relatedKey      the target's referenced key (its primary key)
     */
    public function __construct(
        public readonly string $target,
        public readonly string $pivotTable,
        public readonly string $foreignPivotKey,
        public readonly string $relatedPivotKey,
        public readonly string $localKey = 'id',
        public readonly string $relatedKey = 'id',
    ) {
    }
}
