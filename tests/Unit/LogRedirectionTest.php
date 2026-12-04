<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\ApifyClient;
use Apify\Client\Exception\ApifyClientException;
use Apify\Client\Exception\TransportException;
use Apify\Client\Http\HttpClientInterface;
use Apify\Client\Internal\Json;
use Apify\Client\Internal\StderrLogSink;
use Apify\Client\Internal\StreamedLog;
use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/** Tests of the log redirection of {@code call()} and of {@see \Apify\Client\Resource\RunClient::redirectLog()}. */
final class LogRedirectionTest extends TestCase
{
    private const LOG = "2024-05-01T10:00:00.000Z ACTOR: starting\n2024-05-01T10:00:01.000Z hello\n  continued\n2024-05-01T10:00:02.000Z bye\n";

    private static function runBody(string $status): string
    {
        return Json::encode(['data' => ['id' => 'r1', 'actId' => 'a1', 'status' => $status]]);
    }

    private function client(MockTransport $transport): ApifyClient
    {
        return new ApifyClient(token: 't', maxRetries: 0, minDelayBetweenRetriesMillis: 1, httpClient: $transport);
    }

    /** @return list<string> the path of each received request, without the API version */
    private static function paths(MockTransport $transport): array
    {
        return array_map(
            static fn (RequestInterface $request): string => str_replace('/v2', '', $request->getUri()->getPath()) . ($request->getUri()->getQuery() === '' ? '' : '?' . $request->getUri()->getQuery()),
            $transport->received
        );
    }

    public function testCallRedirectsTheLogOfTheRunToTheGivenTarget(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(201, self::runBody('READY'))
            ->queueResponse(200, self::LOG)
            ->queueResponse(200, self::runBody('SUCCEEDED'))
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $run = $this->client($transport)->actor('a1')->call(null, null, 60, log: $sink);

        self::assertSame('SUCCEEDED', $run->getStatus());
        self::assertSame([
            '2024-05-01T10:00:00.000Z ACTOR: starting',
            "2024-05-01T10:00:01.000Z hello\n  continued",
            '2024-05-01T10:00:02.000Z bye',
        ], $sink->messages);
        $paths = self::paths($transport);
        self::assertSame('/actors/a1/runs', explode('?', $paths[0])[0]);
        self::assertSame('/actor-runs/r1/log?stream=1&raw=1', $paths[1]);
        // The run is asked for once the stream ends, to tell a finished log from a cut one.
        self::assertSame('/actor-runs/r1', $paths[2]);
        self::assertStringStartsWith('/actor-runs/r1?waitForFinish=', $paths[3]);
        self::assertCount(4, $paths);
    }

    public function testTaskCallRedirectsTheLogToo(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(201, self::runBody('READY'))
            ->queueResponse(200, "2024-05-01T10:00:00.000Z one\n")
            ->queueResponse(200, self::runBody('SUCCEEDED'))
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->task('t1')->call(null, null, null, null, $sink);

        self::assertSame(['2024-05-01T10:00:00.000Z one'], $sink->messages);
    }

    public function testCallWithoutRedirectionOnlyStartsAndPolls(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(201, self::runBody('READY'))
            ->queueResponse(200, self::runBody('SUCCEEDED'));

        $this->client($transport)->actor('a1')->call(log: false);

        self::assertCount(2, $transport->received);
    }

    public function testTheDefaultTargetNeedsTheRunAndTheActorForThePrefix(): void
    {
        // The run finished without logging anything, so nothing is written to the standard error stream.
        $transport = (new MockTransport())
            ->queueResponse(201, self::runBody('READY'))
            ->queueResponse(200, self::runBody('SUCCEEDED'))
            ->queueResponse(200, Json::encode(['data' => ['id' => 'a1', 'name' => 'my-actor']]))
            ->queueResponse(200, '')
            ->queueResponse(200, self::runBody('SUCCEEDED'))
            ->queueResponse(200, '')
            ->queueResponse(200, self::runBody('SUCCEEDED'));

        $run = $this->client($transport)->actor('a1')->call();

        self::assertSame('SUCCEEDED', $run->getStatus());
        $paths = self::paths($transport);
        self::assertSame('/actor-runs/r1', $paths[1]);
        self::assertSame('/actors/a1', $paths[2]);
        self::assertSame('/actor-runs/r1/log?stream=1&raw=1', $paths[3]);
        self::assertSame('/actor-runs/r1', $paths[4]);
        self::assertSame('/actor-runs/r1/log?raw=1', $paths[5]);
    }

