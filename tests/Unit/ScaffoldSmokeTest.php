<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ScaffoldSmokeTest extends TestCase
{
    public function testAutoloadAndPhpVersion(): void
    {
        self::assertTrue(version_compare(PHP_VERSION, '8.2.0', '>='));
        self::assertTrue(extension_loaded('pdo_sqlite'));
    }
}
