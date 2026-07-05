<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\Post;
use Pipernate\Tests\Fixtures\Tag;

final class ManyToManyTest extends TestCase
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

        $this->orm->execute('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title TEXT)');
        $this->orm->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
        $this->orm->execute('CREATE TABLE post_tag (post_id INTEGER, tag_id INTEGER)');

        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello'),(1,'World'),(1,'Empty')");
        $this->orm->execute("INSERT INTO tags (name) VALUES ('php'),('orm'),('db')");
        // Post 1 -> php, orm ; Post 2 -> db ; Post 3 -> (none)
        $this->orm->execute('INSERT INTO post_tag (post_id,tag_id) VALUES (1,1),(1,2),(2,3)');
    }

    public function testEagerManyToManyAvoidsNPlusOne(): void
    {
        $this->queries = 0;

        $posts = $this->orm->query(Post::class)->orderBy('id')->with('tags')->list();

        // 1 (posts) + 1 (pivot) + 1 (tags) = 3, regardless of post count.
        self::assertSame(3, $this->queries);

        self::assertContainsOnlyInstancesOf(Tag::class, $posts[0]->tags);
        self::assertSame(['php', 'orm'], array_map(fn (Tag $t) => $t->name, $posts[0]->tags));
        self::assertSame(['db'], array_map(fn (Tag $t) => $t->name, $posts[1]->tags));
        self::assertSame([], $posts[2]->tags);   // no pivot rows -> empty array
    }

    public function testLazyManyToMany(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        $this->queries = 0;
        $tags = $post->tags;
        self::assertSame(2, $this->queries); // pivot + tags
        self::assertSame(['php', 'orm'], array_map(fn (Tag $t) => $t->name, $tags));

        // Cached on second access.
        $this->queries = 0;
        $post->tags;
        self::assertSame(0, $this->queries);
    }

    public function testTagsAreNotColumns(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        self::assertSame(['id' => 1, 'user_id' => 1, 'title' => 'Hello'], $post->toArray());
    }
}
