<?php

declare(strict_types=1);

namespace Pipernate\Model;

use Pipernate\Exception\ModelException;
use Pipernate\Model\Cast\Caster;
use Pipernate\Model\Relation\RelationMetadata;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Immutable mapping description for one model class: its table name, primary-key
 * column, and the reflection handles for its mapped columns.
 *
 * Build instances via {@see MetadataRegistry::for()} which caches them.
 */
final class ModelMetadata
{
    /**
     * @param class-string<Model>               $class
     * @param array<string, ReflectionProperty> $properties column name => property
     * @param array<string, RelationMetadata>   $relations  relation name => metadata
     * @param array<string, Caster>             $casters    column name => caster
     */
    public function __construct(
        public readonly string $class,
        public readonly string $table,
        public readonly ?string $primaryKey,
        private readonly array $properties,
        private readonly array $relations = [],
        private readonly array $casters = [],
        public readonly ?string $createdAtColumn = null,
        public readonly ?string $updatedAtColumn = null,
    ) {
    }

    public function caster(string $column): ?Caster
    {
        return $this->casters[$column] ?? null;
    }

    public function hasTimestamps(): bool
    {
        return $this->updatedAtColumn !== null;
    }

    /**
     * Stamp the timestamp columns on a model: both on insert, only updated_at on
     * update. A datetime-cast column receives a DateTimeImmutable; a plain string
     * column receives a formatted string.
     */
    public function applyTimestamps(Model $model, \DateTimeImmutable $now): void
    {
        // updated_at is always touched; created_at only if not already set.
        $this->stamp($model, $this->updatedAtColumn, $now, force: true);
        $this->stamp($model, $this->createdAtColumn, $now, force: false);
    }

    private function stamp(Model $model, ?string $column, \DateTimeImmutable $now, bool $force): void
    {
        if ($column === null || !isset($this->properties[$column])) {
            return;
        }
        $property = $this->properties[$column];
        if (!$force && $property->isInitialized($model)) {
            return; // keep an explicitly-set created_at
        }

        $value = isset($this->casters[$column]) ? $now : $now->format(Cast\DateTimeCaster::FORMAT);
        $property->setValue($model, $value);
    }

    /**
     * @return list<string>
     */
    public function columns(): array
    {
        return array_keys($this->properties);
    }

    /**
     * @return array<string, RelationMetadata>
     */
    public function relations(): array
    {
        return $this->relations;
    }

    public function hasRelation(string $name): bool
    {
        return isset($this->relations[$name]);
    }

    public function relation(string $name): ?RelationMetadata
    {
        return $this->relations[$name] ?? null;
    }

    /**
     * Read a column's value from an instance, or null if the column is unknown
     * or not initialized.
     */
    public function columnValue(Model $model, string $column): mixed
    {
        $property = $this->properties[$column] ?? null;
        if ($property === null) {
            return null;
        }

        return $property->isInitialized($model) ? $property->getValue($model) : null;
    }

    /**
     * The primary key column, or throw if this model has none.
     */
    public function requirePrimaryKey(): string
    {
        return $this->primaryKey ?? throw ModelException::noPrimaryKey($this->class);
    }

    /**
     * Extract the initialized column values of a model instance.
     *
     * Uses ReflectionProperty::isInitialized() rather than empty(), so falsy but
     * meaningful values (0, false, "0", null) are preserved; only never-assigned
     * typed properties are skipped.
     *
     * @return array<string, mixed>
     */
    public function extract(Model $model): array
    {
        $values = [];
        foreach ($this->properties as $column => $property) {
            if (!$property->isInitialized($model)) {
                continue;
            }
            $value = $property->getValue($model);
            $caster = $this->casters[$column] ?? null;
            $values[$column] = ($caster !== null && $value !== null) ? $caster->toDatabase($value) : $value;
        }

        return $values;
    }

    /**
     * The primary-key value of an instance, or null when unset.
     */
    public function primaryKeyValue(Model $model): mixed
    {
        $pk = $this->requirePrimaryKey();
        $property = $this->properties[$pk];

        return $property->isInitialized($model) ? $property->getValue($model) : null;
    }

    /**
     * Write a value into the primary-key property (e.g. a freshly generated
     * auto-increment id after INSERT), coercing to int when the property is int.
     */
    public function setPrimaryKeyValue(Model $model, mixed $value): void
    {
        $property = $this->properties[$this->requirePrimaryKey()];
        $type = $property->getType();
        if ($type instanceof ReflectionNamedType && $type->getName() === 'int' && (is_string($value) || is_int($value) || is_float($value))) {
            $value = (int) $value;
        }
        $property->setValue($model, $value);
    }
}
