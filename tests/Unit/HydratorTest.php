<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Model\Hydrator;
use Pipernate\Tests\Fixtures\User;

final class HydratorTest extends TestCase
{
    public function testHydrateCoercesStringRowsToDeclaredTypes(): void
    {
        // Simulate a driver that returns everything as strings (SQLite-style).
        $rows = [
            ['id' => '7', 'name' => 'Gokalp', 'status' => 'active', 'age' => '31', 'active' => '1', 'nickname' => null],
        ];

        $users = (new Hydrator())->hydrateAll($rows, User::class);

        self::assertCount(1, $users);
        $user = $users[0];
        self::assertInstanceOf(User::class, $user);
        self::assertSame(7, $user->id);
        self::assertSame('Gokalp', $user->name);
        self::assertSame(31, $user->age);
        self::assertTrue($user->active);
        self::assertNull($user->nickname);
    }

    public function testHydrateAllOnEmptyReturnsEmptyList(): void
    {
        self::assertSame([], (new Hydrator())->hydrateAll([], User::class));
    }

    public function testUnknownColumnsAreIgnored(): void
    {
        $rows = [['name' => 'Mike', 'extra_column' => 'ignored']];

        $user = (new Hydrator())->hydrateAll($rows, User::class)[0];

        self::assertSame('Mike', $user->name);
    }

    /**
     * @dataProvider boolRepresentations
     */
    public function testBoolCoercionAcrossDrivers(mixed $stored, bool $expected): void
    {
        $rows = [['name' => 'x', 'active' => $stored]];

        $user = (new Hydrator())->hydrateAll($rows, User::class)[0];

        self::assertSame($expected, $user->active);
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function boolRepresentations(): iterable
    {
        // Postgres
        yield "pg 't'" => ['t', true];
        yield "pg 'f'" => ['f', false];         // (bool) 'f' would wrongly be true
        // MySQL / SQLite
        yield 'int 1' => [1, true];
        yield 'int 0' => [0, false];
        yield "string '1'" => ['1', true];
        yield "string '0'" => ['0', false];
        // Real bools
        yield 'true' => [true, true];
        yield 'false' => [false, false];
    }
}
