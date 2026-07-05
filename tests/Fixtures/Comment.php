<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\ManyToOne;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Model;

#[Table('comments')]
final class Comment extends Model
{
    #[Id]
    public int $id;
    public int $post_id;
    public string $body;

    #[ManyToOne(Post::class, foreignKey: 'post_id')]
    protected ?Post $post = null;
}
