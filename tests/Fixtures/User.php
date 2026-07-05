<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Model;

#[Table('users')]
final class User extends Model
{
    #[Id]
    public int $id;
    public string $name;
    public string $status;
    public int $age;
    public bool $active;
    public ?string $nickname;
}
