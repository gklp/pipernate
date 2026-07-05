<?php

declare(strict_types=1);

namespace Pipernate\Model;

use Pipernate\Exception\RelationException;

/**
 * Base class for all persistent models. Subclasses declare public typed
 * properties that map to table columns by name, and optional `protected` typed
 * properties carrying relation attributes (#[ManyToOne]/#[OneToMany]/#[OneToOne]).
 *
 * Unlike the legacy Model (which used get_object_vars + empty() and silently
 * dropped 0/false/"0" values), column extraction here is reflection-based and
 * distinguishes "not set" from "set to a falsy value".
 *
 * Relations are read like properties ($post->author); because they are declared
 * `protected`, external access routes through __get, which returns an eagerly
 * loaded value or lazily loads one when the ORM has attached a loader.
 */
abstract class Model
{
    /** @var array<string, mixed> loaded relation values, keyed by relation name */
    private array $__relations = [];

    private ?RelationLoader $__loader = null;

    /**
     * The values of the initialized, mapped columns of this instance.
     *
     * Uninitialized typed properties are omitted (so INSERT lets the DB apply
     * defaults / auto-increment), but explicit 0, false, "0" and null are kept.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return MetadataRegistry::for(static::class)->extract($this);
    }

    /**
     * Relation accessor. Fires for the protected relation properties when read
     * from outside the class.
     */
    public function __get(string $name): mixed
    {
        $metadata = MetadataRegistry::for(static::class);
        if (!$metadata->hasRelation($name)) {
            throw RelationException::unknown(static::class, $name);
        }

        if (array_key_exists($name, $this->__relations)) {
            return $this->__relations[$name];
        }

        if ($this->__loader === null) {
            throw RelationException::notLoadable(static::class, $name);
        }

        // Lazy-load just this model; loadInto() populates $__relations via setRelation().
        $this->__loader->loadInto([$this], $name);

        return $this->__relations[$name] ?? null;
    }

    public function __isset(string $name): bool
    {
        return MetadataRegistry::for(static::class)->hasRelation($name);
    }

    /** @internal Used by the ORM/loader to populate a resolved relation. */
    public function setRelation(string $name, mixed $value): void
    {
        $this->__relations[$name] = $value;
    }

    /** @internal */
    public function hasLoadedRelation(string $name): bool
    {
        return array_key_exists($name, $this->__relations);
    }

    /** @internal Read a loaded relation without triggering a lazy load. */
    public function getLoadedRelation(string $name): mixed
    {
        return $this->__relations[$name] ?? null;
    }

    /** @internal Attaches the loader that powers lazy relation access. */
    public function setRelationLoader(RelationLoader $loader): void
    {
        $this->__loader = $loader;
    }
}
