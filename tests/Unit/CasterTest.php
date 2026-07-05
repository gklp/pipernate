<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Pipernate\Model\Cast\CasterFactory;
use Pipernate\Model\Cast\DateTimeCaster;
use Pipernate\Model\Cast\EnumCaster;
use Pipernate\Model\Cast\JsonCaster;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Tests\Fixtures\Article;
use Pipernate\Tests\Fixtures\Status;

final class CasterTest extends TestCase
{
    protected function setUp(): void
    {
        MetadataRegistry::clear();
    }

    public function testJsonRoundTrip(): void
    {
        $caster = new JsonCaster();

        self::assertSame('{"a":1,"b":[2,3]}', $caster->toDatabase(['a' => 1, 'b' => [2, 3]]));
        self::assertSame(['a' => 1, 'b' => [2, 3]], $caster->fromDatabase('{"a":1,"b":[2,3]}'));
    }

    public function testDateTimeRoundTrip(): void
    {
        $caster = new DateTimeCaster();
        $dt = new DateTimeImmutable('2026-07-05 14:30:00');

        self::assertSame('2026-07-05 14:30:00', $caster->toDatabase($dt));
        self::assertEquals($dt, $caster->fromDatabase('2026-07-05 14:30:00'));
    }

    public function testEnumRoundTrip(): void
    {
        $caster = new EnumCaster(Status::class);

        self::assertSame('active', $caster->toDatabase(Status::Active));
        self::assertSame(Status::Banned, $caster->fromDatabase('banned'));
    }

    public function testFactoryResolvesExplicitTypes(): void
    {
        self::assertInstanceOf(JsonCaster::class, CasterFactory::forType('json'));
        self::assertInstanceOf(DateTimeCaster::class, CasterFactory::forType('datetime'));
        self::assertInstanceOf(EnumCaster::class, CasterFactory::forType(Status::class));
    }

    public function testMetadataInfersEnumAndDateTimeCastsFromType(): void
    {
        $metadata = MetadataRegistry::for(Article::class);

        self::assertInstanceOf(JsonCaster::class, $metadata->caster('meta'));          // explicit
        self::assertInstanceOf(EnumCaster::class, $metadata->caster('status'));        // inferred
        self::assertInstanceOf(DateTimeCaster::class, $metadata->caster('published_at')); // inferred
        self::assertNull($metadata->caster('title'));                                  // plain string
    }
}
