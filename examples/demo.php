<?php

declare(strict_types=1);

/**
 * Runnable tour of the Pipernate v2 fluent API. Uses an in-memory SQLite
 * database so it needs no setup:
 *
 *   php examples/demo.php
 *
 * To see caching against real memcached, start docker-compose and swap the
 * commented-out MemcachedCache line below.
 */

require __DIR__ . '/../vendor/autoload.php';

use Pipernate\Cache\ArrayCache;
use Pipernate\Config;
use Pipernate\Model\Attributes\Cast;
use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\ManyToMany;
use Pipernate\Model\Attributes\ManyToOne;
use Pipernate\Model\Attributes\OneToMany;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Attributes\Timestamps;
use Pipernate\Model\Model;
use Pipernate\Pipernate;

enum DemoStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}

#[Table('users')]
final class User extends Model
{
    #[Id]
    public int $id;
    public string $name;
    public string $status;
    public int $age;
    public bool $active;
    public ?string $nickname;
}

#[Table('posts')]
final class Post extends Model
{
    #[Id]
    public int $id;
    public int $user_id;
    public string $title;

    // Relation properties are protected: excluded from columns, lazy via __get.
    #[ManyToOne(User::class, foreignKey: 'user_id')]
    protected ?User $author = null;

    #[OneToMany(Comment::class, foreignKey: 'post_id')]
    protected array $comments = [];

    #[ManyToMany(Tag::class, pivotTable: 'post_tag', foreignPivotKey: 'post_id', relatedPivotKey: 'tag_id')]
    protected array $tags = [];
}

#[Table('comments')]
final class Comment extends Model
{
    #[Id]
    public int $id;
    public int $post_id;
    public string $body;

    #[ManyToOne(Post::class, foreignKey: 'post_id')]
    protected ?Post $post = null;
}

#[Table('tags')]
final class Tag extends Model
{
    #[Id]
    public int $id;
    public string $name;
}

#[Table('entries')]
#[Timestamps]
final class Entry extends Model
{
    #[Id]
    public int $id;
    public string $title;

    #[Cast('json')]
    public array $meta;

    public DemoStatus $status;          // backed enum -> cast inferred

    public string $created_at;
    public string $updated_at;
}

function heading(string $text): void
{
    echo "\n\033[1;36m» {$text}\033[0m\n";
}

// --- Boot ------------------------------------------------------------------

$cache = new ArrayCache();
// For real memcached (docker compose up -d):
// $cache = \Pipernate\Cache\MemcachedCache::connect('127.0.0.1', 11211);

$orm = new Pipernate(Config::sqlite(':memory:'), $cache);

$orm->execute(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        status TEXT NOT NULL,
        age INTEGER NOT NULL,
        active INTEGER NOT NULL,
        nickname TEXT NULL
    )',
);
$orm->execute('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, title TEXT NOT NULL)');
$orm->execute('CREATE TABLE comments (id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER NOT NULL, body TEXT NOT NULL)');
$orm->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$orm->execute('CREATE TABLE post_tag (post_id INTEGER NOT NULL, tag_id INTEGER NOT NULL)');
$orm->execute('CREATE TABLE entries (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, meta TEXT NOT NULL, status TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');

// --- Save (INSERT with id write-back) -------------------------------------

heading('save() — insert and get the generated id back');
foreach ([
    ['Gokalp', 'active', 34, true, 'gklp'],
    ['Mikail', 'active', 33, true, 'mike'],
    ['Ada', 'inactive', 19, false, null],
    ['Zero', 'active', 0, false, null], // age 0 — the legacy empty() bug dropped this
] as [$name, $status, $age, $active, $nickname]) {
    $u = new User();
    $u->name = $name;
    $u->status = $status;
    $u->age = $age;
    $u->active = $active;
    $u->nickname = $nickname;
    $orm->save($u);
    echo "  saved {$u->name} → id={$u->id}\n";
}

