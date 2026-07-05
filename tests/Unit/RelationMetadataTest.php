<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Model\Relation\RelationType;
use Pipernate\Tests\Fixtures\Comment;
use Pipernate\Tests\Fixtures\Post;
use Pipernate\Tests\Fixtures\User;

final class RelationMetadataTest extends TestCase
{
    protected function setUp(): void
    {
        MetadataRegistry::clear();
    }

    public function testRelationsAreDiscovered(): void
    {
        $relations = MetadataRegistry::for(Post::class)->relations();

        self::assertSame(['author', 'comments', 'tags'], array_keys($relations));
        self::assertSame(RelationType::ManyToOne, $relations['author']->type);
        self::assertSame(RelationType::OneToMany, $relations['comments']->type);
        self::assertSame(RelationType::ManyToMany, $relations['tags']->type);
    }

    public function testManyToManyPivotFieldsAreResolved(): void
    {
        $tags = MetadataRegistry::for(Post::class)->relation('tags');

        self::assertNotNull($tags);
        self::assertSame('post_tag', $tags->pivotTable);
        self::assertSame('post_id', $tags->foreignPivotKey);   // pivot -> Post
        self::assertSame('tag_id', $tags->relatedPivotKey);    // pivot -> Tag
        self::assertSame('id', $tags->referencedKey);          // Post local key
        self::assertSame('id', $tags->relatedKey);             // Tag key
        self::assertTrue($tags->isCollection());
    }

    public function testManyToOneKeysAreResolved(): void
    {
        $author = MetadataRegistry::for(Post::class)->relation('author');

        self::assertNotNull($author);
        self::assertSame(User::class, $author->target);
        self::assertSame('user_id', $author->foreignKey);   // column on Post
        self::assertSame('id', $author->referencedKey);     // column on User
    }

    public function testOneToManyKeysAreResolved(): void
    {
        $comments = MetadataRegistry::for(Post::class)->relation('comments');

        self::assertNotNull($comments);
        self::assertSame(Comment::class, $comments->target);
        self::assertSame('post_id', $comments->foreignKey);  // column on Comment
        self::assertSame('id', $comments->referencedKey);    // column on Post
        self::assertTrue($comments->isCollection());
    }

    public function testRelationPropertiesAreNotColumns(): void
    {
        // author/comments must never leak into the column mapping.
        self::assertSame(['id', 'user_id', 'title'], MetadataRegistry::for(Post::class)->columns());
    }

    public function testModelWithoutRelationsHasNone(): void
    {
        self::assertSame([], MetadataRegistry::for(User::class)->relations());
        self::assertFalse(MetadataRegistry::for(User::class)->hasRelation('anything'));
    }
}
