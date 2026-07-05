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

final class EagerLoadingTest extends TestCase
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

        // Two authors, three posts, some comments.
        $this->orm->execute("INSERT INTO users (name,status,age,active) VALUES ('Gokalp','active',34,1),('Mikail','active',33,1)");
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello'),(1,'World'),(2,'Merhaba')");
        $this->orm->execute("INSERT INTO comments (post_id,body) VALUES (1,'nice'),(1,'great'),(3,'selam')");
    }

    public function testEagerManyToOneAvoidsNPlusOne(): void
    {
        $this->queries = 0;

        $posts = $this->orm->query(Post::class)->orderBy('id')->with('author')->list();

        // 1 query for posts + 1 for the batched authors = 2, regardless of post count.
        self::assertSame(2, $this->queries);

        self::assertInstanceOf(User::class, $posts[0]->author);
        self::assertSame('Gokalp', $posts[0]->author->name);
        self::assertSame('Gokalp', $posts[1]->author->name);
        self::assertSame('Mikail', $posts[2]->author->name);

        // Accessing the already-loaded relation issues no further queries.
        $this->queries = 0;
        $posts[0]->author->name;
        self::assertSame(0, $this->queries);
    }

    public function testEagerOneToManyGroupsChildren(): void
    {
        $this->queries = 0;

        $posts = $this->orm->query(Post::class)->orderBy('id')->with('comments')->list();
        self::assertSame(2, $this->queries); // posts + comments

        self::assertContainsOnlyInstancesOf(Comment::class, $posts[0]->comments);
        self::assertSame(['nice', 'great'], array_map(fn (Comment $c) => $c->body, $posts[0]->comments));
        self::assertSame([], $posts[1]->comments);              // post 2 has none
        self::assertSame(['selam'], array_map(fn (Comment $c) => $c->body, $posts[2]->comments));
    }

    public function testMultipleRelationsInOneCall(): void
    {
        $this->queries = 0;

        $posts = $this->orm->query(Post::class)->with('author', 'comments')->list();
        self::assertSame(3, $this->queries); // posts + authors + comments

        self::assertSame('Gokalp', $posts[0]->author->name);
        self::assertCount(2, $posts[0]->comments);
    }

    public function testManyToOneOnTheChildSide(): void
    {
        $comment = $this->orm->query(Comment::class)->where('id', 1)->with('post')->single();

        self::assertInstanceOf(Post::class, $comment->post);
        self::assertSame('Hello', $comment->post->title);
    }

    public function testRelationPropertiesNeverLeakIntoColumns(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        self::assertSame(['id' => 1, 'user_id' => 1, 'title' => 'Hello'], $post->toArray());
    }
}
