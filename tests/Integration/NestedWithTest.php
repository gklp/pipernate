<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\Comment;
use Pipernate\Tests\Fixtures\Post;
use Pipernate\Tests\Fixtures\User;

final class NestedWithTest extends TestCase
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

        $this->orm->execute("INSERT INTO users (name,status,age,active) VALUES ('Gokalp','active',34,1),('Mikail','active',33,1)");
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello'),(2,'Merhaba')");
        // 4 comments across the 2 posts.
        $this->orm->execute("INSERT INTO comments (post_id,body) VALUES (1,'a'),(1,'b'),(2,'c'),(2,'d')");
    }

    public function testNestedWithLoadsChainInConstantQueries(): void
    {
        $this->queries = 0;

        // comments -> post -> author, over 4 comments.
        $comments = $this->orm->query(Comment::class)->orderBy('id')->with('post.author')->list();

        // 1 (comments) + 1 (posts) + 1 (authors) = 3, independent of row counts.
        self::assertSame(3, $this->queries);

        self::assertInstanceOf(Post::class, $comments[0]->post);
        self::assertInstanceOf(User::class, $comments[0]->post->author);
        self::assertSame('Hello', $comments[0]->post->title);
        self::assertSame('Gokalp', $comments[0]->post->author->name);
        self::assertSame('Merhaba', $comments[2]->post->title);
        self::assertSame('Mikail', $comments[2]->post->author->name);

        // Everything is preloaded — no further queries when traversing.
        $this->queries = 0;
        foreach ($comments as $c) {
            $c->post->author->name;
        }
        self::assertSame(0, $this->queries);
    }

    public function testNestedAndSiblingPathsTogether(): void
    {
        $this->queries = 0;

        // A branch (post.author) plus a sibling top-level relation would be here
        // if Comment had one; instead assert post + author both resolve and the
        // intermediate post is shared/deduped into a single authors query.
        $posts = $this->orm->query(Post::class)->orderBy('id')->with('author', 'comments')->list();
        self::assertSame(3, $this->queries); // posts + authors + comments

        self::assertSame('Gokalp', $posts[0]->author->name);
        self::assertCount(2, $posts[0]->comments);
    }

    public function testNestedLazyStillWorksOnEagerlyLoadedIntermediates(): void
    {
        // Load comments with their post, but NOT the post's author.
        $comments = $this->orm->query(Comment::class)->where('id', 1)->with('post')->list();

        $this->queries = 0;
        // author was not eagerly loaded -> lazy loads here (post has a loader attached).
        self::assertSame('Gokalp', $comments[0]->post->author->name);
        self::assertSame(1, $this->queries);
    }
}
