<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Banned = 'banned';
}
