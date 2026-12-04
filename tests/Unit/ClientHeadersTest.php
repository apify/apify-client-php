<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use PHPUnit\Framework\TestCase;

/** Tests of the client-wide {@code headers} argument of {@see ApifyClient}. */
final class ClientHeadersTest extends TestCase
{
    /** @param array<string,string> $headers */
    private function client(MockTransport $transport, array $headers): ApifyClient
    {
        return new ApifyClient(
            token: 't',
            minDelayBetweenRetriesMillis: 1,
            timeoutSecs: 5,
            httpClient: $transport,
            headers: $headers,
        );
    }

    public function testHeadersAreSentWithEveryRequest(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '{"data":{}}')->queueResponse(200, '{"data":{}}');
        $client = $this->client($transport, ['X-Integration' => 'my-platform']);

        $client->actor('a1')->get();
        $client->dataset('d1')->get();

        self::assertCount(2, $transport->received);
        foreach ($transport->received as $request) {
            self::assertSame('my-platform', $request->getHeaderLine('X-Integration'));
            self::assertSame('Bearer t', $request->getHeaderLine('Authorization'));
        }
    }

    public function testHeadersReplaceTheBuiltInDefaults(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '{"data":{}}');
        $this->client($transport, ['User-Agent' => 'my-agent/1.0'])->actor('a1')->get();

        self::assertSame('my-agent/1.0', $transport->lastRequest()->getHeaderLine('User-Agent'));
    }

    public function testHeaderOfASingleCallWinsOverTheClientHeaders(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '');
        $this->client($transport, ['Content-Type' => 'text/plain'])
            ->keyValueStore('s1')
            ->setRecord('k', 'abc', 'application/octet-stream');

        self::assertSame('application/octet-stream', $transport->lastRequest()->getHeaderLine('Content-Type'));
    }

    public function testAuthorizationHeaderReplacesTheTokenOnAnApiRequest(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '{"data":{}}');
        $this->client($transport, ['authorization' => 'Bearer other'])->actor('a1')->get();

        self::assertSame(['Bearer other'], $transport->lastRequest()->getHeader('Authorization'));
        self::assertFalse($transport->lastRequest()->hasHeader('X-Apify-Authorization'));
    }

    public function testAuthorizationHeaderDoesNotReachAnActorServer(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(200, '{"data":{"id":"a1","standbyUrl":"https://jane--my-actor.apify.actor"}}')
            ->queueResponse(200, 'ok');

        $this->client($transport, ['Authorization' => 'Bearer api-secret'])->actor('a1')->server()->request('/');

        $request = $transport->lastRequest();
        self::assertStringStartsWith('https://jane--my-actor.apify.actor', (string) $request->getUri());
        self::assertFalse($request->hasHeader('Authorization'));
        self::assertSame(['Bearer api-secret'], $request->getHeader('X-Apify-Authorization'));
    }

    public function testNoHeadersByDefault(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '{"data":{}}');
        $this->client($transport, [])->actor('a1')->get();

        self::assertFalse($transport->lastRequest()->hasHeader('X-Integration'));
    }
}
