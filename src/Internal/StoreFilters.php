<?php

declare(strict_types=1);

namespace Apify\Client\Internal;

/**
 * The query parameters that {@code GET /v2/store} takes for both browsing and searching. Shared by
 * {@see \Apify\Client\Options\StoreListOptions} and {@see \Apify\Client\Options\StoreSearchOptions}.
 *
 * @internal
 */
final class StoreFilters
{
    private function __construct()
    {
    }

    public static function append(
        QueryParams $q,
        ?string $category,
        ?string $username,
        ?string $pricingModel,
        ?bool $includeUnrunnableActors,
        ?string $responseFormat,
        ?bool $includeInputSchema,
    ): void {
        $q->addString('category', $category)
            ->addString('username', $username)
            ->addString('pricingModel', $pricingModel)
            ->addBool('includeUnrunnableActors', $includeUnrunnableActors)
            ->addString('responseFormat', $responseFormat)
            ->addBool('includeInputSchema', $includeInputSchema);
    }
}
