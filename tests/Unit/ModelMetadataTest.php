<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Exception\ModelException;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Tests\Fixtures\BlogPost;
use Pipernate\Tests\Fixtures\User;

final class ModelMetadataTest extends TestCase
{
    protected function setUp(): void
    {
        MetadataRegistry::clear();
    }

    public function testTableAttributeWins(): void
    {
        self::assertSame('users', MetadataRegistry::for(User::class)->table);
    }

    public function testTableFallsBackToSnakeCase(): void
    {
        self::assertSame('blog_post', MetadataRegistry::for(BlogPost::class)->table);
    }

    public function testPrimaryKeyFromIdAttribute(): void
    {
        self::assertSame('id', MetadataRegistry::for(User::class)->primaryKey);
    }

    public function testPrimaryKeyFromIdConvention(): void
    {
        self::assertSame('id', MetadataRegistry::for(BlogPost::class)->primaryKey);
    }

    public function testColumnsListsAllPublicProperties(): void
    {
        self::assertSame(
            ['id', 'name', 'status', 'age', 'active', 'nickname'],
            MetadataRegistry::for(User::class)->columns(),
        );
    }

    public function testExtractKeepsFalsyButSetValuesAndSkipsUnset(): void
    {
        $user = new User();
        $user->name = 'Gokalp';
        $user->age = 0;          // falsy but meaningful
        $user->active = false;   // falsy but meaningful
        $user->status = '0';     // legacy empty() would have dropped this
        // id and nickname left unset

        self::assertSame(
            ['name' => 'Gokalp', 'status' => '0', 'age' => 0, 'active' => false],
            $user->toArray(),
        );
    }

    public function testExtractKeepsExplicitNull(): void
    {
        $user = new User();
        $user->name = 'Mike';
        $user->nickname = null;  // explicitly null must be persisted as NULL

        self::assertArrayHasKey('nickname', $user->toArray());
        self::assertNull($user->toArray()['nickname']);
    }

    public function testUnknownClassThrows(): void
    {
        $this->expectException(ModelException::class);
        /** @phpstan-ignore-next-line intentional bad class */
        MetadataRegistry::for('Pipernate\\Tests\\Fixtures\\Nope');
    }
}
