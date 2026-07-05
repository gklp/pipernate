<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Model;

#[Table('tags')]
final class Tag extends Model
{
    #[Id]
    public int $id;
    public string $name;
}
