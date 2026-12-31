<?php

declare(strict_types=1);

namespace TheKof;

use TheKof\Model\Model;

/**
 * One page of a list. Loop over it, or go on with next().
 *
 * @template-covariant T of Model
 *
 * @implements \IteratorAggregate<int, T>
 */
final readonly class Page implements \IteratorAggregate, \Countable
{
    /**
     * @internal
     *
     * @param list<T>                $items
     * @param int                    $total        of the whole list, not only of this page
     * @param string|null            $nextLink     null on the last page. Send it to a browser and come back with fromLink()
     * @param string|null            $previousLink null on the first page
     * @param \Closure(int): self<T> $load         gets another page of the same list
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $number,
        public int $perPage,
        public ?string $nextLink,
        public ?string $previousLink,
        private \Closure $load,
    ) {}

    /**
     * How many items are on this page. For the whole list see $total.
     */
    #[\Override]
    public function count(): int
    {
        return count($this->items);
    }

    /**
     * @return \Generator<int, T>
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        yield from $this->items;
    }

    /**
     * @return T|null
     */
    public function first(): ?Model
    {
        return array_first($this->items);
    }

    /**
     * @return self<T>|null null on the last page
     */
    public function next(): ?self
    {
        return $this->nextLink === null ? null : ($this->load)($this->number + 1);
    }

    /**
     * @return self<T>|null null on the first page
     */
    public function previous(): ?self
    {
        return $this->previousLink === null || $this->number <= 1 ? null : ($this->load)($this->number - 1);
    }
}
