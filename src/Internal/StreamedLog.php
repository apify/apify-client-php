<?php

declare(strict_types=1);

namespace Apify\Client\Internal;

use Apify\Client\Exception\ApifyClientException;
use Apify\Client\Options\LogOptions;
use Apify\Client\Resource\LogClient;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Redirects the raw log of a run to a sink, one message at a time, while the run produces it.
 *
 * A message starts with an ISO timestamp. A line without one continues the message before it, and is redirected as
 * a message of its own when it arrives in a later chunk than that message.
 *
 * The API serves the log of a run that has not logged anything yet as an empty stream that ends at once, so the
 * stream is reopened until the first bytes arrive. A stream that broke off after it had delivered data is reopened
 * too. The API cannot continue a log stream from a given point, so the reopened stream replays the log from its start,
 * and the messages that were redirected already are skipped. A stream that ends after delivering data while the run
 * has not finished was cut as well, whether or not the transport reports an error, so it is reopened. A stream that
 * ends after the run has finished carried the whole log.
 *
 * @internal
 */
final class StreamedLog
{
    /** Matches the start of a message: a timestamp at the start of a line. */
    private const MESSAGE_START = '/(?:\n|^)(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z)/';

    /** The format of the timestamp that a message starts with. */
    private const TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    /**
     * The pause before the first reopen of a stream that ended before the run logged anything. Each further reopen
     * doubles it up to {@see EMPTY_STREAM_MAX_RETRY_MILLIS}, which bounds the request rate while a run waits long to
     * start, for example for free memory.
     */
    private const EMPTY_STREAM_RETRY_MILLIS = 500;

    /** The upper bound of the pause between reopens of an empty stream. */
    private const EMPTY_STREAM_MAX_RETRY_MILLIS = 5000;

    /** The pause before a stream that broke off is reopened. */
    private const BROKEN_STREAM_REOPEN_MILLIS = 1000;

    /** The pause before a read that returned nothing, although the stream has not ended, is repeated. */
    private const EMPTY_READ_PAUSE_MICROS = 50_000;

    private const READ_CHUNK_BYTES = 8192;

    /**
     * The least time left for which a stream is opened. A request with a shorter timeout cannot get its response
     * in time, so it fails, and the client retries it.
     */
    public const MIN_STREAM_TIMEOUT_SECS = 0.5;

    private const MICROS_PER_MILLI = 1000;

    private const MILLIS_PER_SEC = 1000;

    private const OUTCOME_ENDED = 'ended';
    private const OUTCOME_BROKE_OFF = 'broke-off';
    private const OUTCOME_DEADLINE = 'deadline';

    /** @var callable(string): void */
    private $sink;

    private ?string $since;

    private bool $receivedData = false;

    /** The timestamp of the last redirected message, and how many redirected messages carry it. */
    private ?string $lastRedirectedAt = null;
    private int $redirectedAtLastTimestamp = 0;

    /** A reopened stream replays the messages before this timestamp, and the first {@see $replaySkipCount} at it. */
    private ?string $replayedUntil = null;
    private int $replaySkipCount = 0;

    /** Whether the last message was left out, so the lines that continue it are left out too. */
    private bool $lastMessageSkipped = false;

    /** Whether anything has reached the sink, so a reopened stream replays it. */
    private bool $redirectedAnything = false;

    /**
     * @param callable(string): void $sink  receives each message
     * @param DateTimeInterface|null $since redirect only the messages logged at this time or later
     */
    public function __construct(private LogClient $logClient, callable $sink, ?DateTimeInterface $since = null)
    {
        $this->sink = $sink;
        $this->since = $since === null
            ? null
            : DateTimeImmutable::createFromInterface($since)->setTimezone(new DateTimeZone('UTC'))->format(self::TIMESTAMP_FORMAT);
    }

    /**
     * Redirects the log until the run has finished and its log is read to the end, or until the deadline.
     *
     * @param callable(): bool $runFinished whether the run has finished, asked when a stream ends
     * @param float|null       $deadline    a {@code microtime(true)} value at which to stop, {@code null} for none
     *
     * @throws ApifyClientException if a reopened stream is cut again before it reaches the last redirected message
     */
    public function redirect(callable $runFinished, ?float $deadline = null): void
    {
        $emptyRetryMillis = self::EMPTY_STREAM_RETRY_MILLIS;
        while (!self::passed($deadline)) {
            $timeLeft = $deadline === null ? null : $deadline - microtime(true);
            if ($timeLeft !== null && $timeLeft < self::MIN_STREAM_TIMEOUT_SECS) {
                return;
            }
            try {
                // A read that waits for a quiet run must not outlast the deadline, so the stream gets the time left.
                $stream = $this->logClient->stream(new LogOptions(raw: true), $timeLeft);
            } catch (Exception $e) {
                // A request that was still going when the time ran out is not a failure of the redirection.
                if (self::passed($deadline)) {
                    return;
                }
                throw $e;
            }
            if ($stream === null) {
                return;
            }
            $outcome = $this->redirectStream($stream, $deadline, $runFinished);
            if ($outcome === self::OUTCOME_DEADLINE) {
                return;
            }
            if ($this->receivedData) {
                if ($outcome === self::OUTCOME_ENDED) {
                    return;
                }
                self::pause(self::BROKEN_STREAM_REOPEN_MILLIS, $deadline);
                continue;
            }
            if ($runFinished()) {
                // A run that finished without a stream delivering anything: read what it logged in one request.
                $this->redirectWholeLog();
                return;
            }
            self::pause($emptyRetryMillis, $deadline);
            $emptyRetryMillis = min($emptyRetryMillis * 2, self::EMPTY_STREAM_MAX_RETRY_MILLIS);
        }
    }