    public function testAFailureToSetUpTheRedirectionStillReturnsTheRun(): void
    {
        $error = Json::encode(['error' => ['type' => 'invalid-request', 'message' => 'no log for you']]);
        $transport = (new MockTransport())
            ->queueResponse(201, self::runBody('READY'))
            ->queueResponse(400, $error)
            ->queueResponse(200, self::runBody('SUCCEEDED'));

        // The run is fetched for the default prefix and the request fails. This prints one warning to STDERR.
        $run = $this->client($transport)->actor('a1')->call();

        self::assertSame('SUCCEEDED', $run->getStatus());
        self::assertCount(3, $transport->received);
    }

    public function testAStreamThatEndedEmptyIsReopenedWhileTheRunGoesOn(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(200, '')
            ->queueResponse(200, self::runBody('RUNNING'))
            ->queueResponse(200, "2024-05-01T10:00:00.000Z first\n")
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['2024-05-01T10:00:00.000Z first'], $sink->messages);
        self::assertSame([true, false, true, false], $transport->streamed);
    }

    public function testACutStreamIsReopenedAndResumesAfterTheLastRedirectedMessage(): void
    {
        $log = "2024-05-01T10:00:00.000Z a\n2024-05-01T10:00:00.000Z b\n2024-05-01T10:00:01.000Z c\n";
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream([$log], new RuntimeException('connection reset'))))
            ->queueResponse(200, $log . "2024-05-01T10:00:02.000Z d\n")
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame([
            '2024-05-01T10:00:00.000Z a',
            '2024-05-01T10:00:00.000Z b',
            '2024-05-01T10:00:01.000Z c',
            '2024-05-01T10:00:02.000Z d',
        ], $sink->messages);
        self::assertCount(3, $transport->received);
    }

    public function testAStreamThatBreaksOffAgainBeforeCatchingUpStopsTheRedirection(): void
    {
        $log = "2024-05-01T10:00:00.000Z a\n";
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream([$log], new RuntimeException('first cut'))))
            ->queueRawResponse(new Response(200, [], new ScriptedStream([], new RuntimeException('second cut'))));
        $sink = new MessageCollector();

        $this->expectException(ApifyClientException::class);
        $this->expectExceptionMessage('was cut again');
        $this->client($transport)->run('r1')->redirectLog($sink);
    }

    public function testAStreamThatEndsCleanlyWhileTheRunGoesOnIsReopened(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(200, "2024-05-01T10:00:00.000Z a\n2024-05-01T10:00:01.000Z b\n")
            ->queueResponse(200, self::runBody('RUNNING'))
            ->queueResponse(200, "2024-05-01T10:00:00.000Z a\n2024-05-01T10:00:01.000Z b\n2024-05-01T10:00:02.000Z c\n")
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['2024-05-01T10:00:00.000Z a', '2024-05-01T10:00:01.000Z b', '2024-05-01T10:00:02.000Z c'], $sink->messages);
        self::assertSame([true, false, true, false], $transport->streamed);
    }

    public function testWaitSecsBoundsAQuietStream(): void
    {
        $transport = (new MockTransport())->queueRawResponse(new Response(200, [], new ScriptedStream([], null, 100_000, true)));
        $sink = new MessageCollector();

        $start = microtime(true);
        $this->client($transport)->run('r1')->redirectLog($sink, null, 1);

        self::assertLessThan(2.5, microtime(true) - $start);
        self::assertSame([], $sink->messages);
        self::assertCount(1, $transport->received);
        // The stream is opened with the time left as its timeout.
        self::assertGreaterThan(0.0, $transport->timeouts[0]);
        self::assertLessThanOrEqual(1.0, $transport->timeouts[0]);
    }

    public function testAReadThatFailsAfterTheDeadlineIsNotACut(): void
    {
        $transport = (new MockTransport())->queueRawResponse(new Response(200, [], new ScriptedStream([], new RuntimeException('read timed out'), 1_200_000)));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink, null, 1);

        self::assertCount(1, $transport->received);
    }

    public function testCallWaitsOnlyTheTimeThatIsLeftAfterTheRedirection(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(201, self::runBody('READY'))
            ->queueRawResponse(new Response(200, [], new ScriptedStream([], null, 100_000, true)))
            ->queueResponse(200, self::runBody('RUNNING'));

        $run = $this->client($transport)->actor('a1')->call(null, null, 1, log: new MessageCollector());

        self::assertSame('RUNNING', $run->getStatus());
        self::assertSame('0', explode('waitForFinish=', self::paths($transport)[2])[1]);
    }

    public function testTheDefaultTargetWritesPrefixedLinesToStderr(): void
    {
        $root = dirname(__DIR__, 2);
        $script = tempnam(sys_get_temp_dir(), 'apify_log_');
        self::assertNotFalse($script);
        $run = static fn (string $status): string => var_export(self::runBody($status), true);
        $program = '<?php
require ' . var_export($root . '/vendor/autoload.php', true) . ';
$transport = (new Apify\Client\Tests\Unit\MockTransport())
    ->queueResponse(201, ' . $run('READY') . ')
    ->queueResponse(200, ' . $run('RUNNING') . ')
    ->queueResponse(200, \'{"data":{"id":"a1","name":"my-actor"}}\')
    ->queueResponse(200, "2024-05-01T10:00:00.000Z hello\n")
    ->queueResponse(200, ' . $run('SUCCEEDED') . ')
    ->queueResponse(200, ' . $run('SUCCEEDED') . ');
$client = new Apify\Client\ApifyClient(token: \'t\', maxRetries: 0, httpClient: $transport);
$client->actor(\'a1\')->call();
';
        try {
            file_put_contents($script, $program);
            $process = proc_open([PHP_BINARY, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);

            self::assertSame(0, $exit, (string) $stderr);
            self::assertStringContainsString("my-actor runId:r1 -> 2024-05-01T10:00:00.000Z hello\n", (string) $stderr);
            self::assertStringNotContainsString('hello', (string) $stdout);
        } finally {
            unlink($script);
        }
    }

    public function testSinceAlsoSkipsTheContinuationOfASkippedMessage(): void
    {
        $chunks = ["2024-05-01T10:00:00.000Z old error\n", "    at oldFrame()\n2024-05-01T10:00:02.000Z new\n"];
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream($chunks)))
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink, new DateTimeImmutable('2024-05-01T10:00:01Z'));

        self::assertSame(['2024-05-01T10:00:02.000Z new'], $sink->messages);
    }

    public function testAnUntimestampedFirstLineIsNotRedirectedAgainByAReopenedStream(): void
    {
        $log = "Starting container\n2024-05-01T10:00:00.000Z a\n";
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream([$log], new RuntimeException('connection reset'))))
            ->queueResponse(200, $log . "2024-05-01T10:00:01.000Z b\n")
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['Starting container', '2024-05-01T10:00:00.000Z a', '2024-05-01T10:00:01.000Z b'], $sink->messages);
    }

    public function testAFirstLineThatIsCutBeforeItsEndIsRedirectedByTheReopenedStream(): void
    {
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream(['Starting contai'], new RuntimeException('connection reset'))))
            ->queueResponse(200, "Starting container\n2024-05-01T10:00:00.000Z a\n")
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['Starting container', '2024-05-01T10:00:00.000Z a'], $sink->messages);
    }

    public function testAReadThatFailsAfterTheDeadlineWhileTheLogIsReplayedIsNotACutAgain(): void
    {
        // The reopened stream replays only the first message when its read fails after the deadline. It has not
        // caught up with the stream before it, which would be an error if the stream were cut within the time.
        $first = new ScriptedStream(["2024-05-01T10:00:00.000Z a\n2024-05-01T10:00:01.000Z b\n"], new RuntimeException('connection reset'));
        $second = new ScriptedStream(["2024-05-01T10:00:00.000Z a\n"], new RuntimeException('read timed out'), 600_000);
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], $first))
            ->queueRawResponse(new Response(200, [], $second));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink, null, 2);

        self::assertSame(['2024-05-01T10:00:00.000Z a', '2024-05-01T10:00:01.000Z b'], $sink->messages);
        self::assertCount(2, $transport->received);
    }

    public function testACutInsideALaterLineOfTheOpeningTextLosesNothing(): void
    {
        $log = "Starting container\nPulling image\n2024-05-01T10:00:00.000Z a\n";
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream(["Starting container\n", 'Pulling im'], new RuntimeException('connection reset'))))
            ->queueResponse(200, $log)
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['Starting container', 'Pulling image', '2024-05-01T10:00:00.000Z a'], $sink->messages);
    }

    public function testACutInsideAContinuationLineLosesNothing(): void
    {
        $log = "2024-05-01T10:00:00.000Z error\n  at f1\n  at f2\n2024-05-01T10:00:01.000Z b\n";
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream(["2024-05-01T10:00:00.000Z error\n  at f1\n  at", ' f2'], new RuntimeException('connection reset'))))
            ->queueResponse(200, $log)
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        // The lines of the message that arrive after its first chunk are redirected as a message of their own.
        self::assertSame(["2024-05-01T10:00:00.000Z error\n  at f1", 'at f2', '2024-05-01T10:00:01.000Z b'], $sink->messages);
    }

    public function testAReopenedStreamThatEndsCleanlyBeforeCatchingUpStopsTheRedirection(): void
    {
        $transport = (new MockTransport())
            ->queueResponse(200, "2024-05-01T10:00:00.000Z a\n")
            ->queueResponse(200, self::runBody('RUNNING'))
            ->queueResponse(200, '')
            ->queueResponse(200, self::runBody('RUNNING'));
        $sink = new MessageCollector();

        try {
            $this->client($transport)->run('r1')->redirectLog($sink);
            self::fail('expected ApifyClientException');
        } catch (ApifyClientException $e) {
            self::assertStringContainsString('was cut again', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
        self::assertSame(['2024-05-01T10:00:00.000Z a'], $sink->messages);
    }

    public function testAReadThatFailsAfterTheDeadlineKeepsWhatWasRedirected(): void
    {
        $stream = new ScriptedStream(["2024-05-01T10:00:00.000Z a\n"], new RuntimeException('read timed out'), 600_000);
        $transport = (new MockTransport())->queueRawResponse(new Response(200, [], $stream));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink, null, 1);

        self::assertSame(['2024-05-01T10:00:00.000Z a'], $sink->messages);
        self::assertCount(1, $transport->received);
    }

    public function testNoStreamIsOpenedWithTooLittleTimeLeft(): void
    {
        // The run has not logged anything yet, so the empty stream is reopened until the deadline, which falls a
        // millisecond after a pause ends. A stream request with a timeout below the minimum fails, as it does
        // against the real API.
        $mock = (new MockTransport())->queueResponse(200, '')->queueResponse(200, '')->queueResponse(200, '');
        $client = new ApifyClient(token: 't', maxRetries: 0, minDelayBetweenRetriesMillis: 1, httpClient: new MinStreamTimeoutTransport($mock));
        $streamedLog = new StreamedLog($client->run('r1')->log(), new MessageCollector());

        $start = microtime(true);
        $streamedLog->redirect(static fn (): bool => false, $start + 1.5009);

        self::assertLessThan(2.5, microtime(true) - $start);
        self::assertSame(2, $mock->callCount());
    }

    public function testSinceSkipsOlderMessages(): void
    {
        $transport = (new MockTransport())->queueResponse(200, self::LOG)->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink, new DateTimeImmutable('2024-05-01T10:00:01Z'));

        self::assertSame(["2024-05-01T10:00:01.000Z hello\n  continued", '2024-05-01T10:00:02.000Z bye'], $sink->messages);
    }

    public function testALineWithoutATimestampInALaterChunkIsRedirectedAsItIs(): void
    {
        $chunks = ["2024-05-01T10:00:00.000Z first\n", "  more of first\n2024-05-01T10:00:01.000Z second\n"];
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream($chunks)))
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['2024-05-01T10:00:00.000Z first', 'more of first', '2024-05-01T10:00:01.000Z second'], $sink->messages);
    }

    public function testAMessageThatEndsInTheMiddleOfAChunkIsJoinedWithItsRest(): void
    {
        $chunks = ['2024-05-01T10:00:00.000Z fir', "st\n2024-05-01T10:00:01.000Z second"];
        $transport = (new MockTransport())
            ->queueRawResponse(new Response(200, [], new ScriptedStream($chunks)))
            ->queueResponse(200, self::runBody('SUCCEEDED'));
        $sink = new MessageCollector();

        $this->client($transport)->run('r1')->redirectLog($sink);

        self::assertSame(['2024-05-01T10:00:00.000Z first', '2024-05-01T10:00:01.000Z second'], $sink->messages);
    }

    public function testStderrSinkPrefixesEveryMessage(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);

        $sink = new StderrLogSink('my-actor runId:r1 -> ', $stream);
        $sink('one');
        $sink('two');

        rewind($stream);
        self::assertSame("my-actor runId:r1 -> one\nmy-actor runId:r1 -> two\n", stream_get_contents($stream));
    }

    public function testTheSinkOfARunNamesTheActorAndTheRun(): void
    {
        self::assertSame('my-actor runId:r1 -> ', StderrLogSink::forRun('my-actor', 'r1')->getPrefix());
        self::assertSame('runId:r1 -> ', StderrLogSink::forRun(null, 'r1')->getPrefix());
        self::assertSame(' -> ', StderrLogSink::forRun(null, '')->getPrefix());
    }
}

