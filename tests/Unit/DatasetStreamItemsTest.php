<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use Apify\Client\Exception\ApifyApiException;
use Apify\Client\Internal\Json;
use Apify\Client\Options\DatasetDownloadOptions;
use Apify\Client\Options\DownloadItemsFormat;
use PHPUnit\Framework\TestCase;

/** Tests of {@see \Apify\Client\Resource\DatasetClient::streamItems()}. */
final class DatasetStreamItemsTest extends TestCase
{
    private function client(MockTransport $transport, int $maxRetries = 8): ApifyClient
    {
        return new ApifyClient(token: 't', maxRetries: $maxRetries, minDelayBetweenRetriesMillis: 1, timeoutSecs: 5, httpClient: $transport);
    }

    public function testStreamItemsRequestsSameUrlAsDownloadItems(): void
    {
        $transport = (new MockTransport())->queueResponse(200, "url,n\nhttps://a.com,1\n");
        $stream = $this->client($transport)->dataset('ds1')->streamItems(
            DownloadItemsFormat::CSV,
            new DatasetDownloadOptions(bom: true)
        );

        self::assertSame("url,n\nhttps://a.com,1\n", (string) $stream);
        $uri = (string) $transport->lastRequest()->getUri();
        self::assertStringContainsString('/datasets/ds1/items', $uri);
        self::assertStringContainsString('format=csv', $uri);
        self::assertStringContainsString('bom=1', $uri);
    }

    public function testStreamItemsRetriesOpeningTheStreamOnAServerError(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(500, Json::encode(['error' => ['type' => 'internal-error', 'message' => 'boom']]))
            ->queueResponse(200, '[]');

        $stream = $this->client($transport)->dataset('ds1')->streamItems(DownloadItemsFormat::JSON);

        self::assertSame('[]', (string) $stream);
        self::assertSame(2, $transport->callCount());
        self::assertSame([true, true], $transport->streamed);
    }

    public function testStreamItemsThrowsTheErrorOnceTheRetriesRunOut(): void
    {
        $body = Json::encode(['error' => ['type' => 'internal-error', 'message' => 'boom']]);
        $transport = (new MockTransport())->queueResponse(500, $body)->queueResponse(500, $body)->queueResponse(500, $body);

        try {
            $this->client($transport, 2)->dataset('ds1')->streamItems(DownloadItemsFormat::JSON);
            self::fail('expected ApifyApiException');
        } catch (ApifyApiException $e) {
            self::assertSame(500, $e->getStatusCode());
            self::assertSame(3, $transport->callCount());
        }
    }
}
