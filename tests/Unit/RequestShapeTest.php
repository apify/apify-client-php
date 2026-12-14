<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use Apify\Client\Internal\Json;
use Apify\Client\Options\ActorStartOptions;
use Apify\Client\Options\DatasetListItemsOptions;
use Apify\Client\Options\DownloadItemsFormat;
use Apify\Client\Options\MetamorphOptions;
use Apify\Client\Options\RequestQueueClientOptions;
use Apify\Client\Options\RunChargeOptions;
use Apify\Client\Options\RunResurrectOptions;
use Apify\Client\Options\SetRecordOptions;
use Apify\Client\Options\TaskStartOptions;
use Apify\Client\Options\ValidateInputOptions;
use PHPUnit\Framework\TestCase;

/** Offline tests of the method, path, query, and body that mutating and convenience calls send. */
final class RequestShapeTest extends TestCase
{
    private function client(MockTransport $transport): ApifyClient
    {
        return new ApifyClient(token: 't', minDelayBetweenRetriesMillis: 1, timeoutSecs: 5, httpClient: $transport);
    }

    public function testSetRecordJsonPassesTheWriteOptionsOn(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '');

        $this->client($transport)->keyValueStore('s1')->setRecordJson('k', ['a' => 1], new SetRecordOptions(timeoutSecs: 3));

