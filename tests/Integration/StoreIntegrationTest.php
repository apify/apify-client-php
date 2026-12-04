<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Integration;

use Apify\Client\Options\StoreListOptions;
use Apify\Client\Options\StoreSearchOptions;

final class StoreIntegrationTest extends IntegrationTestCase
{
    public function testListStore(): void
    {
        $client = $this->requireClient();
        $page = $client->store()->list(new StoreListOptions(limit: 5));
        self::assertLessThanOrEqual(5, count($page->getItems()));
    }

    public function testListStoreWithInputSchema(): void
    {
        $client = $this->requireClient();
        $withSchema = $client->store()->list(new StoreListOptions(limit: 10, includeInputSchema: true));
        self::assertNotEmpty($withSchema->getItems());
        $withoutSchema = $client->store()->list(new StoreListOptions(limit: 10));
        foreach ($withoutSchema->getItems() as $item) {
            self::assertNull($item->get('inputSchema'), 'the input schema is only returned on request');
        }
        $schemas = array_filter(
            array_map(static fn ($item) => $item->get('inputSchema'), $withSchema->getItems()),
            static fn ($schema) => $schema !== null,
        );
        self::assertNotEmpty($schemas, 'at least one Store Actor carries its input schema');
    }

    public function testListStoreFiltersByUsername(): void
    {
        $client = $this->requireClient();
        $page = $client->store()->list(new StoreListOptions(limit: 10, username: 'apify'));
        self::assertNotEmpty($page->getItems());
        foreach ($page->getItems() as $item) {
            self::assertSame('apify', $item->getUsername());
        }
    }

    public function testSearchReturnsTheBestMatchesAsOnePage(): void
    {
        $client = $this->requireClient();
        $result = $client->store()->search(new StoreSearchOptions('web scraper', limit: 5));
        // The public Store holds many scrapers, so the page is full.
        self::assertCount(5, $result);
        self::assertSame(5, $result->getLimit());
        foreach ($result->getItems() as $item) {
            self::assertNotEmpty($item->getId());
            self::assertNotEmpty($item->getName());
            self::assertNotEmpty($item->getUsername());
        }
    }

    public function testSearchReturnsAtMostOneHundredActorsWhateverTheLimit(): void
    {
        $client = $this->requireClient();
        $default = $client->store()->search(new StoreSearchOptions('scraper'));
        $large = $client->store()->search(new StoreSearchOptions('scraper', limit: 1000));
        self::assertSame(100, $default->getLimit());
        self::assertCount(100, $default);
        self::assertSame(100, $large->getLimit());
        self::assertCount(100, $large);
    }

    public function testSearchReturnsNothingForAQueryThatMatchesNoActor(): void
    {
        $client = $this->requireClient();
        $result = $client->store()->search(new StoreSearchOptions('qzxjvkwpqzxjvkwp'));
        self::assertSame([], $result->getItems());
    }

    public function testSearchFiltersByUsername(): void
    {
        $client = $this->requireClient();
        $result = $client->store()->search(new StoreSearchOptions('scraper', limit: 10, username: 'apify'));
        self::assertNotEmpty($result->getItems());
        foreach ($result->getItems() as $item) {
            self::assertSame('apify', $item->getUsername());
        }
    }

    public function testSearchWithInputSchema(): void
    {
        $client = $this->requireClient();
        $result = $client->store()->search(new StoreSearchOptions('website content crawler', limit: 10, includeInputSchema: true));
        self::assertNotEmpty($result->getItems());
        $schemas = array_filter(
            array_map(static fn ($item) => $item->get('inputSchema'), $result->getItems()),
            static fn ($schema) => $schema !== null,
        );
        self::assertNotEmpty($schemas, 'at least one Store Actor carries its input schema');
    }

    public function testIterateStore(): void
    {
        $client = $this->requireClient();
        $count = 0;
        // chunkSize=5 is the per-page size; with no limit the iterator keeps fetching pages until we
        // break, proving pagination is followed across more than two pages.
        foreach ($client->store()->iterate(new StoreListOptions(), 5) as $item) {
            self::assertNotNull($item->getId());
            self::assertNotSame('', $item->getId());
            if (++$count >= 12) {
                break;
            }
        }
        self::assertGreaterThanOrEqual(12, $count, 'expected to iterate at least 12 store actors');
    }

    public function testIterateStoreRespectsTotalLimit(): void
    {
        $client = $this->requireClient();
        $count = 0;
        // limit is a total-item cap across all pages: iteration must stop at 3 even with tiny pages.
        foreach ($client->store()->iterate(new StoreListOptions(limit: 3), 1) as $item) {
            self::assertNotNull($item->getId());
            $count++;
        }
        self::assertSame(3, $count, 'limit must cap the total number of iterated items');
    }
}
