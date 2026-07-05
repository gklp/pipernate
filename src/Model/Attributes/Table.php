<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * Maps a model class to an explicit table name.
 *
 * Without it, the table name defaults to the snake_case of the class short name
 * (honoring the legacy "table == class name" convention, only modernized).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Table
{
    public function __construct(public readonly string $name)
    {
    }
}