    private function redirectWholeLog(): void
    {
        $log = $this->logClient->get(new LogOptions(raw: true));
        if ($log !== null && $log !== '') {
            $this->receivedData = true;
            $this->redirectMessages($log);
        }
    }

    /**
     * Redirects one stream until it ends, breaks off, or the deadline passes. A stream that ends cleanly after it
     * delivered data while the run has not finished was cut, which the transport does not always report as an error.
     *
     * @param callable(): bool $runFinished
     *
     * @return self::OUTCOME_*
     */
    private function redirectStream(StreamInterface $stream, ?float $deadline, callable $runFinished): string
    {
        // A chunk may end in the middle of a line. The incomplete rest waits here for the next chunk.
        $remainder = '';
        $outcome = self::OUTCOME_ENDED;
        while (!$stream->eof()) {
            if (self::passed($deadline)) {
                $outcome = self::OUTCOME_DEADLINE;
                break;
            }
            try {
                $chunk = $stream->read(self::READ_CHUNK_BYTES);
            } catch (RuntimeException $e) {
                if (self::passed($deadline)) {
                    // The read timed out because the time ran out, which is not a cut.
                    $outcome = self::OUTCOME_DEADLINE;
                    break;
                }
                // A stream that failed before it delivered anything is not a cut, so it is not reopened.
                if (!$this->receivedData) {
                    throw $e;
                }
                return $this->reopenAfterCut($stream, $e);
            }
            if ($chunk === '') {
                usleep(self::EMPTY_READ_PAUSE_MICROS);
                continue;
            }
            $this->receivedData = true;
            $text = $remainder . $chunk;
            // Everything before the last end of line is complete.
            $lastNewline = strrpos($text, "\n");
            if ($lastNewline === false) {
                $remainder = $text;
                continue;
            }
            $remainder = substr($text, $lastNewline);
            $this->redirectMessages(substr($text, 0, $lastNewline));
        }

        if ($outcome === self::OUTCOME_ENDED && $this->receivedData && !$runFinished()) {
            return $this->reopenAfterCut($stream, null);
        }

        // Maybe it is incomplete, maybe it is the last message without an end of line.
        $this->redirectMessages($remainder);
        $stream->close();
        return $outcome;
    }

    /**
     * Prepares the reopening of a stream that was cut. The reopened stream replays the log, so the unfinished line is
     * dropped and the messages redirected so far are skipped.
     *
     * @return self::OUTCOME_BROKE_OFF
     *
     * @throws ApifyClientException if the stream is a reopened one that was cut before it got as far as the one before
     */
    private function reopenAfterCut(StreamInterface $stream, ?RuntimeException $cause): string
    {
        if (!$this->replayCaughtUp()) {
            throw new ApifyClientException(
                'Log redirection stopped: the reopened log stream was cut again before it reached the last redirected message.',
                0,
                $cause
            );
        }
        $this->replayedUntil = $this->lastRedirectedAt;
        $this->replaySkipCount = $this->redirectedAtLastTimestamp;
        // The reopened stream starts with what was redirected already, lines without a timestamp included. If
        // nothing was, because the cut came in the first line, that text has not been seen yet.
        $this->lastMessageSkipped = $this->redirectedAnything;
        $stream->close();
        return self::OUTCOME_BROKE_OFF;
    }

    /** Whether the current stream got at least as far as the stream before it. */
    private function replayCaughtUp(): bool
    {
        return $this->replayedUntil === null || $this->replaySkipCount === 0;
    }

    /** Whether a message of a reopened stream was redirected before the stream was reopened. */
    private function isReplayed(string $timestamp): bool
    {
        if ($this->replayedUntil === null) {
            return false;
        }
        if ($timestamp < $this->replayedUntil) {
            return true;
        }
        if ($timestamp === $this->replayedUntil && $this->replaySkipCount > 0) {
            $this->replaySkipCount--;
            return true;
        }
        $this->replayedUntil = null;
        return false;
    }

    private function rememberRedirected(string $timestamp): void
    {
        if ($timestamp === $this->lastRedirectedAt) {
            $this->redirectedAtLastTimestamp++;
        } else {
            $this->lastRedirectedAt = $timestamp;
            $this->redirectedAtLastTimestamp = 1;
        }
    }

    /** Splits complete text into messages and hands each one to the sink. */
    private function redirectMessages(string $text): void
    {
        $parts = preg_split(self::MESSAGE_START, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return;
        }
        // Text before the first timestamp continues a message that an earlier chunk started.
        $leading = trim((string) array_shift($parts));
        if ($leading !== '' && !$this->lastMessageSkipped) {
            ($this->sink)($leading);
            $this->redirectedAnything = true;
        }

        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            $timestamp = $parts[$i];
            $this->lastMessageSkipped = $this->isReplayed($timestamp) || ($this->since !== null && $timestamp < $this->since);
            if ($this->lastMessageSkipped) {
                continue;
            }
            // The original log level is not available, so every message is redirected as it is.
            ($this->sink)(trim($timestamp . $parts[$i + 1]));
            $this->redirectedAnything = true;
            $this->rememberRedirected($timestamp);
        }
    }

    /**
     * Whether the deadline has passed. The answer changes with the time, so it is asked again, not remembered.
     *
     * @phpstan-impure
     */
    private static function passed(?float $deadline): bool
    {
        return $deadline !== null && microtime(true) >= $deadline;
    }

    /** Sleeps for the given time, or until the deadline if that comes first. */
    private static function pause(int $millis, ?float $deadline): void
    {
        if ($deadline !== null) {
            $millis = min($millis, max(0, (int) floor(($deadline - microtime(true)) * self::MILLIS_PER_SEC)));
        }
        if ($millis > 0) {
            usleep($millis * self::MICROS_PER_MILLI);
        }
    }
}
