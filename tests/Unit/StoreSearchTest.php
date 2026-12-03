<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use Apify\Client\Internal\Json;
use Apify\Client\Options\StoreListOptions;
use Apify\Client\Options\StoreSearchOptions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Offline tests of {@code store()->search()}, which the API answers with one page and no pagination. */
final class StoreSearchTest extends TestCase
{
    private function client(MockTransport $transport): ApifyClient
    {
        return new ApifyClient(token: 't', minDelayBetweenRetriesMillis: 1, timeoutSecs: 5, httpClient: $transport);
    }

    /** @return array<int|string,array<mixed>|string> */
    private static function queryOf(MockTransport $transport): array
    {
        parse_str($transport->lastRequest()->getUri()->getQuery(), $query);
        return $query;
    }

    /** A search response. The API fills `total` with the count and `offset` with zero. */
    private static function searchResponse(): string
    {
        return Json::encode(['data' => [
            'items' => [['id' => 'a1', 'name' => 'one'], ['id' => 'a2', 'name' => 'two']],
            'total' => 2,
            'offset' => 0,
            'limit' => 100,
            'count' => 2,
            'desc' => false,
        ]]);
    }

    public function testSearchSendsOneRequestWithTheQueryAlone(): void
    {
        $transport = (new MockTransport())->queueResponse(200, self::searchResponse());

        $this->client($transport)->store()->search(new StoreSearchOptions('my search'));

        self::assertSame(1, $transport->callCount());
        self::assertSame(['search' => 'my search'], self::queryOf($transport));
        self::assertStringContainsString('/v2/store?', (string) $transport->lastRequest()->getUri());
    }

    public function testSearchSendsEveryOption(): void
    {
        $transport = (new MockTransport())->queueResponse(200, self::searchResponse());
        $options = new StoreSearchOptions(
            'my search',
            limit: 5,
            category: 'AI_AND_ML',
            username: 'apify',
            pricingModel: 'FREE',
            includeUnrunnableActors: true,
            responseFormat: 'agent',
            includeInputSchema: true,
        );

        $this->client($transport)->store()->search($options);

        self::assertSame([
            'search' => 'my search',
            'limit' => '5',
            'category' => 'AI_AND_ML',
            'username' => 'apify',
            'pricingModel' => 'FREE',
            'includeUnrunnableActors' => '1',
            'responseFormat' => 'agent',
            'includeInputSchema' => '1',
        ], self::queryOf($transport));
    }

    public function testSearchResolvesToTheItemsAndTheLimitTheApiApplied(): void
    {
        $transport = (new MockTransport())->queueResponse(200, self::searchResponse());

        $result = $this->client($transport)->store()->search(new StoreSearchOptions('my search'));

        self::assertSame(['a1', 'a2'], array_map(static fn ($item) => $item->getId(), $result->getItems()));
        self::assertSame(100, $result->getLimit());
        self::assertCount(2, $result);
        self::assertSame(['a1', 'a2'], array_map(static fn ($item) => $item->getId(), iterator_to_array($result)));
    }

    public function testListSendsNoSearchParameters(): void
    {
        $transport = (new MockTransport())->queueResponse(200, self::searchResponse());

        $this->client($transport)->store()->list(new StoreListOptions(limit: 3, offset: 2, username: 'apify'));

        self::assertSame(['offset' => '2', 'limit' => '3', 'username' => 'apify'], self::queryOf($transport));
    }

    /** @return iterable<string,array{callable():StoreSearchOptions}> */
    public static function invalidSearchOptions(): iterable
    {
        yield 'an empty query' => [static fn () => new StoreSearchOptions('')];
        yield 'a limit of zero' => [static fn () => new StoreSearchOptions('my search', limit: 0)];
        yield 'a negative limit' => [static fn () => new StoreSearchOptions('my search', limit: -1)];
    }

    /** @param callable():StoreSearchOptions $build */
    #[DataProvider('invalidSearchOptions')]
    public function testSearchOptionsRejectInvalidValuesBeforeAnyRequest(callable $build): void
    {
        $this->expectException(InvalidArgumentException::class);

        $build();
    }
}
