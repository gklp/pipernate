<?php

declare(strict_types=1);

namespace Pipernate\Tests\Fixtures;

use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Attributes\Timestamps;
use Pipernate\Model\Model;

/**
 * Natural (non-auto-increment) primary key + timestamps, for upsert tests.
 */
#[Table('stamped')]
#[Timestamps]
final class StampedItem extends Model
{
    #[Id]
    public string $sku;
    public int $price;
    public string $created_at;
    public string $updated_at;
}
