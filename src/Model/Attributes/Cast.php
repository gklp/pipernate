<?php

declare(strict_types=1);

namespace Pipernate\Model\Attributes;

use Attribute;

/**
 * Declares how a column value is converted between PHP and the database.
 *
 *   #[Cast('json')]         public array $meta;
 *   #[Cast('datetime')]     public \DateTimeImmutable $published_at;
 *   #[Cast(Status::class)]  public Status $status;   // backed enum
 *
 * Backed-enum and DateTimeImmutable typed properties are cast automatically, so
 * the attribute is only required for JSON (or to be explicit).
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Cast
{
    /**
     * @param string $type "json", "datetime", or a backed-enum class-string
     */
    public function __construct(public readonly string $type)
    {
    }
}
