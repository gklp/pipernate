<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\Article;
use Pipernate\Tests\Fixtures\Comment;
use Pipernate\Tests\Fixtures\Post;
use Pipernate\Tests\Fixtures\Status;
use Pipernate\Tests\Fixtures\Tag;
use Pipernate\Tests\Fixtures\User;
use Throwable;

/**
 * PostgreSQL end-to-end: exercises the pgsql-specific paths — RETURNING for the
 * generated id, boolean 't'/'f' binding + hydration, double-quoted identifiers
 * and LIMIT/OFFSET — plus criteria, aggregates and relations.
 *
 * Standalone (not on the shared MySQL base) because Postgres needs SERIAL/BOOLEAN
 * DDL. Skips when pdo_pgsql is missing or the server is unreachable.
 */
#[Group('e2e')]
final class PostgresE2ETest extends TestCase
{
    private Pipernate $orm;

    protected function setUp(): void
    {
        if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_pgsql not installed.');
        }

        MetadataRegistry::clear();

        $this->orm = new Pipernate(Config::postgres(
            host: getenv('PIPERNATE_PG_HOST') ?: '127.0.0.1',
            database: getenv('PIPERNATE_PG_DB') ?: 'pipernate_test',
            username: getenv('PIPERNATE_PG_USER') ?: 'postgres',
            password: getenv('PIPERNATE_PG_PASS') ?: '',
            port: (int) (getenv('PIPERNATE_PG_PORT') ?: 5433),
        ));

