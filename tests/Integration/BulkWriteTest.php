<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Exception\PipernateException;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\FixedClock;
use Pipernate\Tests\Fixtures\StampedItem;
use Pipernate\Tests\Fixtures\TimedNote;
use Pipernate\Tests\Fixtures\UniqName;
use Pipernate\Tests\Fixtures\User;

final class BulkWriteTest extends TestCase
{
    private Pipernate $orm;
    private FixedClock $clock;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->clock = new FixedClock(new DateTimeImmutable('2026-03-03 12:00:00'));
        $this->orm = new Pipernate(Config::sqlite(':memory:'), null, $this->clock);
        $this->orm->execute('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT, age INTEGER, active INTEGER, nickname TEXT NULL)');
        $this->orm->execute('CREATE TABLE notes (id INTEGER PRIMARY KEY AUTOINCREMENT, body TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
    }

    private function user(string $name, string $status, int $age): User
    {
        $u = new User();
        $u->name = $name;
        $u->status = $status;
        $u->age = $age;
        $u->active = true;
        $u->nickname = null;

        return $u;
    }

    public function testCriteriaUpdate(): void
    {
        $this->orm->saveAll([
            $this->user('A', 'active', 15),
            $this->user('B', 'active', 40),
            $this->user('C', 'active', 12),
        ]);

        $affected = $this->orm->query(User::class)->whereLt('age', 18)->update(['status' => 'minor']);
        self::assertSame(2, $affected);

        self::assertSame(2, $this->orm->query(User::class)->where('status', 'minor')->count());
        self::assertSame(1, $this->orm->query(User::class)->where('status', 'active')->count());
    }

    public function testCriteriaUpdateTouchesUpdatedAt(): void
    {
        $note = new TimedNote();
        $note->body = 'x';
        $this->orm->save($note);   // stamped at 12:00

        $this->clock->set('2026-03-03 18:00:00');
        $this->orm->query(TimedNote::class)->where('id', $note->id)->update(['body' => 'y']);

        $reloaded = $this->orm->query(TimedNote::class)->where('id', $note->id)->single();
        self::assertSame('y', $reloaded->body);
        self::assertSame('2026-03-03 18:00:00', $reloaded->updated_at);   // bumped by bulk update
    }

    public function testCriteriaDelete(): void
    {
        $this->orm->saveAll([
            $this->user('A', 'active', 20),
            $this->user('B', 'spam', 20),
            $this->user('C', 'spam', 20),
        ]);

        $affected = $this->orm->query(User::class)->where('status', 'spam')->delete();
        self::assertSame(2, $affected);

        self::assertSame(1, $this->orm->query(User::class)->count());
    }

    public function testSaveAllInsertsInOneStatement(): void
    {
        $queries = 0;
        $this->orm->connection()->setQueryLogger(function () use (&$queries): void {
            $queries++;
        });

        $affected = $this->orm->saveAll([
            $this->user('A', 'active', 20),
            $this->user('B', 'active', 21),
            $this->user('C', 'active', 22),
        ]);

        self::assertSame(3, $affected);
        self::assertSame(1, $queries);                       // single INSERT
        self::assertSame(3, $this->orm->query(User::class)->count());
    }

    public function testSaveAllChunksLargeBatches(): void
    {
        // 5 columns per user; SQLite budget is 999 params -> 199 rows per chunk.
        // 450 models => 3 chunks, wrapped in one transaction.
        $models = [];
        for ($i = 0; $i < 450; $i++) {
            $models[] = $this->user("u{$i}", 'active', 20);
        }

        $statements = [];
        $this->orm->connection()->setQueryLogger(function (string $sql) use (&$statements): void {
            $statements[] = $sql;
        });

        $affected = $this->orm->saveAll($models);

        self::assertSame(450, $affected);
        self::assertSame(450, $this->orm->query(User::class)->count());

        $inserts = array_filter($statements, fn (string $s) => str_starts_with($s, 'INSERT'));
        self::assertCount(3, $inserts);   // 199 + 199 + 52
    }

