<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Generator\ModelClassPrinter;

final class ModelClassPrinterTest extends TestCase
{
    public function testRendersTypedModelWithIdAndTable(): void
    {
        $source = (new ModelClassPrinter())->render(
            table: 'users',
            className: 'Users',
            namespace: 'App\\Models',
            columns: [
                ['name' => 'id', 'type' => 'int', 'primary' => true],
                ['name' => 'name', 'type' => 'string', 'primary' => false],
                ['name' => 'active', 'type' => 'bool', 'primary' => false],
                ['name' => 'nickname', 'type' => '?string', 'primary' => false],
            ],
        );

        $expected = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Models;

        use Pipernate\Model\Attributes\Id;
        use Pipernate\Model\Attributes\Table;
        use Pipernate\Model\Model;

        #[Table('users')]
        final class Users extends Model
        {
            #[Id]
            public int $id;
            public string $name;
            public bool $active;
            public ?string $nickname;
        }

        PHP;

        self::assertSame($expected, $source);
    }

    public function testGeneratedSourceIsValidPhp(): void
    {
        $source = (new ModelClassPrinter())->render(
            'blog_post',
            'BlogPost',
            'App\\Models',
            [['name' => 'id', 'type' => 'int', 'primary' => true]],
        );

        // php -l over the rendered source: it must parse.
        $tmp = tempnam(sys_get_temp_dir(), 'pn_gen_') . '.php';
        file_put_contents($tmp, $source);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp), $out, $code);
        @unlink($tmp);

        self::assertSame(0, $code, implode("\n", $out));
    }

    public function testOmitsIdImportWhenNoPrimaryKey(): void
    {
        $source = (new ModelClassPrinter())->render(
            'logs',
            'Logs',
            'App\\Models',
            [['name' => 'message', 'type' => 'string', 'primary' => false]],
        );

        self::assertStringNotContainsString('use Pipernate\\Model\\Attributes\\Id;', $source);
        self::assertStringNotContainsString('#[Id]', $source);
    }
}
