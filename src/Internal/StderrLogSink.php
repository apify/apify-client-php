<?php

declare(strict_types=1);

namespace Apify\Client\Internal;

/**
 * The default target of the log redirection of a run: each message goes to the standard error stream, behind a
 * prefix of the Actor name and the run ID.
 *
 * @internal
 */
final class StderrLogSink
{
    /** @var resource|null */
    private $stream;

    /**
     * @param string        $prefix put before every message
     * @param resource|null $stream the stream to write to, {@code null} for {@code php://stderr}
     */
    public function __construct(private string $prefix, $stream = null)
    {
        $this->stream = $stream;
    }

    /** The sink of a run: {@code "{actorName} runId:{runId} -> "} in front of every message. */
    public static function forRun(?string $actorName, string $runId): self
    {
        $parts = array_filter([$actorName ?? '', $runId === '' ? '' : 'runId:' . $runId], static fn (string $part): bool => $part !== '');
        return new self(implode(' ', $parts) . ' -> ');
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function __invoke(string $message): void
    {
        if ($this->stream === null) {
            $opened = fopen('php://stderr', 'wb');
            if ($opened === false) {
                return;
            }
            $this->stream = $opened;
        }
        fwrite($this->stream, $this->prefix . $message . PHP_EOL);
    }
}
