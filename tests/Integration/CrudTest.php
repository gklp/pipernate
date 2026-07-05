<?php

declare(strict_types=1);

namespace Pipernate\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Pipernate\Config;
use Pipernate\Exception\ModelException;
use Pipernate\Model\MetadataRegistry;
use Pipernate\Pipernate;
use Pipernate\Query\ReturnType;
use Pipernate\Tests\Fixtures\User;

final class CrudTest extends TestCase
{
    private Pipernate $orm;

    protected function setUp(): void
    {
        MetadataRegistry::clear();
        $this->orm = new Pipernate(Config::sqlite(':memory:'));
        // SQLite keeps a :memory: db alive per connection; run DDL on the same one.
        $this->orm->execute(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                status TEXT NOT NULL,
                age INTEGER NOT NULL,
                active INTEGER NOT NULL,
                nickname TEXT NULL
            )',
        );
    }

    private function seed(): void
    {
        foreach ([
            ['Gokalp', 'active', 34, true, 'gklp'],
            ['Mikail', 'active', 33, true, 'mike'],
            ['Ada', 'inactive', 19, false, null],
            ['Zero', 'active', 0, false, null],
        ] as [$name, $status, $age, $active, $nickname]) {
            $u = new User();
            $u->name = $name;
            $u->status = $status;
            $u->age = $age;
            $u->active = $active;
            $u->nickname = $nickname;
            $this->orm->save($u);
        }
    }

    public function testSaveWritesBackAutoIncrementId(): void
    {
        $u = new User();
        $u->name = 'Gokalp';
        $u->status = 'active';
        $u->age = 34;
        $u->active = true;
        $u->nickname = null;

        $returned = $this->orm->save($u);

        self::assertSame($u, $returned);
        self::assertSame(1, $u->id);
    }

    public function testFluentWhereChainAndHydration(): void
    {
        $this->seed();

        $users = $this->orm->query(User::class)
            ->where('status', 'active')
            ->where('age', '>=', 18)
            ->orderBy('age', 'DESC')
            ->list();

        self::assertCount(2, $users);
        self::assertContainsOnlyInstancesOf(User::class, $users);
        self::assertSame('Gokalp', $users[0]->name);
        self::assertSame(34, $users[0]->age);
        self::assertSame('Mikail', $users[1]->name);
    }

    public function testOperatorApiFormsAreEquivalent(): void
    {
        $this->seed();

        $names = fn (array $users): array => array_map(fn (User $u) => $u->name, $users);

        // 3-arg string operator
        $a = $this->orm->query(User::class)->where('age', '>=', 33)->orderBy('name')->list();
        // typed helper
        $b = $this->orm->query(User::class)->whereGte('age', 33)->orderBy('name')->list();
        // 3-arg Operator enum
        $c = $this->orm->query(User::class)->where('age', \Pipernate\Query\Operator::Gte, 33)->orderBy('name')->list();

        self::assertSame(['Gokalp', 'Mikail'], $names($a));
        self::assertSame($names($a), $names($b));
        self::assertSame($names($a), $names($c));
    }

    public function testTypedHelpersCoverEachOperator(): void
    {
        $this->seed();
        $names = fn (array $users): array => array_map(fn (User $u) => $u->name, $users);

        self::assertSame(['Gokalp'], $names($this->orm->query(User::class)->whereGt('age', 33)->list()));
        self::assertSame(['Ada', 'Zero'], $names($this->orm->query(User::class)->whereLt('age', 33)->orderBy('name')->list()));
        self::assertSame(['Ada'], $names($this->orm->query(User::class)->whereLte('age', 19)->whereGt('age', 0)->list()));
        self::assertSame(
            ['Ada', 'Gokalp', 'Mikail'],
            $names($this->orm->query(User::class)->whereNot('name', 'Zero')->orderBy('name')->list()),
        );
    }

    public function testUnknownOperatorThrows(): void
    {
        $this->expectException(\Pipernate\Exception\InvalidOperatorException::class);
        $this->orm->query(User::class)->where('age', '=>', 18)->list();
    }

    public function testZeroAgeRowSurvivesRoundTrip(): void
    {
        // The legacy empty() bug would have dropped age=0 on save; verify it persists.
        $this->seed();

        $zero = $this->orm->query(User::class)->where('name', 'Zero')->single();

        self::assertInstanceOf(User::class, $zero);
        self::assertSame(0, $zero->age);
        self::assertFalse($zero->active);
    }

    public function testLikeInAndWhereNull(): void
    {
        $this->seed();

        $likeGok = $this->orm->query(User::class)->like('name', 'Gok%')->list();
        self::assertCount(1, $likeGok);

        $inNames = $this->orm->query(User::class)->in('name', ['Ada', 'Mikail'])->orderBy('name')->list();
        self::assertSame(['Ada', 'Mikail'], array_map(fn (User $u) => $u->name, $inNames));

        $noNick = $this->orm->query(User::class)->whereNull('nickname')->orderBy('name')->list();
        self::assertSame(['Ada', 'Zero'], array_map(fn (User $u) => $u->name, $noNick));
    }

    public function testBetweenIsInclusive(): void
    {
        // Ages: Gokalp 34, Mikail 33, Ada 19, Zero 0.
        $this->seed();

        $names = array_map(
            fn (User $u) => $u->name,
            $this->orm->query(User::class)->between('age', 19, 33)->orderBy('name')->list(),
        );

        self::assertSame(['Ada', 'Mikail'], $names);   // 19 and 33 included, 34 and 0 excluded
    }

    public function testWhereAnyOrGroup(): void
    {
        // Ages: Gokalp 34, Mikail 33, Ada 19, Zero 0. Statuses: Ada inactive, rest active.
        $this->seed();
        $names = fn (array $u): array => array_map(fn (User $x) => $x->name, $u);

        // active AND (name = 'Ada' OR age >= 34)  -> Gokalp(34, active); Ada is inactive so excluded
        $r = $this->orm->query(User::class)
            ->where('status', 'active')
            ->whereAny(fn ($q) => $q->where('name', 'Ada')->whereGte('age', 34))
            ->orderBy('name')
            ->list();
        self::assertSame(['Gokalp'], $names($r));

        // (age <= 0 OR age >= 34)  -> Zero(0), Gokalp(34)
        $r = $this->orm->query(User::class)
            ->whereAny(fn ($q) => $q->whereLte('age', 0)->whereGte('age', 34))
            ->orderBy('name')
            ->list();
        self::assertSame(['Gokalp', 'Zero'], $names($r));
    }

    public function testNestedWhereAllInsideWhereAny(): void
    {
        $this->seed();
        $names = fn (array $u): array => array_map(fn (User $x) => $x->name, $u);

        // ( (status = 'inactive' AND age = 19) OR age >= 34 )  -> Ada, Gokalp
        $r = $this->orm->query(User::class)
            ->whereAny(fn ($q) => $q
                ->whereAll(fn ($q) => $q->where('status', 'inactive')->where('age', 19))
                ->whereGte('age', 34))
            ->orderBy('name')
            ->list();
        self::assertSame(['Ada', 'Gokalp'], $names($r));
    }

    public function testEmptyGroupIsNoOp(): void
    {
        $this->seed();

        // An empty whereAny adds nothing -> all rows.
        $count = $this->orm->query(User::class)->whereAny(fn ($q) => $q)->count();
        self::assertSame(4, $count);
    }

    public function testNegatedConditions(): void
    {
        // Statuses: Gokalp active, Mikail active, Ada inactive, Zero active.
        // Nicknames: Gokalp gklp, Mikail mike, Ada null, Zero null.
        $this->seed();

        $names = fn (array $users): array => array_map(fn (User $u) => $u->name, $users);

        // whereNotNull
        $withNick = $this->orm->query(User::class)->whereNotNull('nickname')->orderBy('name')->list();
        self::assertSame(['Gokalp', 'Mikail'], $names($withNick));

        // notIn
        $notThese = $this->orm->query(User::class)->notIn('name', ['Ada', 'Zero'])->orderBy('name')->list();
        self::assertSame(['Gokalp', 'Mikail'], $names($notThese));

        // notLike
        $notGok = $this->orm->query(User::class)->notLike('name', 'Gok%')->orderBy('name')->list();
        self::assertSame(['Ada', 'Mikail', 'Zero'], $names($notGok));

        // notBetween (ages outside 19..33 -> Gokalp 34, Zero 0)
        $outside = $this->orm->query(User::class)->notBetween('age', 19, 33)->orderBy('name')->list();
        self::assertSame(['Gokalp', 'Zero'], $names($outside));
    }

    public function testLimitAndOne(): void
    {
        $this->seed();

        $page = $this->orm->query(User::class)->orderBy('id')->limit(1, 2)->list();
        self::assertSame(['Mikail', 'Ada'], array_map(fn (User $u) => $u->name, $page));

        $missing = $this->orm->query(User::class)->where('name', 'Nobody')->single();
        self::assertNull($missing);
    }

    public function testAsArrayReturnType(): void
    {
        $this->seed();

        $rows = $this->orm->query(User::class)->where('name', 'Gokalp')->asArray()->list();

        self::assertIsArray($rows[0]);
        self::assertSame('Gokalp', $rows[0]['name']);
    }

    public function testAggregates(): void
    {
        $this->seed();

        self::assertSame(4, $this->orm->query(User::class)->count());
        self::assertSame(3, $this->orm->query(User::class)->where('status', 'active')->count());
        self::assertSame(86, $this->orm->query(User::class)->sum('age') + 0);
        self::assertSame(34, (int) $this->orm->query(User::class)->max('age'));
        self::assertSame(0, (int) $this->orm->query(User::class)->min('age'));
    }

    public function testFieldsProjectionAsArray(): void
    {
        $this->seed();

        $rows = $this->orm->query(User::class)
            ->fields('name', 'age')
            ->where('name', 'Ada')
            ->asArray()
            ->list();

        self::assertSame([['name' => 'Ada', 'age' => 19]], $rows);
    }

    public function testUpdateByPrimaryKey(): void
    {
        $this->seed();
        $ada = $this->orm->query(User::class)->where('name', 'Ada')->single();
        self::assertInstanceOf(User::class, $ada);

        $ada->status = 'active';
        $ada->age = 20;
        $affected = $this->orm->update($ada);

        self::assertSame(1, $affected);
        $reloaded = $this->orm->query(User::class)->where('id', $ada->id)->single();
        self::assertSame('active', $reloaded->status);
        self::assertSame(20, $reloaded->age);
    }

    public function testDeleteByPrimaryKey(): void
    {
        $this->seed();
        $zero = $this->orm->query(User::class)->where('name', 'Zero')->single();

        $affected = $this->orm->delete($zero);

        self::assertSame(1, $affected);
        self::assertSame(3, $this->orm->query(User::class)->count());
    }

    public function testSingleDoesNotMutateTheCriteria(): void
    {
        $this->seed();

        $criteria = $this->orm->query(User::class)->where('status', 'active')->orderBy('age', 'DESC');

        $first = $criteria->single();
        self::assertSame('Gokalp', $first->name);

        // Reusing the same builder must NOT carry the LIMIT 1 from single().
        $all = $criteria->list();
        self::assertCount(3, $all);   // Gokalp, Mikail, Zero are active
    }

    public function testExists(): void
    {
        $this->seed();

        self::assertTrue($this->orm->query(User::class)->where('name', 'Ada')->exists());
        self::assertFalse($this->orm->query(User::class)->where('name', 'Nobody')->exists());
    }

    public function testPaginate(): void
    {
        $this->seed();   // 4 users

        $page1 = $this->orm->query(User::class)->orderBy('name')->paginate(1, 3);
        self::assertSame(['Ada', 'Gokalp', 'Mikail'], array_map(fn (User $u) => $u->name, $page1->items));
        self::assertSame(4, $page1->total);
        self::assertSame(2, $page1->lastPage);
        self::assertTrue($page1->hasMore());

        $page2 = $this->orm->query(User::class)->orderBy('name')->paginate(2, 3);
        self::assertSame(['Zero'], array_map(fn (User $u) => $u->name, $page2->items));
        self::assertFalse($page2->hasMore());
    }

    public function testPaginateEmptyResult(): void
    {
        $this->seed();

        $page = $this->orm->query(User::class)->where('name', 'Nobody')->paginate(1, 10);

        self::assertSame([], $page->items);
        self::assertSame(0, $page->total);
        self::assertSame(1, $page->lastPage);
        self::assertFalse($page->hasMore());
    }

    public function testUpdateWithoutPrimaryKeyThrows(): void
    {
        $u = new User();
        $u->name = 'NoId';
        $u->status = 'active';
        $u->age = 1;
        $u->active = true;
        $u->nickname = null;

        $this->expectException(ModelException::class);
        $this->orm->update($u);
    }
}
