<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use Pipernate\Tests\Fixtures\Comment;
use Pipernate\Tests\Fixtures\Post;
use Pipernate\Tests\Fixtures\Tag;
use Pipernate\Tests\Fixtures\User;

/**
 * Relations against real MySQL: eager (batched, N+1-free) and lazy loading of
 * ManyToOne/OneToMany/ManyToMany plus nested `with`, across a
 * users/posts/comments/tags schema.
 */
#[Group('e2e')]
final class RelationsE2ETest extends E2ETestCase
{
    protected function setUp(): void
    {
        parent::setUp(); // users table (+ skip if MySQL is down)

        $this->orm->execute('DROP TABLE IF EXISTS post_tag');
        $this->orm->execute('DROP TABLE IF EXISTS tags');
        $this->orm->execute('DROP TABLE IF EXISTS comments');
        $this->orm->execute('DROP TABLE IF EXISTS posts');
        $this->orm->execute('CREATE TABLE posts (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(200) NOT NULL) ENGINE=InnoDB');
        $this->orm->execute('CREATE TABLE comments (id INT AUTO_INCREMENT PRIMARY KEY, post_id INT NOT NULL, body TEXT NOT NULL) ENGINE=InnoDB');
        $this->orm->execute('CREATE TABLE tags (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL) ENGINE=InnoDB');
        $this->orm->execute('CREATE TABLE post_tag (post_id INT NOT NULL, tag_id INT NOT NULL) ENGINE=InnoDB');

        $this->makeUser('Gokalp', 'active', 34, true);   // id 1
        $this->makeUser('Mikail', 'active', 33, true);   // id 2
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello'),(1,'World'),(2,'Merhaba')");
        $this->orm->execute("INSERT INTO comments (post_id,body) VALUES (1,'nice'),(1,'great'),(3,'selam')");
        $this->orm->execute("INSERT INTO tags (name) VALUES ('php'),('orm')");
        $this->orm->execute('INSERT INTO post_tag (post_id,tag_id) VALUES (1,1),(1,2)');
    }

    public function testEagerManyToOneAndOneToMany(): void
    {
        $posts = $this->orm->query(Post::class)->orderBy('id')->with('author', 'comments')->list();

        self::assertSame('Gokalp', $posts[0]->author->name);
        self::assertSame('Mikail', $posts[2]->author->name);
        self::assertSame(['nice', 'great'], array_map(fn (Comment $c) => $c->body, $posts[0]->comments));
        self::assertSame([], $posts[1]->comments);
    }

    public function testLazyLoading(): void
    {
        $post = $this->orm->query(Post::class)->where('id', 1)->single();

        self::assertInstanceOf(User::class, $post->author);
        self::assertSame('Gokalp', $post->author->name);
        self::assertCount(2, $post->comments);
    }

    public function testManyToManyViaPivot(): void
    {
        $posts = $this->orm->query(Post::class)->orderBy('id')->with('tags')->list();

        self::assertSame(['php', 'orm'], array_map(fn (Tag $t) => $t->name, $posts[0]->tags));
        self::assertSame([], $posts[2]->tags);
    }

    public function testNestedWith(): void
    {
        // comment -> post -> author
        $comments = $this->orm->query(Comment::class)->orderBy('id')->with('post.author')->list();

        self::assertSame('Hello', $comments[0]->post->title);
        self::assertSame('Gokalp', $comments[0]->post->author->name);
    }
}
