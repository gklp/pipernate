<?php

declare(strict_types=1);

namespace Pipernate\Query;

/**
 * The WHERE-building surface shared by {@see Criteria} and the closure argument of
 * {@see whereAny()} / {@see whereAll()}. Accumulates a tree of conditions — leaf
 * {@see Condition}s and nested {@see ConditionGroup}s — into $conditions.
 *
 * Top-level conditions are ANDed together; OR (and explicit grouping) is
 * introduced with whereAny()/whereAll().
 */
trait BuildsConditions
{
    /** @var list<Condition|ConditionGroup> */
    protected array $conditions = [];

    /**
     * Add an ANDed comparison. Two forms:
     *
     *   where('status', 'active')     // equals shortcut
     *   where('age', '>=', 18)        // explicit operator (string or Operator enum)
     *
     * An unknown operator throws {@see \Pipernate\Exception\InvalidOperatorException}
     * — there is no silent fallback to "=".
     */
    public function where(string $column, mixed $operatorOrValue, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            return $this->addComparison($column, Operator::Eq, $operatorOrValue);
        }

        /** @var Operator|string $operatorOrValue */
        return $this->addComparison($column, Operator::coerce($operatorOrValue), $value);
    }

    public function whereGt(string $column, mixed $value): static
    {
        return $this->addComparison($column, Operator::Gt, $value);
    }

    public function whereGte(string $column, mixed $value): static
    {
        return $this->addComparison($column, Operator::Gte, $value);
    }

    public function whereLt(string $column, mixed $value): static
    {
        return $this->addComparison($column, Operator::Lt, $value);
    }

    public function whereLte(string $column, mixed $value): static
    {
        return $this->addComparison($column, Operator::Lte, $value);
    }

    public function whereNot(string $column, mixed $value): static
    {
        return $this->addComparison($column, Operator::NotEq, $value);
    }

    public function whereNull(string $column): static
    {
        $this->conditions[] = Condition::null($column);

        return $this;
    }

    public function whereNotNull(string $column): static
    {
        $this->conditions[] = Condition::notNull($column);

        return $this;
    }

    /**
     * @param list<mixed> $values
     */
    public function in(string $column, array $values): static
    {
        $this->conditions[] = Condition::in($column, $values);

        return $this;
    }

    /**
     * @param list<mixed> $values
     */
    public function notIn(string $column, array $values): static
    {
        $this->conditions[] = Condition::notIn($column, $values);

        return $this;
    }

    /** Inclusive range: `column BETWEEN ? AND ?`. */
    public function between(string $column, mixed $min, mixed $max): static
    {
        $this->conditions[] = Condition::between($column, $min, $max);

        return $this;
    }

    public function notBetween(string $column, mixed $min, mixed $max): static
    {
        $this->conditions[] = Condition::notBetween($column, $min, $max);

        return $this;
    }

    public function like(string $column, string $pattern): static
    {
        $this->conditions[] = Condition::like($column, $pattern);

        return $this;
    }

    public function notLike(string $column, string $pattern): static
    {
        $this->conditions[] = Condition::notLike($column, $pattern);

        return $this;
    }

    /**
     * Add an OR group: the conditions built inside the closure are combined with
     * OR, and the group as a whole is ANDed into the surrounding WHERE.
     *
     *   ->whereAny(fn ($q) => $q->where('role', 'admin')->whereGte('age', 65))
     *   // ( role = ? OR age >= ? )
     *
     * @param callable(ConditionGroupBuilder): mixed $group
     */
    public function whereAny(callable $group): static
    {
        return $this->addGroup(ConditionGroup::OR, $group);
    }

    /**
     * Add an AND group (mainly for nesting/clarity or to sit inside a whereAny).
     *
     * @param callable(ConditionGroupBuilder): mixed $group
     */
    public function whereAll(callable $group): static
    {
        return $this->addGroup(ConditionGroup::AND, $group);
    }

    private function addComparison(string $column, Operator $operator, mixed $value): static
    {
        $this->conditions[] = Condition::comparison($column, $operator->value, $value);

        return $this;
    }

    /**
     * @param 'AND'|'OR'                              $combinator
     * @param callable(ConditionGroupBuilder): mixed  $group
     */
    private function addGroup(string $combinator, callable $group): static
    {
        $builder = new ConditionGroupBuilder();
        $group($builder);

        $children = $builder->conditions();
        if ($children !== []) {   // an empty group is a no-op
            $this->conditions[] = new ConditionGroup($combinator, $children);
        }

        return $this;
    }
}
