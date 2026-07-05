<?php

declare(strict_types=1);

namespace Pipernate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pipernate\Exception\InvalidOperatorException;
use Pipernate\Query\Operator;

final class OperatorTest extends TestCase
{
    /**
     * @dataProvider validOperators
     */
    public function testCoerceMapsStringsToCases(string $input, Operator $expected): void
    {
        self::assertSame($expected, Operator::coerce($input));
    }

    /**
     * @return iterable<string, array{string, Operator}>
     */
    public static function validOperators(): iterable
    {
        yield 'eq' => ['=', Operator::Eq];
        yield 'eq double' => ['==', Operator::Eq];
        yield 'neq bang' => ['!=', Operator::NotEq];
        yield 'neq angle' => ['<>', Operator::NotEq];
        yield 'lt' => ['<', Operator::Lt];
        yield 'lte' => ['<=', Operator::Lte];
        yield 'gt' => ['>', Operator::Gt];
        yield 'gte' => ['>=', Operator::Gte];
        yield 'padded' => ['  >=  ', Operator::Gte];
    }

    public function testCoercePassesThroughEnum(): void
    {
        self::assertSame(Operator::Gte, Operator::coerce(Operator::Gte));
    }

    public function testUnknownOperatorThrowsInsteadOfSilentlyDefaulting(): void
    {
        $this->expectException(InvalidOperatorException::class);
        Operator::coerce('=>'); // a classic typo that v1 silently turned into "="
    }
}
