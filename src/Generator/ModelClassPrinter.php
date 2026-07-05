<?php

declare(strict_types=1);

namespace Pipernate\Generator;

/**
 * Renders a typed Pipernate model class from a table description. Pure and
 * side-effect free (no DB, no filesystem) so it is trivially unit-testable.
 */
final class ModelClassPrinter
{
    /**
     * @param list<array{name: string, type: string, primary: bool}> $columns
     */
    public function render(string $table, string $className, string $namespace, array $columns): string
    {
        $hasPrimary = array_filter($columns, static fn (array $c): bool => $c['primary']) !== [];

        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            'namespace ' . $namespace . ';',
            '',
        ];

        if ($hasPrimary) {
            $lines[] = 'use Pipernate\\Model\\Attributes\\Id;';
        }
        $lines[] = 'use Pipernate\\Model\\Attributes\\Table;';
        $lines[] = 'use Pipernate\\Model\\Model;';
        $lines[] = '';
        $lines[] = "#[Table('" . $table . "')]";
        $lines[] = 'final class ' . $className . ' extends Model';
        $lines[] = '{';

        $body = [];
        foreach ($columns as $column) {
            if ($column['primary']) {
                $body[] = '    #[Id]';
            }
            $body[] = '    public ' . $column['type'] . ' $' . $column['name'] . ';';
        }
        $lines[] = implode("\n", $body);

        $lines[] = '}';
        $lines[] = '';

        return implode("\n", $lines);
    }
}
