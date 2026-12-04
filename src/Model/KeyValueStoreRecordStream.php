<?php

declare(strict_types=1);

namespace Apify\Client\Model;

use Psr\Http\Message\StreamInterface;

/**
 * A record of a key-value store whose bytes are read incrementally. {@see getStream()} is open until it is read
 * to the end or closed.
 */
final class KeyValueStoreRecordStream
{
    public function __construct(
        private string $key,
        private StreamInterface $stream,
        private ?string $contentType,
    ) {
    }

    /** The record key. */
    public function getKey(): string
    {
        return $this->key;
    }

    /** The raw record bytes, as a stream. */
    public function getStream(): StreamInterface
    {
        return $this->stream;
    }

    /** The record's MIME type, as reported by the API. */
    public function getContentType(): ?string
    {
        return $this->contentType;
    }
}
