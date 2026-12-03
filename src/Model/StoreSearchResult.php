<?php

declare(strict_types=1);

namespace Apify\Client\Model;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * The single page of results of {@see \Apify\Client\Resource\StoreCollectionClient::search()}.
 *
 * The API fills the listing fields {@code total} and {@code offset} of a search with the number of Actors returned
 * and zero, whatever the query matches. This result leaves them out, as they would read as the number of matches
 * and a position to continue from.
 *
 * @implements IteratorAggregate<int,ActorStoreListItem>
 */
final class StoreSearchResult implements IteratorAggregate, Countable
{
    /**
     * @param list<ActorStoreListItem> $items
     */
    public function __construct(
        private array $items,
        private int $limit,
    ) {
    }

    /** Builds the result from a decoded Store response page. */
    public static function fromPage(mixed $data): self
    {
        $page = PaginationList::fromData($data, static fn (array $d) => new ActorStoreListItem($d));
        return new self($page->getItems(), $page->getLimit());
    }

    /**
     * The Actors matching the query, best match first.
     *
     * @return list<ActorStoreListItem>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * The maximum number of Actors the API allowed in this result: the requested limit, or the API's maximum when
     * none or a larger one was requested (with {@code includeInputSchema}, a limit above 10 is rejected). When the result holds that many Actors, more may match the query than
     * were returned, so narrow the search with a more specific query or with the filters.
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /** @return Traversable<int,ActorStoreListItem> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }
}
