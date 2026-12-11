<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Integration;

use Apify\Client\ApifyClient;
use Apify\Client\Internal\UrlNormalizer;
use Apify\Client\Options\ActorStartOptions;
use Apify\Client\Options\DatasetListItemsOptions;
use Apify\Client\Options\LastRunOptions;
use Apify\Client\Options\ListOptions;
use Apify\Client\Options\RunIterateDatasetItemsOptions;
use Apify\Client\Options\RunListOptions;
use Apify\Client\Resource\RunCollectionClient;

final class ActorRunIntegrationTest extends IntegrationTestCase
{
    /** Memory of the metamorph Actor run, enough for a script that makes one request. */
    private const METAMORPH_RUN_MEMORY_MBYTES = 256;
    /** Timeout of the metamorph run. It must exceed {@see METAMORPH_ACTOR_WAIT_SECS} plus the hello-world run. */
    private const METAMORPH_RUN_TIMEOUT_SECS = 300;
    /** How long the metamorph Actor waits after storing its token. */
    private const METAMORPH_ACTOR_WAIT_SECS = 240;
    /** How long the test polls for the stored token. It must stay below {@see METAMORPH_ACTOR_WAIT_SECS}, or the run could end first. */
    private const METAMORPH_TOKEN_POLL_BUDGET_SECS = 120;
    /** Seconds between two reads of the stored token. */
    private const METAMORPH_TOKEN_POLL_SECS = 2;
    /** How long hello-world, which replaces the waiting Actor, gets to finish the run after the metamorph. */
    private const METAMORPH_HELLO_WORLD_WAIT_SECS = 300;
    /** How long the cleanup waits for an aborted run to finish. */
    private const METAMORPH_ABORT_WAIT_SECS = 60;

    public function testListRuns(): void
    {
        $client = $this->requireClient();
        $page = $client->runs()->list(new ListOptions(limit: 5), new RunListOptions());
        self::assertLessThanOrEqual(5, count($page->getItems()));
        self::assertSame(count($page->getItems()), $page->getCount());
        self::assertGreaterThanOrEqual(count($page->getItems()), $page->getTotal());
    }

    public function testIterateRuns(): void
    {
        $client = $this->requireClient();
        // Ensure at least one run exists for this account, then iterate with a small total cap and a
        // page size that forces multi-page paging. Runs are shared account state, so the test asserts
        // the cap and shape rather than an exact set, keeping it parallel-safe.
        $client->actor('apify/hello-world')->call(null, null, 120, log: false);
        $count = 0;
        foreach ($client->runs()->iterate(new ListOptions(limit: 3), new RunListOptions(), 2) as $run) {
            self::assertNotNull($run->getId());
            self::assertNotSame('', $run->getId());
            $count++;
        }
        self::assertGreaterThanOrEqual(1, $count);
        self::assertLessThanOrEqual(3, $count, 'the total-item cap (limit) must bound iteration');
    }

    public function testCallRedirectsTheLogOfTheRun(): void
    {
        $client = $this->requireClient();
        $messages = [];

        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: static function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

        self::assertSame('SUCCEEDED', $run->getStatus());
        self::assertNotSame([], $messages, 'the log of the run is redirected');
        foreach ($messages as $message) {
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z /', $message);
        }

        // The log of a finished run is redirected in full too.
        $again = [];
        $client->run((string) $run->getId())->redirectLog(static function (string $message) use (&$again): void {
            $again[] = $message;
        });
        self::assertNotSame([], $again);
    }

    public function testRunActorAndReadOutputs(): void
    {
        $client = $this->requireClient();
        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: false);
        self::assertSame('SUCCEEDED', $run->getStatus());

        self::assertNotNull($client->run((string) $run->getId())->get());

        $log = $client->run((string) $run->getId())->log()->get();
        self::assertNotNull($log);
        self::assertNotSame('', $log);

