<?php

declare(strict_types=1);

namespace Druckling\Model;

/**
 * One page of a cursor-paginated list. `$data` is this page; iterating the page
 * walks every item across all following pages, fetching them as needed.
 *
 * @template T
 * @implements \IteratorAggregate<int, T>
 */
final class CursorPage implements \IteratorAggregate
{
    /** @var \Closure(string): CursorPage<T> */
    private readonly \Closure $fetchPage;

    /**
     * @param list<T> $data
     * @param callable(string): CursorPage<T> $fetchPage Loads the page that starts at the given cursor.
     */
    public function __construct(
        public readonly array $data,
        public readonly ?string $nextCursor,
        callable $fetchPage,
    ) {
        $this->fetchPage = \Closure::fromCallable($fetchPage);
    }

    public function hasNextPage(): bool
    {
        return $this->nextCursor !== null && $this->nextCursor !== '';
    }

    /**
     * @return CursorPage<T>|null
     */
    public function nextPage(): ?self
    {
        return $this->hasNextPage() ? ($this->fetchPage)((string) $this->nextCursor) : null;
    }

    /**
     * @return \Generator<int, T>
     */
    public function getIterator(): \Generator
    {
        $page = $this;
        $index = 0;
        while ($page !== null) {
            foreach ($page->data as $item) {
                yield $index++ => $item;
            }
            $page = $page->nextPage();
        }
    }
}
