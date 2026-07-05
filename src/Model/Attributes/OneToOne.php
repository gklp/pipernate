<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * One-to-one relation (JPA-style): like {@see OneToMany} but yields a single
 * model — the foreign key lives on the TARGET.
 *
 *   #[OneToOne(Profile::class, foreignKey: 'user_id')]
 *   protected ?Profile $profile = null;
 *
 * Relation properties must be declared `protected` (see {@see ManyToOne}).
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class OneToOne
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
