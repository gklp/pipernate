<?php

declare(strict_types=1);

namespace Pipernate\Model;

use Pipernate\Exception\ModelException;
use Pipernate\Model\Attributes\Cast;
use Pipernate\Model\Attributes\Id;
use Pipernate\Model\Attributes\ManyToMany;
use Pipernate\Model\Attributes\ManyToOne;
use Pipernate\Model\Attributes\OneToMany;
use Pipernate\Model\Attributes\OneToOne;
use Pipernate\Model\Attributes\Table;
use Pipernate\Model\Attributes\Timestamps;
use Pipernate\Model\Cast\Caster;
use Pipernate\Model\Cast\CasterFactory;
use Pipernate\Model\Relation\RelationMetadata;
use Pipernate\Model\Relation\RelationType;
use ReflectionClass;
use ReflectionProperty;

/**
 * Builds and caches {@see ModelMetadata} from model class reflection.
 */
final class MetadataRegistry
{
    /** @var array<class-string, ModelMetadata> */
    private static array $cache = [];

    /**
     * @param class-string $class
     */
    public static function for(string $class): ModelMetadata
    {
        return self::$cache[$class] ??= self::build($class);
    }

    /** For tests: drop the cache. */
    public static function clear(): void
    {
        self::$cache = [];
    }

    /**
     * @param class-string $class
     */
    private static function build(string $class): ModelMetadata
    {
        if (!class_exists($class)) {
            throw ModelException::classNotFound($class);
        }
        if (!is_subclass_of($class, Model::class)) {
            throw ModelException::notAModel($class);
        }

        $reflection = new ReflectionClass($class);

        $table = self::resolveTable($reflection);
        [$properties, $primaryKey] = self::resolveColumns($reflection);
        $casters = self::resolveCasters($properties);
        $relations = self::resolveRelations($reflection);
        [$createdAt, $updatedAt] = self::resolveTimestamps($reflection);

        return new ModelMetadata(
            $class,
            $table,
            $primaryKey,
            $properties,
            $relations,
            $casters,
            $createdAt,
            $updatedAt,
        );
    }

    /**
     * @param ReflectionClass<Model> $reflection
     * @return array{?string, ?string} [createdAt, updatedAt] column names, or nulls
     */
    private static function resolveTimestamps(ReflectionClass $reflection): array
    {
        $attributes = $reflection->getAttributes(Timestamps::class);
        if ($attributes === []) {
            return [null, null];
        }
        $ts = $attributes[0]->newInstance();

        return [$ts->createdAt, $ts->updatedAt];
    }

    /**
     * @param array<string, ReflectionProperty> $properties
     * @return array<string, Caster>
     */
    private static function resolveCasters(array $properties): array
    {
        $casters = [];
        foreach ($properties as $column => $property) {
            $attributes = $property->getAttributes(Cast::class);
            $caster = $attributes !== []
                ? CasterFactory::forType($attributes[0]->newInstance()->type)
                : CasterFactory::infer($property);

            if ($caster !== null) {
                $casters[$column] = $caster;
            }
        }

        return $casters;
    }

    /**
     * @param ReflectionClass<Model> $reflection
     */
    private static function resolveTable(ReflectionClass $reflection): string
    {
        $attributes = $reflection->getAttributes(Table::class);
        if ($attributes !== []) {
            return $attributes[0]->newInstance()->name;
        }

        return self::toSnakeCase($reflection->getShortName());
    }

    /**
     * @param ReflectionClass<Model> $reflection
     * @return array{array<string, ReflectionProperty>, ?string}
     */
    private static function resolveColumns(ReflectionClass $reflection): array
    {
        $properties = [];
        $primaryKey = null;
        $idByConvention = null;

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || self::isRelationProperty($property)) {
                continue;
            }

            $column = $property->getName();
            $properties[$column] = $property;

            if ($property->getAttributes(Id::class) !== []) {
                $primaryKey = $column;
            }
            if ($column === 'id') {
                $idByConvention = $column;
            }
        }

        return [$properties, $primaryKey ?? $idByConvention];
    }

    /**
     * @param ReflectionClass<Model> $reflection
     * @return array<string, RelationMetadata>
     */
    private static function resolveRelations(ReflectionClass $reflection): array
    {
        $relations = [];

        // Relation properties are usually protected, so scan every property.
        foreach ($reflection->getProperties() as $property) {
            if ($property->isStatic()) {
                continue;
            }
            $relation = self::relationFor($property);
            if ($relation !== null) {
                $relations[$relation->name] = $relation;
            }
        }

        return $relations;
    }

    private static function isRelationProperty(ReflectionProperty $property): bool
    {
        return $property->getAttributes(ManyToOne::class) !== []
            || $property->getAttributes(OneToMany::class) !== []
            || $property->getAttributes(OneToOne::class) !== []
            || $property->getAttributes(ManyToMany::class) !== [];
    }

    private static function relationFor(ReflectionProperty $property): ?RelationMetadata
    {
        $name = $property->getName();

        if (($attrs = $property->getAttributes(ManyToOne::class)) !== []) {
            $a = $attrs[0]->newInstance();

            return new RelationMetadata($name, RelationType::ManyToOne, $a->target, $a->foreignKey, $a->ownerKey);
        }
        if (($attrs = $property->getAttributes(OneToMany::class)) !== []) {
            $a = $attrs[0]->newInstance();

            return new RelationMetadata($name, RelationType::OneToMany, $a->target, $a->foreignKey, $a->localKey);
        }
        if (($attrs = $property->getAttributes(OneToOne::class)) !== []) {
            $a = $attrs[0]->newInstance();

            return new RelationMetadata($name, RelationType::OneToOne, $a->target, $a->foreignKey, $a->localKey);
        }
        if (($attrs = $property->getAttributes(ManyToMany::class)) !== []) {
            $a = $attrs[0]->newInstance();

            return new RelationMetadata(
                name: $name,
                type: RelationType::ManyToMany,
                target: $a->target,
                foreignKey: '',                 // unused for many-to-many
                referencedKey: $a->localKey,
                pivotTable: $a->pivotTable,
                foreignPivotKey: $a->foreignPivotKey,
                relatedPivotKey: $a->relatedPivotKey,
                relatedKey: $a->relatedKey,
            );
        }

        return null;
    }

    private static function toSnakeCase(string $name): string
    {
        $snake = preg_replace('/(?<!^)[A-Z]/', '_$0', $name) ?? $name;

        return strtolower($snake);
    }
}
