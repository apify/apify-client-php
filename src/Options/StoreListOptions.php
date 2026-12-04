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
         * ({@code chunkSize}). With {@code includeInputSchema}, each request may ask for at most 10 Actors: the
         * {@code limit} of {@code list()}, and for {@code iterate()} the smaller of {@code limit} and
         * {@code chunkSize}. The API rejects a larger page size.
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
