<?php

declare(strict_types=1);

namespace Pipernate\Model;

use ReflectionNamedType;
use ReflectionProperty;

/**
 * Turns raw result rows into model instances (or leaves them as arrays).
 *
 * Successor to the legacy ResultTransformer, minus its quirks: it always yields
 * a consistent list shape and never wraps results in a Java-style ArrayList.
 *
 * Scalar values are coerced to each property's declared type because some
 * drivers (SQLite, and MySQL in some modes) return everything as strings.
 */
final class Hydrator
{
    /**
     * @param list<array<string, mixed>> $rows
     * @param class-string<Model>        $class
     * @return list<Model>
     */
    public function hydrateAll(array $rows, string $class): array
    {
        $metadata = MetadataRegistry::for($class);

        return array_map(
            fn (array $row): Model => $this->hydrateOne($row, $class, $metadata),
            $rows,
        );
    }

    /**
     * @param array<string, mixed>    $row
     * @param class-string<Model>     $class
     */
    private function hydrateOne(array $row, string $class, ModelMetadata $metadata): Model
    {
        /** @var Model $model */
        $model = new $class();

        $reflection = new \ReflectionClass($class);
        foreach ($row as $column => $value) {
            if (!$reflection->hasProperty($column)) {
                continue;
            }
            $property = $reflection->getProperty($column);
            if ($property->isStatic() || !$property->isPublic()) {
                continue;
            }

            // A cast takes over the conversion; otherwise coerce to the scalar type.
            $caster = $metadata->caster($column);
            $converted = match (true) {
                $value === null => null,
                $caster !== null => $caster->fromDatabase($value),
                default => $this->coerce($value, $property),
            };
            $property->setValue($model, $converted);
        }

        return $model;
    }

    private function coerce(mixed $value, ReflectionProperty $property): mixed
    {
        if (!is_scalar($value)) {
            return $value; // null and non-scalars pass through untouched
        }

        $type = $property->getType();
        if (!$type instanceof ReflectionNamedType || !$type->isBuiltin()) {
            return $value;
        }

        return match ($type->getName()) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => $this->toBool($value),
            'string' => (string) $value,
            default => $value,
        };
    }

    /**
     * Coerce a driver's boolean representation to a real bool. Handles Postgres
     * 't'/'f', MySQL/SQLite 0/1 and their string forms. Plain (bool) would be
     * wrong here: (bool) 'f' is true.
     */
    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return !in_array($value, ['f', 'false', 'F', '0', 0, '', false], true);
    }
}
