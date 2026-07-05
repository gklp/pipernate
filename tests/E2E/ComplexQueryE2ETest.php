<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;

/**
 * End-to-end coverage for complex SQL the Criteria builder can't express — CTEs,
 * CASE expressions, GROUP BY/HAVING, and window functions — run through the
 * native-query API against real MySQL.
 */
#[Group('e2e')]
final class ComplexQueryE2ETest extends E2ETestCase
{
    public function testCteWithCaseBandingGroupByAndHaving(): void
    {
        $this->seedCohort();

        // CTE + CASE banding + GROUP BY + HAVING + aggregates, all in one query.
        $rows = $this->orm->sql(
            "WITH cohort AS (
                SELECT
                    age,
                    CASE
                        WHEN age >= 30 THEN 'senior'
                        WHEN age >= 18 THEN 'adult'
                        ELSE 'minor'
                    END AS band
                FROM users
            )
            SELECT band, COUNT(*) AS people, MAX(age) AS max_age, MIN(age) AS min_age
            FROM cohort
            GROUP BY band
            HAVING COUNT(*) >= 1
            ORDER BY max_age DESC",
        )->list();

        $byBand = [];
        foreach ($rows as $r) {
            $byBand[$r['band']] = $r;
        }

        self::assertSame(2, (int) $byBand['senior']['people']);  // 34, 33
        self::assertSame(34, (int) $byBand['senior']['max_age']);
        self::assertSame(2, (int) $byBand['adult']['people']);   // 28, 19
        self::assertSame(1, (int) $byBand['minor']['people']);   // 0
    }

    public function testWindowFunctionRanking(): void
    {
        $this->seedCohort();

        $ranked = $this->orm->sql(
            'SELECT name, age, RANK() OVER (ORDER BY age DESC) AS age_rank
             FROM users ORDER BY age_rank, name',
        )->list();

        self::assertSame('Gokalp', $ranked[0]['name']);
        self::assertSame(1, (int) $ranked[0]['age_rank']);
        self::assertSame('Zero', $ranked[array_key_last($ranked)]['name']);
    }

    public function testCorrelatedSubqueryAndAggregate(): void
    {
        $this->seedCohort();

        // Users older than the average age, via a scalar subquery.
        $rows = $this->orm->sql(
            'SELECT name, age FROM users
             WHERE age > (SELECT AVG(age) FROM users)
             ORDER BY age DESC',
        )->list();

        // avg of (34,33,28,19,0) = 22.8 -> 34, 33, 28
        self::assertSame(['Gokalp', 'Mikail', 'Zeynep'], array_map(fn (array $r) => $r['name'], $rows));
    }
}
