<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Exception\RelationException;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\Comment;
use Pipernate\Tests\Fixtures\Post;
use Pipernate\Tests\Fixtures\User;

final class LazyLoadingTest extends TestCase
{
    private Pipernate $orm;
    private int $queries = 0;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->orm = new Pipernate(Config::sqlite(':memory:'));
        $this->orm->connection()->setQueryLogger(function (): void {
            $this->queries++;
        });

        $this->orm->execute('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, status TEXT, age INTEGER, active INTEGER, nickname TEXT NULL)');
        $this->orm->execute('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title TEXT)');
        $this->orm->execute('CREATE TABLE comments (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, body TEXT)');
        $this->orm->execute("INSERT INTO users (name,status,age,active) VALUES ('Gokalp','active',34,1)");
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello')");
        $this->orm->execute("INSERT INTO comments (post_id,body) VALUES (1,'nice'),(1,'great')");
    }

    public function testLazyManyToOneLoadsOnFirstAccessThenCaches(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        $this->queries = 0;
        $author = $post->author;               // triggers exactly one query
        self::assertSame(1, $this->queries);
        self::assertInstanceOf(User::class, $author);
        self::assertSame('Gokalp', $author->name);

        // Second access is served from the in-model cache.
        $again = $post->author;
        self::assertSame(1, $this->queries);
        self::assertSame($author, $again);
    }

    public function testLazyOneToManyLoadsCollection(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        $this->queries = 0;
        $comments = $post->comments;
        self::assertSame(1, $this->queries);
        self::assertContainsOnlyInstancesOf(Comment::class, $comments);
        self::assertSame(['nice', 'great'], array_map(fn (Comment $c) => $c->body, $comments));
    }

    public function testLazyLoadsAreCachedPerModelSoNplusOneStillHurtsButIsOptIn(): void
    {
        // Without ->with(), iterating and touching a relation is N+1 by design —
        // one query per parent. This documents the trade-off vs eager loading.
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'World'),(1,'Again')");
        $posts = $this->orm->query(Post::class)->list();

        $this->queries = 0;
        foreach ($posts as $post) {
            $post->author;
        }
        self::assertSame(count($posts), $this->queries); // 3 lazy loads = 3 queries
    }

    public function testLazyAccessOnManuallyBuiltModelThrows(): void
    {
        // A model created with `new` has no loader attached.
        $post = new Post();
        $post->id = 1;
        $post->user_id = 1;
        $post->title = 'Detached';

        $this->expectException(RelationException::class);
        $post->author;
    }

    public function testUnknownRelationThrows(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        $this->expectException(RelationException::class);
        /** @phpstan-ignore-next-line intentional unknown relation */
        $post->nonexistent;
    }

    public function testEagerLoadedRelationIsNotReloadedLazily(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->with('author')->single();

        $this->queries = 0;
        $post->author; // already loaded eagerly -> no query
        self::assertSame(0, $this->queries);
    }
}
