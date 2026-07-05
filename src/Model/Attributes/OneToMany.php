<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * One-to-many relation (JPA-style): the foreign key lives on the TARGET and
 * points back at this model. Yields a list.
 *
 *   #[OneToMany(Comment::class, foreignKey: 'post_id')]
 *   protected array $comments = [];
 *
 * Relation properties must be declared `protected` (see {@see ManyToOne}).
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class OneToMany
{
    /**
     * @param class-string<\Pipernate\Model\Model> $target
     * @param string $foreignKey column on the target pointing back at this model
     * @param string $localKey   referenced column on this model (its primary key)
     */
    public function __construct(
        public readonly string $target,
        public readonly string $foreignKey,
        public readonly string $localKey = 'id',
    ) {
    }
}