        try {
            $this->orm->execute('DROP TABLE IF EXISTS comments');
            $this->orm->execute('DROP TABLE IF EXISTS posts');
            $this->orm->execute('DROP TABLE IF EXISTS users');
            $this->orm->execute(
                'CREATE TABLE users (
                    id SERIAL PRIMARY KEY,
                    name VARCHAR(100) NOT NULL,
                    status VARCHAR(20) NOT NULL,
                    age INT NOT NULL,
                    active BOOLEAN NOT NULL,
                    nickname VARCHAR(100) NULL
                )',
            );
            $this->orm->execute('CREATE TABLE posts (id SERIAL PRIMARY KEY, user_id INT NOT NULL, title VARCHAR(200) NOT NULL)');
            $this->orm->execute('CREATE TABLE comments (id SERIAL PRIMARY KEY, post_id INT NOT NULL, body TEXT NOT NULL)');
            $this->orm->execute('DROP TABLE IF EXISTS post_tag');
            $this->orm->execute('DROP TABLE IF EXISTS tags');
            $this->orm->execute('CREATE TABLE tags (id SERIAL PRIMARY KEY, name VARCHAR(50) NOT NULL)');
            $this->orm->execute('CREATE TABLE post_tag (post_id INT NOT NULL, tag_id INT NOT NULL)');
        } catch (Throwable $e) {
            self::markTestSkipped('PostgreSQL not reachable for e2e: ' . $e->getMessage());
        }
    }

    public function testSaveReturnsGeneratedIdViaReturning(): void
    {
        $gokalp = $this->makeUser('Gokalp', 'active', 34, true);
        $mikail = $this->makeUser('Mikail', 'active', 33, true);

        self::assertSame(1, $gokalp->id);   // RETURNING wrote the SERIAL value back
        self::assertSame(2, $mikail->id);
    }

    public function testBooleanAndZeroRoundTrip(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);
        $this->makeUser('Zero', 'inactive', 0, false);

        $zero = $this->orm->query(User::class)->where('name', 'Zero')->single();
        self::assertSame(0, $zero->age);        // legacy empty() bug guard
        self::assertFalse($zero->active);       // 'f' -> false (not the (bool)'f' trap)

        $gokalp = $this->orm->query(User::class)->where('name', 'Gokalp')->single();
        self::assertTrue($gokalp->active);      // 't' -> true

        // Boolean used as a bound WHERE value.
        $activeNames = array_map(
            fn (User $u) => $u->name,
            $this->orm->query(User::class)->where('active', true)->list(),
        );
        self::assertSame(['Gokalp'], $activeNames);
    }

    public function testCriteriaWithLimitOffsetAndAggregates(): void
    {
        foreach (['Gokalp' => 34, 'Mikail' => 33, 'Ada' => 19, 'Zeynep' => 28] as $name => $age) {
            $this->makeUser($name, 'active', $age, true);
        }

        $page = $this->orm->query(User::class)->orderBy('age', 'DESC')->limit(1, 2)->list();
        self::assertSame(['Mikail', 'Zeynep'], array_map(fn (User $u) => $u->name, $page));

        self::assertSame(4, $this->orm->query(User::class)->count());
        self::assertSame(34, (int) $this->orm->query(User::class)->max('age'));
    }

    public function testRelationsEagerAndLazy(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);   // id 1
        $this->makeUser('Mikail', 'active', 33, true);   // id 2
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello'),(1,'World'),(2,'Merhaba')");
        $this->orm->execute("INSERT INTO comments (post_id,body) VALUES (1,'nice'),(1,'great'),(3,'selam')");

        $posts = $this->orm->query(Post::class)->orderBy('id')->with('author', 'comments')->list();
        self::assertSame('Gokalp', $posts[0]->author->name);
        self::assertSame(['nice', 'great'], array_map(fn (Comment $c) => $c->body, $posts[0]->comments));

        // Lazy on a separately fetched post.
        $post = $this->orm->query(Post::class)->where('id', 3)->single();
        self::assertSame('Mikail', $post->author->name);
    }

    public function testManyToManyAndNestedWith(): void
    {
        $this->makeUser('Gokalp', 'active', 34, true);   // id 1
        $this->orm->execute("INSERT INTO posts (user_id,title) VALUES (1,'Hello')");
        $this->orm->execute("INSERT INTO comments (post_id,body) VALUES (1,'nice')");
        $this->orm->execute("INSERT INTO tags (name) VALUES ('php'),('orm')");
        $this->orm->execute('INSERT INTO post_tag (post_id,tag_id) VALUES (1,1),(1,2)');

        // ManyToMany via pivot.
        $post = $this->orm->query(Post::class)->where('id', 1)->with('tags')->single();
        self::assertSame(['php', 'orm'], array_map(fn (Tag $t) => $t->name, $post->tags));

        // Nested: comment -> post -> author.
        $comment = $this->orm->query(Comment::class)->where('id', 1)->with('post.author')->single();
        self::assertSame('Gokalp', $comment->post->author->name);
    }

    public function testCastingAndBulkOnPostgres(): void
    {
        $this->orm->execute('DROP TABLE IF EXISTS articles');
        // JSON (not JSONB) preserves key order for a clean round-trip.
        $this->orm->execute('CREATE TABLE articles (id SERIAL PRIMARY KEY, title VARCHAR(200), meta JSON NOT NULL, status VARCHAR(20) NOT NULL, published_at TIMESTAMP NULL)');

        // Casting round-trip (json / enum / datetime) on real Postgres.
        $a = new Article();
        $a->title = 'Hello';
        $a->meta = ['tags' => ['php'], 'n' => 3];
        $a->status = Status::Active;
        $a->published_at = new DateTimeImmutable('2026-07-05 09:00:00');
        $this->orm->save($a);

        $loaded = $this->orm->query(Article::class)->where('id', $a->id)->single();
        self::assertSame(3, $loaded->meta['n']);
        self::assertSame(['php'], $loaded->meta['tags']);
        self::assertSame(Status::Active, $loaded->status);
        self::assertInstanceOf(DateTimeImmutable::class, $loaded->published_at);
        self::assertSame(1, $this->orm->query(Article::class)->where('status', Status::Active)->count());

        // Bulk insert + criteria delete.
        $b = new Article();
        $b->title = 'Second';
        $b->meta = [];
        $b->status = Status::Banned;
        $b->published_at = null;
        self::assertSame(1, $this->orm->saveAll([$b]));

        $this->orm->query(Article::class)->where('status', Status::Banned)->delete();
        self::assertSame(1, $this->orm->query(Article::class)->count());
    }

    public function testModelGeneratorOnRealPostgres(): void
    {
        // users table exists from setUp (SERIAL PK, BOOLEAN, nullable nickname).
        $generator = new \Pipernate\Generator\ModelGenerator($this->orm->connection());

        self::assertContains('users', $generator->tables());

        $source = $generator->generate('', 'users', 'App\\Models');
        self::assertStringContainsString('#[Id]', $source);
        self::assertStringContainsString('public int $id;', $source);          // SERIAL -> integer
        self::assertStringContainsString('public bool $active;', $source);     // BOOLEAN
        self::assertStringContainsString('public ?string $nickname;', $source); // NULLable
    }

    public function testUpsertOnRealPostgres(): void
    {
        $this->orm->execute('DROP TABLE IF EXISTS uniq_names');
        $this->orm->execute('CREATE TABLE uniq_names (id SERIAL PRIMARY KEY, name VARCHAR(100) UNIQUE)');

        $a = new \Pipernate\Tests\Fixtures\UniqName();
        $a->name = 'gokalp';
        $this->orm->upsert($a, by: ['name']);

        $b = new \Pipernate\Tests\Fixtures\UniqName();
        $b->name = 'gokalp';
        $this->orm->upsert($b, by: ['name']);   // ON CONFLICT (name) -> no second row

        self::assertSame(1, $this->orm->query(\Pipernate\Tests\Fixtures\UniqName::class)->count());
    }

    public function testTransactionRollbackOnPostgres(): void
    {
        try {
            $this->orm->transaction(function (Pipernate $orm): void {
                $orm->save($this->newUser('Ghost'));
                throw new \RuntimeException('abort');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, $this->orm->query(User::class)->count());
    }

    private function makeUser(string $name, string $status, int $age, bool $active): User
    {
        $u = $this->newUser($name, $status, $age, $active);

        return $this->orm->save($u);
    }

    private function newUser(string $name, string $status = 'active', int $age = 30, bool $active = true): User
    {
        $u = new User();
        $u->name = $name;
        $u->status = $status;
        $u->age = $age;
        $u->active = $active;
        $u->nickname = null;

        return $u;
    }
}
