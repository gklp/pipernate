<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\Article;
use Pipernate\Tests\Fixtures\Status;

final class CastingTest extends TestCase
{
    private Pipernate $orm;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->orm = new Pipernate(Config::sqlite(':memory:'));
        $this->orm->execute(
            'CREATE TABLE articles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title TEXT NOT NULL,
                meta TEXT NOT NULL,
                status TEXT NOT NULL,
                published_at TEXT NULL
            )',
        );
    }

    public function testCastRoundTripThroughDatabase(): void
    {
        $article = new Article();
        $article->title = 'Hello';
        $article->meta = ['tags' => ['php', 'orm'], 'views' => 0];
        $article->status = Status::Active;
        $article->published_at = new DateTimeImmutable('2026-07-05 09:00:00');
        $this->orm->save($article);

        $loaded = $this->orm->query(Article::class)->where('id', $article->id)->single();

        self::assertSame(['tags' => ['php', 'orm'], 'views' => 0], $loaded->meta);   // json
        self::assertSame(Status::Active, $loaded->status);                            // enum
        self::assertInstanceOf(DateTimeImmutable::class, $loaded->published_at);       // datetime
        self::assertSame('2026-07-05 09:00:00', $loaded->published_at->format('Y-m-d H:i:s'));
    }

    public function testStoredColumnsAreDatabaseForms(): void
    {
        $article = new Article();
        $article->title = 'Raw';
        $article->meta = ['a' => 1];
        $article->status = Status::Banned;
        $article->published_at = null;
        $this->orm->save($article);

        // Inspect the raw stored values (asArray bypasses hydration/casting).
        $row = $this->orm->sql('SELECT meta, status, published_at FROM articles WHERE id = ?', [$article->id])->single();

        self::assertSame('{"a":1}', $row['meta']);       // json string in the DB
        self::assertSame('banned', $row['status']);       // enum scalar
        self::assertNull($row['published_at']);
    }

    public function testEnumAsWhereValueWorks(): void
    {
        foreach ([Status::Active, Status::Banned, Status::Active] as $i => $s) {
            $a = new Article();
            $a->title = "a{$i}";
            $a->meta = [];
            $a->status = $s;
            $a->published_at = null;
            $this->orm->save($a);
        }

        // Passing the enum directly as a bound value.
        $active = $this->orm->query(Article::class)->where('status', Status::Active)->count();
        self::assertSame(2, $active);
    }
}
