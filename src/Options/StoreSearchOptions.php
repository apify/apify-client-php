<?php

declare(strict_types=1);

namespace Apify\Client\Options;

use Apify\Client\Internal\QueryParams;
use Apify\Client\Internal\StoreFilters;
use InvalidArgumentException;

/**
 * Options for searching Apify Store ({@code GET /v2/store} with {@code search}). The API answers a search
 * with one page of at most 100 Actors, so there is no {@code offset}. To go through the whole Store, use
 * {@see StoreListOptions}.
 */
final class StoreSearchOptions
{
    public function __construct(
        /** Text to search for. It cannot be empty, since the API answers an empty query with the Store listing. */
        public readonly string $search,
        /**
         * The maximum number of Actors. It defaults to 100, which is also the most the API returns: it reduces a
         * larger value to 100. With {@code includeInputSchema}, the default and the maximum are 10, and the API
         * rejects a larger value.
         */
        public readonly ?int $limit = null,
        /** Filter Actors by one or more comma-separated category IDs, such as {@code AI_AND_ML}. An Actor must match all of them. */
        public readonly ?string $category = null,
        /** Filter Actors by owner username. */
        public readonly ?string $username = null,
        /** Filters by pricing model ({@code FREE}, {@code PRICE_PER_DATASET_ITEM}, {@code PAY_PER_EVENT}). */
        public readonly ?string $pricingModel = null,
        /**
         * By default, the API leaves out Actors that are not safe to run automatically, such as Actors of developers
         * who have not verified their identity. If true, those Actors are included as well.
         */
        public readonly ?bool $includeUnrunnableActors = null,
        /** The response format ({@code full}, {@code agent}). */
        public readonly ?string $responseFormat = null,
        /** Includes the compact input schema of the default build, when it succeeded and defines input properties. */
        public readonly ?bool $includeInputSchema = null,
    ) {
        if ($search === '') {
            throw new InvalidArgumentException('The Store search query cannot be empty. Use store()->list() to browse the Store.');
        }
        if ($limit !== null && $limit <= 0) {
            throw new InvalidArgumentException('The Store search limit must be positive.');
        }
    }

    /** @internal */
    public function appendTo(QueryParams $q): void
    {
        $q->addString('search', $this->search)->addInt('limit', $this->limit);
        StoreFilters::append(
            $q,
            $this->category,
            $this->username,
            $this->pricingModel,
            $this->includeUnrunnableActors,
            $this->responseFormat,
            $this->includeInputSchema,
        );
    }
}
