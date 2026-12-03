<?php

declare(strict_types=1);

namespace Apify\Client\Resource;

use Apify\Client\Internal\HttpClientCore;
use Apify\Client\Internal\QueryParams;
use Apify\Client\Internal\ResourceContext;
use Apify\Client\Internal\TimeoutTiers;
use Apify\Client\Model\ActorStoreListItem;
use Apify\Client\Model\PaginationList;
use Apify\Client\Model\StoreSearchResult;
use Apify\Client\Options\StoreListOptions;
use Apify\Client\Options\StoreSearchOptions;
use Generator;

/** A client for browsing and searching the Apify Store ({@code GET /v2/store}). */
final class StoreCollectionClient
{
    private ResourceContext $ctx;

    /** @internal */
    public function __construct(HttpClientCore $http, string $baseUrl)
    {
        $this->ctx = ResourceContext::collection($http, $baseUrl, 'store');
    }

    /**
     * Returns a single page of Store Actors, in Store order. To find Actors by a text query, use {@see search()}.
     *
     * @return PaginationList<ActorStoreListItem>
     */
    public function list(?StoreListOptions $options = null, int|float|string|null $timeoutSecs = null): PaginationList
    {
        $params = new QueryParams();
        ($options ?? new StoreListOptions())->appendTo($params);
        return $this->ctx->listResource('', $params, static fn (array $d) => new ActorStoreListItem($d), $this->ctx->resolveTimeout($timeoutSecs, TimeoutTiers::TIER_MEDIUM));
    }

    /**
     * Lazily yields Store Actors in Store order. The {@code limit} option caps the total ({@code null} for all) and
     * {@code $chunkSize} sets the page size ({@code null} for the API's default).
     *
     * @return Generator<int,ActorStoreListItem>
     */
    public function iterate(?StoreListOptions $options = null, ?int $chunkSize = null, int|float|string|null $timeoutSecs = null): Generator
    {
        $options ??= new StoreListOptions();
        return ResourceContext::paginateOffset(
            $options->offset ?? 0,
            $options->limit,
            $chunkSize,
            fn (int $offset, ?int $pageLimit) => $this->list($options->withPagination($offset, $pageLimit), $timeoutSecs),
        );
    }

    /**
     * Returns the Actors that match a query best, ordered by relevance.
     *
     * The API answers a search with one page of at most 100 Actors. There is no next page, and it does not report
     * how many Actors match in total. A result holding as many Actors as {@see StoreSearchResult::getLimit()} can
     * therefore be cut off, so narrow the search with a more specific query or with the filters. A search cannot
     * be iterated. To go through the whole Store, use {@see iterate()}.
     */
    public function search(StoreSearchOptions $options, int|float|string|null $timeoutSecs = null): StoreSearchResult
    {
        $params = new QueryParams();
        $options->appendTo($params);
        return StoreSearchResult::fromPage(
            $this->ctx->getResourceRequired('', $params, $this->ctx->resolveTimeout($timeoutSecs, TimeoutTiers::TIER_MEDIUM)),
        );
    }
}
