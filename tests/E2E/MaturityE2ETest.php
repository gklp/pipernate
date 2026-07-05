<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Pipernate\Tests\Fixtures\Article;
use Pipernate\Tests\Fixtures\Status;
use Pipernate\Tests\Fixtures\TimedNote;
use Pipernate\Tests\Fixtures\User;

/**
 * Casting, timestamps and bulk writes against real MySQL.
 */
#[Group('e2e')]
final class MaturityE2ETest extends E2ETestCase
{
    protected function setUp(): void
    {
        parent::setUp(); // users table (+ skip if MySQL down)

        $this->orm->execute('DROP TABLE IF EXISTS articles');
        $this->orm->execute('DROP TABLE IF EXISTS notes');
        $this->orm->execute('CREATE TABLE articles (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(200), meta JSON NOT NULL, status VARCHAR(20) NOT NULL, published_at DATETIME NULL) ENGINE=InnoDB');
        $this->orm->execute('CREATE TABLE notes (id INT AUTO_INCREMENT PRIMARY KEY, body TEXT, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB');
    }

    public function testCastingRoundTrip(): void
    {
        $a = new Article();
        $a->title = 'Hello';
        $a->meta = ['tags' => ['php'], 'n' => 3];
        $a->status = Status::Active;
        $a->published_at = new DateTimeImmutable('2026-07-05 09:00:00');
        $this->orm->save($a);

        $loaded = $this->orm->query(Article::class)->where('id', $a->id)->single();
        // MySQL's JSON type may reorder object keys, so assert per key.
        self::assertSame(3, $loaded->meta['n']);
        self::assertSame(['php'], $loaded->meta['tags']);
        self::assertSame(Status::Active, $loaded->status);
        self::assertInstanceOf(DateTimeImmutable::class, $loaded->published_at);

        // enum as a bound WHERE value
        self::assertSame(1, $this->orm->query(Article::class)->where('status', Status::Active)->count());
    }

    public function testTimestampsPopulated(): void
    {
        $note = new TimedNote();
        $note->body = 'x';
        $this->orm->save($note);

        self::assertNotEmpty($note->created_at);
        self::assertNotEmpty($note->updated_at);
    }

    public function testBulkInsertAndCriteriaDelete(): void
    {
        $mk = function (string $name, string $status): User {
            $u = new User();
            $u->name = $name;
            $u->status = $status;
            $u->age = 20;
            $u->active = true;
            $u->nickname = null;

            return $u;
        };
        self::assertSame(3, $this->orm->saveAll([$mk('A', 'active'), $mk('B', 'spam'), $mk('C', 'spam')]));

        $this->orm->query(User::class)->where('status', 'spam')->delete();
        self::assertSame(1, $this->orm->query(User::class)->count());
    }

    public function testModelGeneratorOnRealMysql(): void
    {
        // users table exists from setUp (AUTO_INCREMENT PK, TINYINT(1), nullable nickname).
        $generator = new \Pipernate\Generator\ModelGenerator($this->orm->connection());

        self::assertContains('users', $generator->tables('pipernate_test'));

        $source = $generator->generate('pipernate_test', 'users', 'App\\Models');
        self::assertStringContainsString('#[Id]', $source);
        self::assertStringContainsString('public int $id;', $source);
        self::assertStringContainsString('public bool $active;', $source);      // tinyint(1)
        self::assertStringContainsString('public ?string $nickname;', $source);
    }

    public function testUpsertOnRealMysql(): void
    {
        $this->orm->execute('DROP TABLE IF EXISTS uniq_names');
        $this->orm->execute('CREATE TABLE uniq_names (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) UNIQUE) ENGINE=InnoDB');

        $a = new \Pipernate\Tests\Fixtures\UniqName();
        $a->name = 'gokalp';
        $this->orm->upsert($a, by: ['name']);

        $b = new \Pipernate\Tests\Fixtures\UniqName();
        $b->name = 'gokalp';
        $this->orm->upsert($b, by: ['name']);   // ON DUPLICATE KEY -> no second row

        self::assertSame(1, $this->orm->query(\Pipernate\Tests\Fixtures\UniqName::class)->count());
    }

    public function testBulkCriteriaUpdate(): void
    {
        $mk = function (string $name, int $age): User {
            $u = new User();
            $u->name = $name;
            $u->status = 'active';
            $u->age = $age;
            $u->active = true;
            $u->nickname = null;

            return $u;
        };
        $this->orm->saveAll([$mk('A', 15), $mk('B', 40), $mk('C', 12)]);

        $affected = $this->orm->query(User::class)->whereLt('age', 18)->update(['status' => 'minor']);
        self::assertSame(2, $affected);
        self::assertSame(2, $this->orm->query(User::class)->where('status', 'minor')->count());
    }
}
