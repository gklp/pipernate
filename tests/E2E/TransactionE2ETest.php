<?php

declare(strict_types=1);

namespace Pipernate\Tests\E2E;

use PHPUnit\Framework\Attributes\Group;
use Pipernate\Pipernate;
use Pipernate\Tests\Fixtures\User;
use RuntimeException;

/**
 * Transactions against real MySQL/InnoDB: commit persists, an exception rolls
 * everything back, and nested savepoints roll back independently.
 */
#[Group('e2e')]
final class TransactionE2ETest extends E2ETestCase
{
    public function testCommitPersists(): void
    {
        $this->orm->transaction(function (Pipernate $orm): void {
            $orm->save($this->newUser('Gokalp'));
            $orm->save($this->newUser('Mikail'));
        });

        self::assertSame(2, $this->orm->query(User::class)->count());
    }

    public function testExceptionRollsBackOnInnoDb(): void
    {
        try {
            $this->orm->transaction(function (Pipernate $orm): void {
                $orm->save($this->newUser('Ghost'));
                throw new RuntimeException('abort');
            });
            self::fail('Expected RuntimeException');
        } catch (RuntimeException) {
        }

        self::assertSame(0, $this->orm->query(User::class)->count());
    }

    public function testNestedSavepointRollsBackInnerOnly(): void
    {
        $this->orm->transaction(function (Pipernate $orm): void {
            $orm->save($this->newUser('Outer'));
            try {
                $orm->transaction(function (Pipernate $orm): void {
                    $orm->save($this->newUser('Inner'));
                    throw new RuntimeException('inner');
                });
            } catch (RuntimeException) {
            }
        });

        $names = array_map(fn (User $u) => $u->name, $this->orm->query(User::class)->orderBy('name')->list());
        self::assertSame(['Outer'], $names);
    }

    private function newUser(string $name): User
    {
        $u = new User();
        $u->name = $name;
        $u->status = 'active';
        $u->age = 30;
        $u->active = true;
        $u->nickname = null;

        return $u;
    }
}