        self::assertSame([3.0], $transport->timeouts);
        self::assertSame('{"a":1}', MockTransport::readBody($transport->lastRequest()));
    }

    public function testRunChargeSendsBodyAndIdempotencyKey(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '');
        $this->client($transport)->run('run1')->charge(new RunChargeOptions(eventName: 'result', count: 3));

        $request = $transport->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertStringContainsString('/actor-runs/run1/charge', (string) $request->getUri());
        self::assertNotSame('', $request->getHeaderLine('idempotency-key'));
        self::assertSame(['eventName' => 'result', 'count' => 3], Json::decode((string) $request->getBody()));
    }

    public function testRunChargeSendsRequestIdOnlyWhenProvided(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '')->queueResponse(200, '');
        $this->client($transport)->run('run1')->charge(new RunChargeOptions(eventName: 'e', requestId: 'req-1'));
        self::assertSame(
            ['eventName' => 'e', 'count' => 1, 'requestId' => 'req-1'],
            Json::decode((string) $transport->lastRequest()->getBody())
        );

        $this->client($transport)->run('run1')->charge(new RunChargeOptions(eventName: 'e'));
        self::assertSame(['eventName' => 'e', 'count' => 1], Json::decode((string) $transport->lastRequest()->getBody()));
    }

    public function testRunChargeUsesTheShortTimeoutTierByDefault(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '');
        $client = new ApifyClient(token: 't', timeoutSecs: 100, timeoutShortSecs: 7, timeoutMediumSecs: 30, httpClient: $transport);
        $client->run('run1')->charge(new RunChargeOptions(eventName: 'e'));
        self::assertSame([7.0], $transport->timeouts);
    }

    public function testRunChargeUsesProvidedIdempotencyKey(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '');
        $this->client($transport)->run('run1')->charge(new RunChargeOptions(eventName: 'e', idempotencyKey: 'fixed-key'));
        self::assertSame('fixed-key', $transport->lastRequest()->getHeaderLine('idempotency-key'));
    }

    public function testMetamorphSendsTargetActorIdAndInput(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->run('run1')->metamorph('apify/other', ['x' => 1], new MetamorphOptions(build: 'latest'));

        $request = $transport->lastRequest();
        self::assertSame('POST', $request->getMethod());
        $uri = (string) $request->getUri();
        self::assertStringContainsString('/actor-runs/run1/metamorph', $uri);
        self::assertStringContainsString('targetActorId=apify~other', $uri);
        self::assertStringContainsString('build=latest', $uri);
        self::assertSame(['x' => 1], Json::decode((string) $request->getBody()));
    }

    public function testMetamorphSendsRawStringInputAsIs(): void
    {
        // A string $input is sent as it is, not JSON-encoded, so it can have another contentType.
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->run('run1')->metamorph('apify/other', 'col_a,col_b\n1,2', new MetamorphOptions(contentType: 'text/csv'));

        $request = $transport->lastRequest();
        self::assertSame('text/csv', $request->getHeaderLine('Content-Type'));
        self::assertSame('col_a,col_b\n1,2', (string) $request->getBody());
    }

    public function testMetamorphNormalizesSlashFormTargetActorId(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->run('run1')->metamorph('username/actor-name');

        $uri = (string) $transport->lastRequest()->getUri();
        // The first `/` must be normalized to `~` (matching the JS reference), not percent-encoded.
        self::assertStringContainsString('targetActorId=username~actor-name', $uri);
        self::assertStringNotContainsString('username%2Factor-name', $uri);
    }

    public function testResurrectSendsOptions(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->run('run1')->resurrect(new RunResurrectOptions(build: 'beta', memoryMbytes: 1024));

        $uri = (string) $transport->lastRequest()->getUri();
        self::assertStringContainsString('/actor-runs/run1/resurrect', $uri);
        self::assertStringContainsString('build=beta', $uri);
        self::assertStringContainsString('memory=1024', $uri);
    }

    public function testRunTimeoutSecsIsSentAsTheTimeoutQueryParameter(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(200, Json::encode(['data' => ['id' => 'r']]))
            ->queueResponse(200, Json::encode(['data' => ['id' => 'r']]))
            ->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $client = $this->client($transport);

        $client->actor('me~a')->start(null, new ActorStartOptions(runTimeoutSecs: 120));
        $client->task('t1')->start(null, new TaskStartOptions(runTimeoutSecs: 0));
        $client->run('run1')->resurrect(new RunResurrectOptions(runTimeoutSecs: 45));

        $queries = array_map(static fn ($request): string => $request->getUri()->getQuery(), $transport->received);
        self::assertSame(['timeout=120', 'timeout=0', 'timeout=45'], $queries);
    }

    public function testDeprecatedTimeoutSecsIsStillSentAsTheRunTimeoutAndLosesToRunTimeoutSecs(): void
    {
        $transport = new MockTransport();
        for ($i = 0; $i < 6; $i++) {
            $transport->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        }
        $client = $this->client($transport);

        $client->actor('me~a')->start(null, new ActorStartOptions(timeoutSecs: 30));
        $client->actor('me~a')->start(null, new ActorStartOptions(timeoutSecs: 30, runTimeoutSecs: 90));
        $client->task('t1')->start(null, new TaskStartOptions(timeoutSecs: 31));
        $client->task('t1')->start(null, new TaskStartOptions(timeoutSecs: 31, runTimeoutSecs: 91));
        $client->run('run1')->resurrect(new RunResurrectOptions(timeoutSecs: 32));
        $client->run('run1')->resurrect(new RunResurrectOptions(timeoutSecs: 32, runTimeoutSecs: 92));

        $queries = array_map(static fn ($request): string => $request->getUri()->getQuery(), $transport->received);
        self::assertSame(['timeout=30', 'timeout=90', 'timeout=31', 'timeout=91', 'timeout=32', 'timeout=92'], $queries);
    }

    public function testRebootPostsToRebootPath(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->run('run1')->reboot();

        $request = $transport->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertStringContainsString('/actor-runs/run1/reboot', (string) $request->getUri());
    }

    public function testAbortSendsGracefullyFlag(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->run('run1')->abort(true);
        self::assertStringContainsString('gracefully=1', (string) $transport->lastRequest()->getUri());
    }

    public function testDefaultBuildFetchesBuildsDefault(): void
    {
        // Ample per-request timeout so the server-side wait clamp leaves waitForFinish=10 intact.
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'build1']]));
        $client = new ApifyClient(token: 't', minDelayBetweenRetriesMillis: 1, timeoutSecs: 60, httpClient: $transport);
        $client->actor('me~a')->defaultBuild(10);

        $request = $transport->lastRequest();
        self::assertSame('GET', $request->getMethod());
        $uri = (string) $request->getUri();
        self::assertStringContainsString('/actors/me~a/builds/default', $uri);
        self::assertStringContainsString('waitForFinish=10', $uri);
    }

    public function testDefaultBuildClampsWaitToPerRequestTimeout(): void
    {
        // With a small per-request timeout, the server-side wait is clamped down so the server never
        // holds the connection past the client's socket timeout (consistent with run/build get()).
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'build1']]));
        $client = new ApifyClient(token: 't', minDelayBetweenRetriesMillis: 1, timeoutSecs: 5, httpClient: $transport);
        $client->actor('me~a')->defaultBuild(120);

        self::assertStringContainsString('waitForFinish=2', (string) $transport->lastRequest()->getUri());
    }

    public function testRequestQueueOptionsApplyClientKey(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['items' => []]]));
        $this->client($transport)
            ->requestQueue('q1', new RequestQueueClientOptions(clientKey: 'ck-123'))
            ->listHead(5);

        self::assertStringContainsString('clientKey=ck-123', (string) $transport->lastRequest()->getUri());
    }

    public function testRequestQueueOptionsApplyTimeout(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['items' => []]]));
        $this->client($transport)
            ->requestQueue('q1', new RequestQueueClientOptions(timeoutSecs: 2.0))
            ->listHead(5);

        // The per-queue timeout must be threaded down to the transport (first attempt uses it directly).
        self::assertSame(2.0, $transport->timeouts[0]);
    }

    public function testActorStartSendsRawStringInputAsIs(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->actor('me~a')->start('https://a.com\nhttps://b.com', new ActorStartOptions(contentType: 'text/plain'));

        $request = $transport->lastRequest();
        self::assertSame('text/plain', $request->getHeaderLine('Content-Type'));
        self::assertSame('https://a.com\nhttps://b.com', (string) $request->getBody());
    }

    public function testActorStartJsonEncodesArrayInput(): void
    {
        // The normal case (an associative array) still goes through Json::encode(), unaffected by
        // the raw-string passthrough added for raw-bytes input.
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'r']]));
        $this->client($transport)->actor('me~a')->start(['url' => 'https://a.com']);

        self::assertSame(['url' => 'https://a.com'], Json::decode((string) $transport->lastRequest()->getBody()));
    }

    public function testValidateInputSendsRawStringInputAsIs(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['valid' => true]));
        $this->client($transport)->actor('me~a')->validateInput('raw-body', new ValidateInputOptions(contentType: 'text/plain'));

        $request = $transport->lastRequest();
        self::assertSame('text/plain', $request->getHeaderLine('Content-Type'));
        self::assertSame('raw-body', (string) $request->getBody());
    }

    public function testCreateItemsPublicUrlIncludesFormat(): void
    {
        $transport = new MockTransport();
        $url = $this->client($transport)
            ->dataset('ds1')
            ->createItemsPublicUrl(new DatasetListItemsOptions(signature: 'caller-sig'), format: DownloadItemsFormat::CSV);

        self::assertStringContainsString('format=csv', $url);
    }

    public function testCreateItemsPublicUrlDoesNotDuplicateCallerSignature(): void
    {
        // When the caller already supplies a signature, the client must not fetch the dataset to
        // compute a second one — the URL would otherwise carry two conflicting `signature` params.
        $transport = new MockTransport(); // no responses queued: get() must not be called
        $url = $this->client($transport)
            ->dataset('ds1')
            ->createItemsPublicUrl(new DatasetListItemsOptions(signature: 'caller-sig'));

        self::assertSame(0, $transport->callCount());
        self::assertSame(1, substr_count($url, 'signature='));
        self::assertStringContainsString('signature=caller-sig', $url);
    }

    public function testCreateItemsPublicUrlSignsPrivateDatasetWhenNoSignatureGiven(): void
    {
        // Private datasets (those exposing urlSigningSecretKey) get a single computed signature.
        $transport = (new MockTransport())->queueResponse(
            200,
            Json::encode(['data' => ['id' => 'ds1', 'urlSigningSecretKey' => 'secret']])
        );
        $url = $this->client($transport)->dataset('ds1')->createItemsPublicUrl();

        self::assertSame(1, substr_count($url, 'signature='));
    }

    public function testBuildGetExposesImageDigest(): void
    {
        $transport = (new MockTransport())->queueResponse(
            200,
            Json::encode(['data' => ['id' => 'b1', 'imageDigest' => 'abc123']])
        );
        $build = $this->client($transport)->build('b1')->get();

        self::assertSame('abc123', $build?->getImageDigest());
    }

    public function testBuildGetImageDigestIsNullWhenAbsent(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'b1']]));
        $build = $this->client($transport)->build('b1')->get();

        self::assertNull($build?->getImageDigest());
    }

    public function testUpdateLimitsPutsToMeLimits(): void
    {
        $transport = (new MockTransport())->queueResponse(200, '');
        $this->client($transport)->me()->updateLimits(['maxMonthlyUsageUsd' => 100]);

        $request = $transport->lastRequest();
        self::assertSame('PUT', $request->getMethod());
        self::assertStringContainsString('/users/me/limits', (string) $request->getUri());
        self::assertSame(['maxMonthlyUsageUsd' => 100], Json::decode((string) $request->getBody()));
    }
}
