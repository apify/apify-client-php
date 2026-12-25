<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use Apify\Client\Internal\Json;
use Apify\Client\Options\DatasetListItemsOptions;
use Apify\Client\Options\RunListOptions;
use Apify\Client\Options\StoreListOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Offline tests of the parameters that the specification added to endpoints of this client, the by-ID user
 * endpoints, the schedule log, and responses with a documented {@code null}.
 */
final class SpecSyncTest extends TestCase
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

    public function testRunListsSendTheDeploymentFilterAsACommaSeparatedList(): void
    {
        $page = Json::encode(['data' => ['items' => [], 'total' => 0, 'offset' => 0, 'limit' => 10, 'count' => 0, 'desc' => false]]);
        $options = new RunListOptions(status: ['RUNNING'], deployment: ['SINGLE_TENANT', 'MULTI_TENANT_FREE_USERS']);

        $transport = (new MockTransport())->queueResponse(200, $page);
        $this->client($transport)->runs()->list(null, $options);
        self::assertStringContainsString('/v2/actor-runs?', (string) $transport->lastRequest()->getUri());
        self::assertSame('SINGLE_TENANT,MULTI_TENANT_FREE_USERS', self::queryOf($transport)['deployment']);

        $transport = (new MockTransport())->queueResponse(200, $page);
        $this->client($transport)->actor('a1')->runs()->list(null, $options);
        self::assertStringContainsString('/v2/actors/a1/runs?', (string) $transport->lastRequest()->getUri());
        self::assertSame('SINGLE_TENANT,MULTI_TENANT_FREE_USERS', self::queryOf($transport)['deployment']);
    }

    public function testDeploymentFilterIsOmittedByDefault(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['items' => []]]));
        $this->client($transport)->runs()->list();

        self::assertArrayNotHasKey('deployment', self::queryOf($transport));
    }

    public function testStoreListSendsIncludeInputSchema(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['items' => []]]));
        $this->client($transport)->store()->list(new StoreListOptions(includeInputSchema: true));

        self::assertSame('1', self::queryOf($transport)['includeInputSchema']);
    }

    public function testStoreIterationKeepsIncludeInputSchemaOnEveryPage(): void
    {
        $options = (new StoreListOptions(includeInputSchema: true))->withPagination(10, 5);

        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['items' => []]]));
        $this->client($transport)->store()->list($options);

        self::assertSame('1', self::queryOf($transport)['includeInputSchema']);
        self::assertSame('10', self::queryOf($transport)['offset']);
    }

    public function testUserLimitsAndMonthlyUsageAreAvailableForAnyUser(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(200, Json::encode(['data' => ['limits' => ['maxConcurrentActorJobs' => 5]]]))
            ->queueResponse(200, Json::encode(['data' => ['usageCycle' => []]]))
            ->queueResponse(200, '');
        $client = $this->client($transport);

        self::assertSame(['limits' => ['maxConcurrentActorJobs' => 5]], $client->user('someone')->limits());
        $client->user('someone')->monthlyUsage('2026-10-01');
        $client->user('someone')->updateLimits(['maxMonthlyUsageUsd' => 10]);

        $uris = array_map(static fn ($request): string => (string) $request->getUri(), $transport->received);
        self::assertStringEndsWith('/v2/users/someone/limits', $uris[0]);
        self::assertStringEndsWith('/v2/users/someone/usage/monthly?date=2026-10-01', $uris[1]);
        self::assertStringEndsWith('/v2/users/someone/limits', $uris[2]);
        self::assertSame('PUT', $transport->lastRequest()->getMethod());
    }

    public function testScheduleLogReturnsTheInvocationEntries(): void
    {
        $entries = [
            ['message' => 'Schedule invoked', 'level' => 'INFO', 'createdAt' => '2026-10-01T10:00:00.000Z'],
            ['message' => 'Cannot start Actor task', 'level' => 'ERROR', 'createdAt' => '2026-10-01T11:00:00.000Z'],
        ];
        $transport = (new MockTransport())
            ->queueResponse(200, Json::encode(['data' => $entries]))
            ->queueResponse(200, Json::encode(['data' => []]));
        $client = new ApifyClient(token: 't', httpClient: $transport);

        $log = $client->schedule('s1')->getLog();
        self::assertCount(2, $log);
        self::assertSame('Schedule invoked', $log[0]->getMessage());
        self::assertSame('INFO', $log[0]->getLevel());
        self::assertSame('2026-10-01T10:00:00.000Z', $log[0]->getCreatedAt());
        self::assertSame('ERROR', $log[1]->getLevel());
        self::assertSame($entries[1], $log[1]->toArray());
        self::assertSame([], $client->schedule('s1')->getLog());
        self::assertStringEndsWith('/v2/schedules/s1/log', (string) $transport->lastRequest()->getUri());
        // The schedule log is read with the medium tier (30s by default), not the long download tier.
        self::assertSame([30.0, 30.0], $transport->timeouts);
    }

    /** @return iterable<string,array{string}> */
    public static function emptyScheduleLogBodies(): iterable
    {
        yield 'null data' => ['{"data":null}'];
        yield 'missing data' => ['{}'];
    }

    #[DataProvider('emptyScheduleLogBodies')]
    public function testScheduleLogWithoutEntriesIsAnEmptyList(string $body): void
    {
        $transport = (new MockTransport())->queueResponse(200, $body);

        self::assertSame([], $this->client($transport)->schedule('s1')->getLog());
    }

    public function testScheduleWithANullUiStateIsReadAsIs(): void
    {
        // The API returns `uiState: null` once an API update changed the cron expression or timezone.
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => [
            'id' => 's1',
            'cronExpression' => '0 12 * * *',
            'uiState' => null,
        ]]));

        $schedule = $this->client($transport)->schedule('s1')->get();

        self::assertNotNull($schedule);
        self::assertSame('0 12 * * *', $schedule->getCronExpression());
        self::assertNull($schedule->get('uiState'));
        self::assertArrayHasKey('uiState', $schedule->toArray());
    }

    public function testUserFetchedWithAProxyPasswordHasNoIdOrUsername(): void
    {
        // The API returns only the fields Apify Proxy reads when the caller authenticates with a proxy password.
        $proxyInfo = [
            'plan' => ['availableProxyGroups' => ['GOOGLE_SERP' => 200]],
            'effectivePlatformFeatures' => [],
            'isPaying' => true,
        ];
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => $proxyInfo]));

        $user = $this->client($transport)->me()->get();

        self::assertNotNull($user);
        self::assertNull($user->getId());
        self::assertNull($user->getUsername());
        /** @var array{plan: array{availableProxyGroups: array<string,int>}} $fields */
        $fields = $user->toArray();
        self::assertSame(200, $fields['plan']['availableProxyGroups']['GOOGLE_SERP']);
        self::assertTrue($user->get('isPaying'));
    }

    public function testPendingStoredRequestWithANullHandledAtIsReadAsIs(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => [
            'id' => 'r1',
            'uniqueKey' => 'https://example.com',
            'url' => 'https://example.com',
            'handledAt' => null,
        ]]));

        $request = $this->client($transport)->requestQueue('q1')->getRequest('r1');

        self::assertNotNull($request);
        self::assertSame('r1', $request->getId());
        self::assertNull($request->get('handledAt'));
    }

    /** @return iterable<string,array{array<string,string>,int}> */
    public static function datasetPageCounts(): iterable
    {
        yield 'scanned rows above the items returned (skipEmpty/clean)' => [['X-Apify-Pagination-Count' => '5'], 5];
        yield 'items returned above the scanned rows (a lagging item count)' => [['X-Apify-Pagination-Count' => '1'], 3];
        yield 'equal' => [['X-Apify-Pagination-Count' => '3'], 3];
        yield 'header missing' => [[], 3];
    }

    /** @param array<string,string> $headers */
    #[DataProvider('datasetPageCounts')]
    public function testDatasetItemsPageCountIsTheScannedRowsOrTheItemsReturnedWhicheverIsLarger(array $headers, int $expected): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode([['n' => 0], ['n' => 1], ['n' => 2]]), $headers);

        $page = $this->client($transport)->dataset('ds')->listItems();

        self::assertCount(3, $page->getItems());
        self::assertSame($expected, $page->getCount());
    }

    public function testDatasetIterationStepsByTheScannedRowsCappedAtTheRequestedLimit(): void
    {
        // Page 1 scans 3 rows and returns 1 item (the filter dropped two). Page 2 is an unwound page that
        // returns 4 items for the 2 rows it was asked for, so the step is capped at its limit of 2.
        $transport = (new MockTransport())
            ->queueResponse(200, Json::encode([['n' => 0]]), ['X-Apify-Pagination-Count' => '3'])
            ->queueResponse(200, Json::encode([['n' => 3], ['n' => 3], ['n' => 4], ['n' => 4]]), ['X-Apify-Pagination-Count' => '2'])
            ->queueResponse(200, Json::encode([]), ['X-Apify-Pagination-Count' => '0']);

        $items = iterator_to_array($this->client($transport)->dataset('ds')->iterateItems(new DatasetListItemsOptions(limit: 5), 3), false);

        self::assertCount(5, $items);
        self::assertStringContainsString('offset=3', (string) $transport->received[1]->getUri());
        self::assertStringContainsString('limit=2', (string) $transport->received[1]->getUri());
        self::assertSame(2, $transport->callCount());
    }

    public function testActorVersionActorPathIsSentOnCreateAndUpdateAndReadBack(): void
    {
        $created = ['versionNumber' => '0.1', 'sourceType' => 'SOURCE_FILES', 'actorPath' => 'actors/typescript-actor'];
        $transport = (new MockTransport())
            ->queueResponse(201, Json::encode(['data' => $created]))
            ->queueResponse(200, Json::encode(['data' => ['versionNumber' => '0.1', 'sourceType' => 'SOURCE_FILES', 'actorPath' => null]]))
            ->queueResponse(200, Json::encode(['data' => ['versionNumber' => '0.1', 'sourceType' => 'GIT_REPO']]));
        $actor = $this->client($transport)->actor('a1');

        $version = $actor->versions()->create($created);
        self::assertSame($created, Json::decode(MockTransport::readBody($transport->lastRequest())));
        self::assertSame('actors/typescript-actor', $version->getActorPath());

        // A null actorPath removes the stored path, so it is sent as an explicit null.
        $updated = $actor->version('0.1')->update(['actorPath' => null]);
        self::assertSame('{"actorPath":null}', MockTransport::readBody($transport->lastRequest()));
        self::assertSame('PUT', $transport->lastRequest()->getMethod());
        self::assertNull($updated->getActorPath());

        self::assertNull($actor->version('0.1')->update(['buildTag' => 'beta'])->getActorPath());
    }

    public function testActorStandbyUrlAndTheStandbyFieldsAreReadAsReceived(): void
    {
        $standby = ['isEnabled' => true, 'tenancy' => 'MULTI_TENANT', 'isConsoleAuthEnabled' => false, 'isTokenlessEnabled' => null];
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => [
            'id' => 'a1',
            'standbyUrl' => 'https://jane--my-actor.apify.actor',
            'actorStandby' => $standby,
        ]]));

        $actor = $this->client($transport)->actor('a1')->get();

        self::assertNotNull($actor);
        self::assertSame('https://jane--my-actor.apify.actor', $actor->getStandbyUrl());
        self::assertSame($standby, $actor->get('actorStandby'));
    }

    public function testActorWithoutStandbyHasNoStandbyUrl(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'a1', 'standbyUrl' => null]]));

        $actor = $this->client($transport)->actor('a1')->get();

        self::assertNotNull($actor);
        self::assertNull($actor->getStandbyUrl());
    }

    public function testActorListingStateIsReadAsReceived(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => [
            'id' => 'a1',
            'isListed' => true,
            'listedAt' => '2026-03-02T10:15:00.000Z',
            'delistedAt' => null,
        ]]));

        $actor = $this->client($transport)->actor('a1')->get();

        self::assertNotNull($actor);
        self::assertTrue($actor->isListed());
        self::assertSame('2026-03-02T10:15:00.000Z', $actor->getListedAt());
        self::assertNull($actor->getDelistedAt());
    }

    public function testActorListingStateIsNullWhileTheListingIsPending(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => ['id' => 'a1', 'isListed' => null]]));

        $actor = $this->client($transport)->actor('a1')->get();

        self::assertNotNull($actor);
        self::assertNull($actor->isListed());
        self::assertNull($actor->getListedAt());
    }

    public function testDelistedActorReportsBothListingTimestamps(): void
    {
        $transport = (new MockTransport())->queueResponse(200, Json::encode(['data' => [
            'id' => 'a1',
            'isListed' => false,
            'listedAt' => '2026-03-02T10:15:00.000Z',
            'delistedAt' => '2026-04-05T08:00:00.000Z',
        ]]));

        $actor = $this->client($transport)->actor('a1')->get();

        self::assertNotNull($actor);
        self::assertFalse($actor->isListed());
        self::assertSame('2026-03-02T10:15:00.000Z', $actor->getListedAt());
        self::assertSame('2026-04-05T08:00:00.000Z', $actor->getDelistedAt());
    }
}
