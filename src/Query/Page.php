<?php

declare(strict_types=1);

namespace Pipernate\Query;

use Pipernate\Model\Model;

/**
 * One page of results from {@see Criteria::paginate()}, together with the
 * pagination bookkeeping a UI needs.
 */
final readonly class Page
{
    /**
     * @param list<Model>|list<array<string, mixed>> $items
     * @param int $total    total matching rows across all pages
     * @param int $page     current page (1-based)
     * @param int $perPage  page size
     * @param int $lastPage number of the last page (>= 1)
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
        public int $lastPage,
    ) {
    }

    public function hasMore(): bool
    {
        return $this->page < $this->lastPage;
    }
}
