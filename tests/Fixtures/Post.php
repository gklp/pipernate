<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\ManyToMany;
use Pipernate\Model\Attributes\ManyToOne;
use Pipernate\Model\Attributes\OneToMany;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Model;

#[Table('posts')]
final class Post extends Model
{
    #[Id]
    public int $id;
    public int $user_id;
    public string $title;

    /** Relation properties are protected: excluded from columns, lazy via __get. */
    #[ManyToOne(User::class, foreignKey: 'user_id')]
    protected ?User $author = null;

    #[OneToMany(Comment::class, foreignKey: 'post_id')]
    protected array $comments = [];

    #[ManyToMany(Tag::class, pivotTable: 'post_tag', foreignPivotKey: 'post_id', relatedPivotKey: 'tag_id')]
    protected array $tags = [];
}