        $client->run((string) $run->getId())->dataset()->listItems(new DatasetListItemsOptions());
        $client->run((string) $run->getId())->keyValueStore()->getRecord('OUTPUT');
    }

    public function testUpdateRunStatusMessage(): void
    {
        $client = $this->requireClient();
        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: false);
        $runClient = $client->run((string) $run->getId());

        $updated = $runClient->update(['statusMessage' => 'Updated by the PHP client test', 'isStatusMessageTerminal' => true]);

        self::assertSame('Updated by the PHP client test', $updated->getStatusMessage());
        self::assertSame('Updated by the PHP client test', $runClient->get()?->getStatusMessage());
    }

    public function testReadRunStoragesAndLogById(): void
    {
        $client = $this->requireClient();
        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: false);
        $runClient = $client->run((string) $run->getId());

        $dataset = $runClient->dataset()->get();
        self::assertNotNull($dataset);
        self::assertSame($run->getDefaultDatasetId(), $dataset->getId());
        self::assertNotNull($runClient->dataset()->getStatistics());

        $store = $runClient->keyValueStore()->get();
        self::assertNotNull($store);
        self::assertSame($run->getDefaultKeyValueStoreId(), $store->getId());

        $queue = $runClient->requestQueue()->get();
        self::assertNotNull($queue);
        self::assertSame($run->getDefaultRequestQueueId(), $queue->getId());

        $log = $client->log((string) $run->getId())->get();
        self::assertNotNull($log);
        self::assertNotSame('', $log);
    }

    public function testIterateDatasetItemsOfAFinishedRunYieldsEveryItem(): void
    {
        $client = $this->requireClient();
        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: false);
        self::assertSame('SUCCEEDED', $run->getStatus());
        $runClient = $client->run((string) $run->getId());

        $expected = iterator_to_array($runClient->dataset()->iterateItems(), false);
        $live = iterator_to_array($runClient->iterateDatasetItems(new RunIterateDatasetItemsOptions(chunkSize: 1, pollIntervalSecs: 1)), false);

        self::assertSame($expected, $live);
    }

    public function testIterateDatasetItemsReadsItemsWhileTheRunIsStillRunning(): void
    {
        $client = $this->requireClient();
        // An Actor that pushes one item every ten seconds, three times, straight through the API
        // (the Actor runtime provides the token, the dataset ID, and the public API base URL).
        $script = <<<'JS'
            const base = (process.env.APIFY_API_PUBLIC_BASE_URL || 'https://api.apify.com').replace(/\/$/, '');
            const url = `${base}/v2/datasets/${process.env.APIFY_DEFAULT_DATASET_ID}/items?token=${process.env.APIFY_TOKEN}`;
            const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
            (async () => {
                for (let n = 1; n <= 3; n++) {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: { 'content-type': 'application/json' },
                        body: JSON.stringify({ n }),
                    });
                    if (!response.ok) throw new Error(`push failed: ${response.status}`);
                    await sleep(10000);
                }
            })();
            JS;
        $actorId = $this->createBuiltActor($client, 'live', $script);
        try {
            $actorClient = $client->actor($actorId);
            $run = $actorClient->start();
            $runClient = $client->run((string) $run->getId());
            $statusWhenReceived = [];
            $items = [];
            foreach ($runClient->iterateDatasetItems(new RunIterateDatasetItemsOptions(pollIntervalSecs: 1)) as $item) {
                /** @var array<string,mixed> $item */
                $items[] = $item['n'];
                $statusWhenReceived[] = $runClient->get()?->getStatus();
            }

            self::assertSame([1, 2, 3], $items);
            // The first item reached the caller while the Actor was still sleeping before its last push.
            self::assertContains($statusWhenReceived[0], ['READY', 'RUNNING']);
            self::assertTrue($runClient->get()?->isTerminal());
        } finally {
            $client->actor($actorId)->delete();
        }
    }

    public function testMetamorphWithTheRunsOwnTokenTransformsTheRunKeepingItsId(): void
    {
        $client = $this->requireClient();
        // An Actor that stores its run token under `TOKEN` in its key-value store, then waits.
        $waitSecs = self::METAMORPH_ACTOR_WAIT_SECS;
        $script = <<<JS
            const base = (process.env.APIFY_API_PUBLIC_BASE_URL || 'https://api.apify.com').replace(/\/$/, '');
            const url = `\${base}/v2/key-value-stores/\${process.env.APIFY_DEFAULT_KEY_VALUE_STORE_ID}/records/TOKEN?token=\${process.env.APIFY_TOKEN}`;
            (async () => {
                const response = await fetch(url, {
                    method: 'PUT',
                    headers: { 'content-type': 'text/plain' },
                    body: process.env.APIFY_TOKEN,
                });
                if (!response.ok) throw new Error(`storing the token failed: \${response.status}`);
                await new Promise((resolve) => setTimeout(resolve, {$waitSecs} * 1000));
            })();
            JS;
        $actorId = $this->createBuiltActor($client, 'metamorph', $script);
        try {
            $run = $client->actor($actorId)->start(null, new ActorStartOptions(
                memoryMbytes: self::METAMORPH_RUN_MEMORY_MBYTES,
                runTimeoutSecs: self::METAMORPH_RUN_TIMEOUT_SECS,
            ));
            $runId = (string) $run->getId();
            $runClient = $client->run($runId);
            try {
                $store = $client->keyValueStore((string) $run->getDefaultKeyValueStoreId());
                $runToken = null;
                $maxAttempts = intdiv(self::METAMORPH_TOKEN_POLL_BUDGET_SECS, self::METAMORPH_TOKEN_POLL_SECS);
                for ($attempt = 1; $attempt <= $maxAttempts && $runToken === null; $attempt++) {
                    $runToken = $store->getRecord('TOKEN')?->getValue();
                    if ($runToken === null) {
                        self::assertContains($runClient->get()?->getStatus(), ['READY', 'RUNNING'], 'The run ended without storing its token.');
                        sleep(self::METAMORPH_TOKEN_POLL_SECS);
                    }
                }
                self::assertNotEmpty($runToken, 'The run did not store its token in time.');
                // The token must not stay in storage.
                $store->deleteRecord('TOKEN');

                $metamorphed = $this->requireClient(token: $runToken)->run($runId)
                    ->metamorph('apify/hello-world', ['message' => 'Hello from metamorph!']);
                self::assertSame($runId, $metamorphed->getId());

                // Hello-world replaces the waiting Actor, so the run finishes on its own.
                $finished = $runClient->waitForFinish(self::METAMORPH_HELLO_WORLD_WAIT_SECS);
                self::assertSame('SUCCEEDED', $finished->getStatus());
                $helloWorldId = $client->actor('apify/hello-world')->get()?->getId();
                self::assertNotNull($helloWorldId);
                $metamorphs = $finished->get('metamorphs');
                self::assertIsArray($metamorphs);
                self::assertCount(1, $metamorphs);
                self::assertSame($helloWorldId, $metamorphs[0]['actorId'] ?? null);
            } finally {
                // Aborting a finished run returns it unchanged.
                $runClient->abort();
                $runClient->waitForFinish(self::METAMORPH_ABORT_WAIT_SECS);
                $runClient->delete();
            }
        } finally {
            $client->actor($actorId)->delete();
        }
    }

    /**
     * Creates an Actor with the script as {@code main.js}, waits for its build, and returns its ID. The caller deletes
     * the Actor.
     */
    private function createBuiltActor(ApifyClient $client, string $label, string $mainJs): string
    {
        /** @var array{versions: list<array{sourceFiles: list<array<string,mixed>>}>} $definition */
        $definition = self::minimalActor(self::uniqueName($label));
        $definition['versions'][0]['sourceFiles'][1]['content'] = $mainJs;
        $actorId = (string) $client->actors()->create($definition)->getId();
        try {
            $build = $client->actor($actorId)->build('0.0');
            self::assertSame('SUCCEEDED', $client->build((string) $build->getId())->waitForFinish(300)->getStatus());
        } catch (\Throwable $e) {
            $client->actor($actorId)->delete();
            throw $e;
        }
        return $actorId;
    }

    public function testRunsListAcceptsTheDeploymentFilter(): void
    {
        $client = $this->requireClient();
        // A test-owned Actor whose run keeps running, so the listing is isolated from other tests. The run is
        // aborted at the end, so it can be given a lifetime that outlasts the retries below.
        $actorId = $this->createBuiltActor($client, 'deploy', 'setTimeout(() => {}, 600000);');
        try {
            $actor = $client->actor($actorId);
            $runId = (string) $actor->start()->getId();
            $running = new RunListOptions(status: ['RUNNING']);
            $standbyOnly = new RunListOptions(status: ['RUNNING'], deployment: ['SINGLE_TENANT']);
            // Newest first, so the 50 runs read account-wide include this one.
            $newestFirst = new ListOptions(limit: 50, desc: true);

            // Run listings lag: wait until the running run shows up without the filter, then check that the same
            // listing with the deployment filter leaves it out, as it is not a Standby run.
            self::assertEventuallyIterated(
                [$runId],
                fn (): array => self::listedRunIds($actor->runs(), new ListOptions(), $running),
                'running run',
            );
            self::assertArrayNotHasKey($runId, self::listedRunIds($actor->runs(), new ListOptions(), $standbyOnly));

            self::assertEventuallyIterated(
                [$runId],
                fn (): array => self::listedRunIds($client->runs(), $newestFirst, $running),
                'running run (account-wide)',
            );
            self::assertArrayNotHasKey($runId, self::listedRunIds($client->runs(), $newestFirst, $standbyOnly));

            $client->run($runId)->abort();
        } finally {
            $client->actor($actorId)->delete();
        }
    }

    /**
     * The IDs of the runs a listing yields, as a set (ID => true).
     *
     * @return array<string,true>
     */
    private static function listedRunIds(RunCollectionClient $runs, ListOptions $options, RunListOptions $filter): array
    {
        $ids = [];
        foreach ($runs->iterate($options, $filter) as $listed) {
            $ids[(string) $listed->getId()] = true;
        }
        return $ids;
    }

    public function testRunUrlFieldsAreNormalized(): void
    {
        $client = $this->requireClient();
        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: false);

        foreach (['consoleUrl', 'containerUrl'] as $field) {
            $url = $run->get($field);
            if (is_string($url)) {
                self::assertSame(UrlNormalizer::normalize($url), $url, "$field must be returned normalized");
            }
        }
    }

    public function testLastRunAccess(): void
    {
        $client = $this->requireClient();
        $client->actor('apify/hello-world')->call(null, null, 120, log: false);

        $lastRun = $client->actor('apify/hello-world')->lastRun(new LastRunOptions(status: 'SUCCEEDED'))->get();
        self::assertNotNull($lastRun);
        self::assertSame('SUCCEEDED', $lastRun->getStatus());

        $byOrigin = $client->actor('apify/hello-world')
            ->lastRun(new LastRunOptions(status: 'SUCCEEDED', origin: 'API'))
            ->get();
        self::assertNotNull($byOrigin);
        self::assertSame('SUCCEEDED', $byOrigin->getStatus());
    }
}
