<?php

declare(strict_types=1);

namespace Apify\Client\Options;

use Apify\Client\Internal\QueryParams;
use Apify\Client\Internal\StoreFilters;

/**
 * Options for browsing Apify Store ({@code GET /v2/store}). The Actors come in Store order, which the API
 * has no option to change. To find Actors by a text query, use {@see StoreSearchOptions}.
 */
final class StoreListOptions
{
    public function __construct(
        /** Number of Actors to skip. */
        public readonly ?int $offset = null,
        /**
         * The maximum number of Actors. When iterating, it caps the total over all pages, not the page size
         * ({@code chunkSize}). With {@code includeInputSchema}, the page size must be 10 or less: the API rejects
         * a larger {@code limit} of {@code list()}, and a larger page size of {@code iterate()}, which is its
         * {@code chunkSize}, or the {@code limit} when there is no {@code chunkSize}.
         */
        public readonly ?int $limit = null,
        /** Filter Actors by one or more comma-separated category IDs, such as {@code AI_AND_ML}. An Actor must match all of them. */
        public readonly ?string $category = null,
        /** Filter Actors by owner username. */
        public readonly ?string $username = null,
        /** Filters by pricing model ({@code FREE}, {@code PRICE_PER_DATASET_ITEM}, {@code PAY_PER_EVENT}). */
        public readonly ?string $pricingModel = null,
        /** Include Actors the current user cannot run. */
        public readonly ?bool $includeUnrunnableActors = null,
        /** The response format ({@code full}, {@code agent}). */
        public readonly ?string $responseFormat = null,
        /**
         * Includes the compact input schema of the default build, when it succeeded and defines input properties.
         * The page size must then be 10 or less, see {@code limit}.
         */
        public readonly ?bool $includeInputSchema = null,
    ) {
    }

    /** A copy with a new {@code offset} and {@code limit} and the same filters. Used to request successive pages. */
    public function withPagination(?int $offset, ?int $limit): self
    {
        return new self(
            $offset,
            $limit,
            $this->category,
            $this->username,
            $this->pricingModel,
            $this->includeUnrunnableActors,
            $this->responseFormat,
            $this->includeInputSchema,
        );
    }

    /** @internal */
    public function appendTo(QueryParams $q): void
    {
        $q->addInt('offset', $this->offset)->addInt('limit', $this->limit);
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
