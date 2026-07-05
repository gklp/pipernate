<?php

declare(strict_types=1);

namespace Pipernate\Sql\Grammar;

final class PostgresGrammar extends Grammar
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
        // Postgres, like SQLite, spells it "LIMIT count OFFSET".
        $params[] = $count;
        $params[] = $offset;

        return 'LIMIT ? OFFSET ?';
    }

    /**
     * Postgres has no auto-increment/lastInsertId equivalent; the generated key
     * is read back with a RETURNING clause instead.
     */
    public function insertReturnsId(): bool
    {
        return true;
    }

    protected function compileReturning(?string $column): string
    {
        return $column === null ? '' : ' RETURNING ' . $this->quoteIdentifier($column);
    }
}
