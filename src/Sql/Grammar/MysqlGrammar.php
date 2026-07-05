<?php

declare(strict_types=1);

namespace Pipernate\Sql\Grammar;

final class MysqlGrammar extends Grammar
{
    protected function wrap(string $identifier): string
    {
        return '`' . $identifier . '`';
    }

    /**
     * MySQL's upsert form. The conflict target can't be specified — MySQL matches
     * against ANY unique index — so $conflictColumns is ignored. VALUES() is used
     * over the 8.0.19 alias syntax because MariaDB doesn't support the alias.
     *
     * @param array<string, mixed> $values
     * @param list<string>         $conflictColumns
     * @param list<string>         $updateColumns
     */
    public function compileUpsert(string $table, array $values, array $conflictColumns, array $updateColumns): \Pipernate\Sql\CompiledQuery
    {
        $insert = $this->compileInsert($table, $values);

        if ($updateColumns === []) {
            // Nothing to overwrite: self-assign one column ("do nothing" in MySQL).
            $updateColumns = [(string) array_key_first($values)];
            $sets = [$this->quoteIdentifier($updateColumns[0]) . ' = ' . $this->quoteIdentifier($updateColumns[0])];
        } else {
            $sets = array_map(
                fn (string $c): string => $this->quoteIdentifier($c) . ' = VALUES(' . $this->quoteIdentifier($c) . ')',
                $updateColumns,
            );
        }

        $sql = $insert->sql . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $sets);

        return new \Pipernate\Sql\CompiledQuery($sql, $insert->params);
    }

    /**
     * @param list<mixed> $params
     * @param-out list<mixed> $params
     */
    protected function compileLimit(int $offset, int $count, array &$params): string
    {
        $params[] = $offset;
        $params[] = $count;

        return 'LIMIT ?, ?';
    }
}