// --- Fluent read -----------------------------------------------------------

heading('fluent query — where / like / orderBy / limit');
$users = $orm->query(User::class)
    ->where('status', 'active')
    ->whereGte('age', 18)
    ->orderBy('age', 'DESC')
    ->limit(0, 10)
    ->cache(300)
    ->list();
foreach ($users as $u) {
    echo "  {$u->name}, age {$u->age}\n";
}

heading('age = 0 survived the round trip (legacy bug is fixed)');
$zero = $orm->query(User::class)->where('name', 'Zero')->single();
echo '  Zero->age = ' . var_export($zero->age, true) . "\n";

heading('whereNull / in');
$noNick = $orm->query(User::class)->whereNull('nickname')->orderBy('name')->list();
echo '  no nickname: ' . implode(', ', array_map(fn (User $u) => $u->name, $noNick)) . "\n";

// --- Aggregates ------------------------------------------------------------

heading('aggregates');
echo '  total users : ' . $orm->query(User::class)->count() . "\n";
echo '  active users: ' . $orm->query(User::class)->where('status', 'active')->count() . "\n";
echo '  avg? sum age: ' . ($orm->query(User::class)->sum('age') + 0) . "\n";
echo '  oldest age  : ' . $orm->query(User::class)->max('age') . "\n";

// --- Update / delete -------------------------------------------------------

heading('update() and delete() by primary key');
$ada = $orm->query(User::class)->where('name', 'Ada')->single();
$ada->status = 'active';
$orm->update($ada);
echo "  Ada is now {$orm->query(User::class)->where('id', $ada->id)->single()->status}\n";

$orm->delete($zero);
echo "  deleted Zero; remaining = {$orm->query(User::class)->count()}\n";

// --- Cache invalidation ----------------------------------------------------

heading('cache invalidation on write');
$cached = fn () => $orm->query(User::class)->where('status', 'active')->cache(300)->count();
echo "  active (cached)      : {$cached()}\n";
$newbie = new User();
$newbie->name = 'Newbie';
$newbie->status = 'active';
$newbie->age = 25;
$newbie->active = true;
$newbie->nickname = null;
$orm->save($newbie); // bumps the table version -> cache invalidated
echo "  active (after insert): {$cached()}\n";

// --- Native queries --------------------------------------------------------

heading('native query — raw SQL, hydrated to models');
$grownups = $orm->sql('SELECT * FROM users WHERE age >= ? ORDER BY age DESC', [18])
    ->asModel(User::class)
    ->list();
foreach ($grownups as $u) {
    echo "  {$u->name} ({$u->age})\n";
}

heading('native query — scalar');
$oldest = $orm->sql('SELECT MAX(age) FROM users')->scalar();
echo "  max age = {$oldest}\n";

heading('native query — cached + manual invalidation');
$activeCount = fn () => $orm->sql('SELECT COUNT(*) AS c FROM users WHERE status = ?', ['active'])
    ->cache(300, 'users')
    ->scalar();
echo "  active (cached)         : {$activeCount()}\n";
$orm->sql("INSERT INTO users (name, status, age, active) VALUES ('Native', 'active', 40, 1)")->run();
echo "  active (before invalidate): {$activeCount()}\n"; // still cached
$orm->invalidate('users');
echo "  active (after invalidate) : {$activeCount()}\n";

// --- Transactions ----------------------------------------------------------

heading('transaction — commit');
$orm->transaction(function (Pipernate $orm) {
    $u = new User();
    $u->name = 'TxUser';
    $u->status = 'active';
    $u->age = 50;
    $u->active = true;
    $u->nickname = null;
    $orm->save($u);
});
echo "  committed; total users = {$orm->query(User::class)->count()}\n";

