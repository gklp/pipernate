<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Connection\Connection;
use Pipernate\Generator\ModelGenerator;

final class ModelGeneratorTest extends TestCase
{
    private Connection $connection;
    private ModelGenerator $generator;

    protected function setUp(): void
    {
        $this->connection = new Connection(Config::sqlite(':memory:'));
        $this->connection->execute(new \Pipernate\Sql\CompiledQuery(
            'CREATE TABLE blog_posts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title VARCHAR(200) NOT NULL,
                views INTEGER NOT NULL,
                rating REAL NULL,
                published BOOLEAN NOT NULL,
                summary TEXT NULL
            )',
        ));
        $this->generator = new ModelGenerator($this->connection);
    }

    public function testTablesListsSqliteTables(): void
    {
        self::assertSame(['blog_posts'], $this->generator->tables());
    }

    public function testGenerateFromSqliteSchema(): void
    {
        $source = $this->generator->generate('', 'blog_posts', 'App\\Models');

        self::assertStringContainsString('final class BlogPosts extends Model', $source);
        self::assertStringContainsString("#[Table('blog_posts')]", $source);
        self::assertStringContainsString('#[Id]', $source);
        self::assertStringContainsString('public int $id;', $source);
        self::assertStringContainsString('public string $title;', $source);       // VARCHAR(200) NOT NULL
        self::assertStringContainsString('public int $views;', $source);
        self::assertStringContainsString('public ?float $rating;', $source);      // REAL NULL
        self::assertStringContainsString('public bool $published;', $source);     // BOOLEAN NOT NULL
        self::assertStringContainsString('public ?string $summary;', $source);    // TEXT NULL
    }

    public function testGenerateUnknownTableThrows(): void
    {
        $this->expectException(\Pipernate\Exception\PipernateException::class);
        $this->generator->generate('', 'nope', 'App\\Models');
    }
}
