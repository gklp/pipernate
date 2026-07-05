<?php

declare(strict_types=1);

namespace Pipernate\Model\Cast;

/**
 * Converts a property value between its PHP form and its database form. A null
 * value is always passed through unchanged by callers, so implementations only
 * handle non-null values.
 */
interface Caster
{
    public function toDatabase(mixed $value): mixed;

    public function fromDatabase(mixed $value): mixed;
}
