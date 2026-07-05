<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\FixedClock;
use Pipernate\Tests\Fixtures\TimedNote;

final class TimestampsTest extends TestCase
{
    private Pipernate $orm;
    private FixedClock $clock;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->clock = new FixedClock(new DateTimeImmutable('2026-01-01 10:00:00'));
        $this->orm = new Pipernate(Config::sqlite(':memory:'), null, $this->clock);
        $this->orm->execute(
            'CREATE TABLE notes (id INTEGER PRIMARY KEY AUTOINCREMENT, body TEXT,
                created_at TEXT NOT NULL, updated_at TEXT NOT NULL)',
        );
    }

    public function testInsertStampsBothColumns(): void
    {
        $note = new TimedNote();
        $note->body = 'first';
        $this->orm->save($note);

        self::assertSame('2026-01-01 10:00:00', $note->created_at);
        self::assertSame('2026-01-01 10:00:00', $note->updated_at);
    }

    public function testUpdateStampsUpdatedAtOnlyAndKeepsCreatedAt(): void
    {
        $note = new TimedNote();
        $note->body = 'first';
        $this->orm->save($note);

        // Advance time, then update.
        $this->clock->set('2026-06-15 08:30:00');
        $note->body = 'edited';
        $this->orm->update($note);

        $reloaded = $this->orm->query(TimedNote::class)->where('id', $note->id)->single();
        self::assertSame('2026-01-01 10:00:00', $reloaded->created_at);  // unchanged
        self::assertSame('2026-06-15 08:30:00', $reloaded->updated_at);  // bumped
    }

    public function testExplicitCreatedAtIsNotOverwritten(): void
    {
        $note = new TimedNote();
        $note->body = 'imported';
        $note->created_at = '2020-01-01 00:00:00';   // set explicitly before save
        $this->orm->save($note);

        self::assertSame('2020-01-01 00:00:00', $note->created_at);      // preserved
        self::assertSame('2026-01-01 10:00:00', $note->updated_at);      // stamped
    }
}
