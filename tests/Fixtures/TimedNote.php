<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Attributes\Timestamps;
use Pipernate\Model\Model;

#[Table('notes')]
#[Timestamps]
final class TimedNote extends Model
{
    #[Id]
    public int $id;
    public string $body;
    public string $created_at;
    public string $updated_at;
}
