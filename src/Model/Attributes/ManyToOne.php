<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * Many-to-one relation (JPA-style): the foreign key lives on THIS model and
 * points at the target's key.
 *
 *   #[ManyToOne(User::class, foreignKey: 'user_id')]
 *   protected ?User $author = null;
 *
 * Relation properties must be declared `protected` so they are excluded from the
 * column mapping and can be lazily loaded via __get.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class ManyToOne
{
    /**
     * @param class-string<\Pipernate\Model\Model> $target
     * @param string $foreignKey column on this model holding the target's key
     * @param string $ownerKey   referenced column on the target (its primary key)
     */
    public function __construct(
        public readonly string $target,
        public readonly string $foreignKey,
        public readonly string $ownerKey = 'id',
    ) {
    }
}
