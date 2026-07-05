<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * Auto-manages timestamp columns: `created_at` is set on insert, `updated_at` on
 * every insert and update. Declare the columns as properties (string or, with a
 * datetime cast, DateTimeImmutable).
 *
 *   #[Timestamps]
 *   final class Post extends Model { public string $created_at; public string $updated_at; }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Timestamps
{
    public function __construct(
        public readonly string $createdAt = 'created_at',
        public readonly string $updatedAt = 'updated_at',
    ) {
    }
}