    public function testSaveAllChunkBudgetIsConfigurable(): void
    {
        // Override the driver default (999 on SQLite) down to 10 params:
        // 5 columns per user -> 2 rows per chunk -> 5 models = 3 INSERTs.
        $orm = new Pipernate(Config::sqlite(':memory:')->withMaxBindParameters(10), null, $this->clock);
        $orm->execute('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT, age INTEGER, active INTEGER, nickname TEXT NULL)');

        $statements = [];
        $orm->connection()->setQueryLogger(function (string $sql) use (&$statements): void {
            if (str_starts_with($sql, 'INSERT')) {
                $statements[] = $sql;
            }
        });

        $models = [];
        for ($i = 0; $i < 5; $i++) {
            $models[] = $this->user("u{$i}", 'active', 20);
        }
        self::assertSame(5, $orm->saveAll($models));
        self::assertCount(3, $statements);   // 2 + 2 + 1
    }

    public function testSaveAllChunkFailureRollsBackEverything(): void
    {
        // UniqName has 1 column -> 999 rows per chunk; 1100 models = 2 chunks.
        // A UNIQUE collision at i=1050 makes the SECOND chunk fail.
        $this->orm->execute('CREATE TABLE uniq_names (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE)');
        $this->orm->execute("INSERT INTO uniq_names (name) VALUES ('dup-1050')");

        $models = [];
        for ($i = 0; $i < 1100; $i++) {
            $m = new UniqName();
            $m->name = "dup-{$i}";
            $models[] = $m;
        }

        try {
            $this->orm->saveAll($models);
            self::fail('Expected QueryException');
        } catch (\Pipernate\Exception\QueryException) {
        }

        // The first chunk's 999 rows must NOT survive (whole batch rolled back).
        $count = (int) $this->orm->sql('SELECT COUNT(*) FROM uniq_names')->scalar();
        self::assertSame(1, $count);   // only the pre-seeded row
    }

    public function testUpsertInsertsThenUpdates(): void
    {
        $this->orm->execute('CREATE TABLE uniq_names (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE)');

        $a = new UniqName();
        $a->name = 'gokalp';
        $this->orm->upsert($a, by: ['name']);       // insert path
        self::assertSame(1, $this->orm->query(UniqName::class)->count());

        $b = new UniqName();
        $b->name = 'gokalp';
        $this->orm->upsert($b, by: ['name']);       // conflict path -> no duplicate
        self::assertSame(1, $this->orm->query(UniqName::class)->count());
    }

    public function testUpsertUpdatesValuesAndPreservesCreatedAt(): void
    {
        $this->orm->execute('CREATE TABLE stamped (sku TEXT PRIMARY KEY, price INTEGER, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');

        $first = new StampedItem();
        $first->sku = 'A-1';
        $first->price = 100;
        $this->orm->upsert($first, by: ['sku']);    // insert @12:00

        $this->clock->set('2026-03-03 18:00:00');
        $second = new StampedItem();
        $second->sku = 'A-1';
        $second->price = 150;
        $this->orm->upsert($second, by: ['sku']);   // conflict -> update price + updated_at

        $row = $this->orm->query(StampedItem::class)->where('sku', 'A-1')->single();
        self::assertSame(150, $row->price);
        self::assertSame('2026-03-03 12:00:00', $row->created_at);   // preserved
        self::assertSame('2026-03-03 18:00:00', $row->updated_at);   // bumped
        self::assertSame(1, $this->orm->query(StampedItem::class)->count());
    }

    public function testSaveAllRejectsInconsistentColumns(): void
    {
        $a = $this->user('A', 'active', 20);
        $b = new User();
        $b->name = 'B';                 // missing status/age/active -> different column set

        $this->expectException(PipernateException::class);
        $this->orm->saveAll([$a, $b]);
    }
}
