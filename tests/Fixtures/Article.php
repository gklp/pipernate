<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use DateTimeImmutable;
use Pipernate\Model\Attributes\Cast;
use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Model;

#[Table('articles')]
final class Article extends Model
{
    #[Id]
    public int $id;
    public string $title;

    #[Cast('json')]
    public array $meta;

    public Status $status;              // backed enum -> cast inferred

    public ?DateTimeImmutable $published_at;   // DateTimeImmutable -> cast inferred
}
