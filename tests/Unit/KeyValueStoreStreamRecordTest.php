<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use Apify\Client\Exception\ApifyApiException;
use Apify\Client\Internal\Json;
use Apify\Client\Options\GetRecordOptions;
use PHPUnit\Framework\TestCase;

/** Tests of {@see \Apify\Client\Resource\KeyValueStoreClient::streamRecord()}. */
final class KeyValueStoreStreamRecordTest extends TestCase
{
    private function client(MockTransport $transport): ApifyClient
    {
        return new ApifyClient(token: 't', minDelayBetweenRetriesMillis: 1, timeoutSecs: 5, httpClient: $transport);
    }

    public function testStreamRecordReturnsTheBytesAndContentType(): void
    {
        $transport = (new MockTransport())->queueResponse(200, 'raw bytes', ['Content-Type' => 'application/octet-stream']);
        $record = $this->client($transport)->keyValueStore('s1')->streamRecord('my key', new GetRecordOptions(signature: 'sig'));

        self::assertNotNull($record);
        self::assertSame('my key', $record->getKey());
        self::assertSame('application/octet-stream', $record->getContentType());
        self::assertSame('raw bytes', (string) $record->getStream());

        $uri = (string) $transport->lastRequest()->getUri();
        self::assertStringContainsString('/key-value-stores/s1/records/my%20key', $uri);
        self::assertStringContainsString('attachment=1', $uri);
        self::assertStringContainsString('signature=sig', $uri);
        self::assertSame([true], $transport->streamed);
    }

    public function testStreamRecordWithoutContentTypeHasNullContentType(): void
    {
        $transport = (new MockTransport())->queueResponse(200, 'x');
        $record = $this->client($transport)->keyValueStore('s1')->streamRecord('k');

        self::assertNotNull($record);
        self::assertNull($record->getContentType());
    }

    public function testStreamRecordOfMissingRecordReturnsNull(): void
    {
        $body = Json::encode(['error' => ['type' => 'record-not-found', 'message' => 'not here']]);
        $transport = (new MockTransport())->queueResponse(404, $body);

        self::assertNull($this->client($transport)->keyValueStore('s1')->streamRecord('missing'));
    }

    public function testStreamRecordThrowsOtherErrorsWithoutRetrying(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(500, Json::encode(['error' => ['type' => 'internal-error', 'message' => 'boom']]));

        try {
            $this->client($transport)->keyValueStore('s1')->streamRecord('k');
            self::fail('expected ApifyApiException');
        } catch (ApifyApiException $e) {
            self::assertSame(500, $e->getStatusCode());
            self::assertSame(1, $transport->callCount());
        }
    }
}
