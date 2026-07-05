<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Model;

/**
 * No #[Table] (table name falls back to snake_case: "blog_post") and no #[Id]
 * (primary key falls back to the "id" convention).
 */
final class BlogPost extends Model
{
    public int $id;
    public string $title;
}
