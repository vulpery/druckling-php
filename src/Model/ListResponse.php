<?php

declare(strict_types=1);

namespace Druckling\Model;

/**
 * An unpaginated list, e.g. templates or webhook endpoints.
 *
 * @template T
 * @implements \IteratorAggregate<int, T>
 */
final class ListResponse implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $data
     */
    public function __construct(public readonly array $data)
    {
    }

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    public function count(): int
    {
        return \count($this->data);
    }
}