/** Collects the messages that a log redirection hands over. */
final class MessageCollector
{
    /** @var list<string> */
    public array $messages = [];

    public function __invoke(string $message): void
    {
        $this->messages[] = $message;
    }
}

/** A readable stream that delivers its chunks one by one, then ends, fails with the given error, or goes quiet. */
final class ScriptedStream implements StreamInterface
{
    /**
     * @param list<string> $chunks      delivered one per read
     * @param Throwable|null $thenFail  thrown by the read after the chunks, instead of ending the stream
     * @param int          $waitMicros  how long each read waits first
     * @param bool         $endless     whether the stream never ends, so a read after the chunks returns nothing
     */
    public function __construct(
        private array $chunks,
        private ?Throwable $thenFail = null,
        private int $waitMicros = 0,
        private bool $endless = false,
    ) {
    }

    public function __toString(): string
    {
        return '';
    }

    public function close(): void
    {
        $this->chunks = [];
        $this->thenFail = null;
    }

    public function detach()
    {
        return null;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        return 0;
    }

    public function eof(): bool
    {
        return !$this->endless && $this->chunks === [] && $this->thenFail === null;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('not seekable');
    }

    public function rewind(): void
    {
        throw new RuntimeException('not seekable');
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('not writable');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        if ($this->waitMicros > 0) {
            usleep($this->waitMicros);
        }
        if ($this->chunks !== []) {
            return (string) array_shift($this->chunks);
        }
        if ($this->thenFail !== null) {
            throw $this->thenFail;
        }
        return '';
    }

    public function getContents(): string
    {
        return '';
    }

    public function getMetadata(?string $key = null)
    {
        return $key === null ? [] : null;
    }
}

/** Fails the requests that open a stream with less than the minimum timeout, as the API would. */
final class MinStreamTimeoutTransport implements HttpClientInterface
{
    public function __construct(private MockTransport $inner)
    {
    }

    public function send(RequestInterface $request, float $timeoutSecs): ResponseInterface
    {
        return $this->inner->send($request, $timeoutSecs);
    }

    public function sendStreaming(RequestInterface $request, float $timeoutSecs): ResponseInterface
    {
        if ($timeoutSecs < StreamedLog::MIN_STREAM_TIMEOUT_SECS) {
            throw new TransportException('timed out', null, true);
        }
        return $this->inner->sendStreaming($request, $timeoutSecs);
    }
}
