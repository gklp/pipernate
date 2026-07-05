<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * Marks the primary-key property of a model. Without it, a property named "id"
 * is used as the primary key if present.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Id
{
}
