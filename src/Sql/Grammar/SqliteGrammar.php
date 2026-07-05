<?php

declare(strict_types=1);

namespace Pipernate\Sql\Grammar;

final class SqliteGrammar extends Grammar
{
    protected function wrap(string $identifier): string
    {
        return '"' . $identifier . '"';
    }

    /**
     * @param list<mixed> $params
     * @param-out list<mixed> $params
     */
    protected function compileLimit(int $offset, int $count, array &$params): string
    {
        // SQLite spells it "LIMIT count OFFSET".
        $params[] = $count;
        $params[] = $offset;

        return 'LIMIT ? OFFSET ?';
    }

    /**
     * Older SQLite builds cap SQLITE_MAX_VARIABLE_NUMBER at 999; use that as the
     * universally safe budget.
     */
    public function maxBindParameters(): int
    {
        return 999;
    }
}
