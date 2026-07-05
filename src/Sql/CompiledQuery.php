<?php

declare(strict_types=1);

namespace Pipernate\Sql;

/**
 * A compiled SQL statement plus its bound parameters.
 *
 * Invariant: user values live ONLY in $params (as positional "?" placeholders in
 * $sql). Values are never interpolated into the SQL string. This is what makes
 * the whole query layer injection-safe — unlike the legacy string concatenation.
 */
final readonly class CompiledQuery
{
    /**
     * @param list<mixed> $params
     */
    public function __construct(
        public string $sql,
        public array $params = [],
    ) {
    }
}