heading('transaction — rollback on exception');
try {
    $orm->transaction(function (Pipernate $orm) {
        $u = new User();
        $u->name = 'Ghost';
        $u->status = 'active';
        $u->age = 99;
        $u->active = true;
        $u->nickname = null;
        $orm->save($u);
        throw new RuntimeException('nope');
    });
} catch (RuntimeException $e) {
    echo "  rolled back ({$e->getMessage()}); Ghost exists? ";
    echo ($orm->query(User::class)->where('name', 'Ghost')->single() === null ? 'no' : 'yes') . "\n";
}

// --- Relations -------------------------------------------------------------

// Seed a couple of posts + comments for the first two users.
foreach ([[1, 'Hello'], [1, 'World'], [2, 'Merhaba']] as [$userId, $title]) {
    $p = new Post();
    $p->user_id = $userId;
    $p->title = $title;
    $orm->save($p);
}
foreach ([[1, 'nice'], [1, 'great'], [3, 'selam']] as [$postId, $body]) {
    $c = new Comment();
    $c->post_id = $postId;
    $c->body = $body;
    $orm->save($c);
}

heading('relations — eager (with), no N+1');
$posts = $orm->query(Post::class)->orderBy('id')->with('author', 'comments')->list();
foreach ($posts as $p) {
    $commentBodies = implode(', ', array_map(fn (Comment $c) => $c->body, $p->comments)) ?: '—';
    echo "  \"{$p->title}\" by {$p->author->name}  [comments: {$commentBodies}]\n";
}

heading('relations — lazy (accessed on demand)');
$post = $orm->query(Post::class)->where('id', 1)->single();
echo "  post 1 author (lazy): {$post->author->name}\n";
echo "  post 1 comment count (lazy): " . count($post->comments) . "\n";

heading('relations — ManyToMany via pivot + nested with');
foreach (['php', 'orm', 'db'] as $tagName) {
    $t = new Tag();
    $t->name = $tagName;
    $orm->save($t);
}
$orm->execute('INSERT INTO post_tag (post_id, tag_id) VALUES (1, 1), (1, 2)'); // post 1 -> php, orm
$tagged = $orm->query(Post::class)->where('id', 1)->with('tags')->single();
echo '  post 1 tags: ' . implode(', ', array_map(fn (Tag $t) => $t->name, $tagged->tags)) . "\n";

// Nested: comment -> post -> author, all eager in constant queries.
$comment = $orm->query(Comment::class)->where('id', 1)->with('post.author')->single();
echo "  comment 1 -> post \"{$comment->post->title}\" -> author {$comment->post->author->name}\n";

// --- Casting + timestamps + soft delete + bulk ----------------------------

heading('casting + timestamps (auto)');
$entry = new Entry();
$entry->title = 'First';
$entry->meta = ['tags' => ['php', 'orm'], 'featured' => true];   // json cast
$entry->status = DemoStatus::Draft;                              // enum cast
$orm->save($entry);
echo "  saved; created_at auto = {$entry->created_at}\n";
$reloaded = $orm->query(Entry::class)->where('id', $entry->id)->single();
echo '  meta (json round-trip): ' . json_encode($reloaded->meta) . "\n";
echo '  status (enum): ' . $reloaded->status->value . "\n";

heading('bulk insert (saveAll — one statement)');
$batch = [];
foreach (['A', 'B', 'C'] as $t) {
    $e = new Entry();
    $e->title = $t;
    $e->meta = [];
    $e->status = DemoStatus::Published;
    $batch[] = $e;
}
$orm->saveAll($batch);
echo '  total entries: ' . $orm->query(Entry::class)->count() . "\n";

heading('criteria bulk update / delete');
$orm->query(Entry::class)->where('status', DemoStatus::Published->value)->update(['title' => 'renamed']);
echo '  renamed published: ' . $orm->query(Entry::class)->where('title', 'renamed')->count() . "\n";
$orm->query(Entry::class)->where('title', 'renamed')->delete();
echo '  remaining after bulk delete: ' . $orm->query(Entry::class)->count() . "\n";

echo "\n\033[1;32mDone.\033[0m\n";
