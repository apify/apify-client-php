<?php

declare(strict_types=1);

namespace Apify\Client\Http;

use Apify\Client\Exception\TransportException;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The default {@see HttpClientInterface}, backed by Guzzle. Error statuses are returned as responses. Connection
 * failures and timeouts throw {@see TransportException}.
 */
final class GuzzleHttpClient implements NoRedirectHttpClientInterface
{
    /** Connection-establishment timeout (distinct from the per-request timeout the client applies). */
    private const CONNECT_TIMEOUT_SECS = 30.0;

    /** The cURL error number of a timed-out operation ({@code CURLE_OPERATION_TIMEDOUT}). */
    private const CURLE_OPERATION_TIMEDOUT = 28;

    private Guzzle $client;

    public function __construct(?Guzzle $client = null)
    {
        $this->client = $client ?? new Guzzle();
    }

    public function send(RequestInterface $request, float $timeoutSecs): ResponseInterface
    {
        return $this->doSend($request, $timeoutSecs, false, true);
    }

    public function sendStreaming(RequestInterface $request, float $timeoutSecs): ResponseInterface
    {
        return $this->doSend($request, $timeoutSecs, true, true);
    }

    public function sendWithoutRedirects(RequestInterface $request, float $timeoutSecs, bool $stream = false): ResponseInterface
    {
        return $this->doSend($request, $timeoutSecs, $stream, false);
    }

    private function doSend(RequestInterface $request, float $timeoutSecs, bool $stream, bool $followRedirects): ResponseInterface
    {
        try {
            return $this->client->send($request, [
                'http_errors' => false,
                'allow_redirects' => $followRedirects,
                'connect_timeout' => self::CONNECT_TIMEOUT_SECS,
                'timeout' => $timeoutSecs,
                'stream' => $stream,
            ]);
        } catch (ConnectException $e) {
            // Guzzle surfaces cURL connect/read timeouts (errno 28) as ConnectException.
            throw new TransportException($e->getMessage(), $e, $this->isTimeout($e));
        } catch (GuzzleException $e) {
            throw new TransportException($e->getMessage(), $e, false);
        }
    }

    private function isTimeout(ConnectException $e): bool
    {
        $context = $e->getHandlerContext();
        $errno = isset($context['errno']) ? (int) $context['errno'] : 0;
        // Fall back to a substring check for non-cURL handlers.
        return $errno === self::CURLE_OPERATION_TIMEDOUT || stripos($e->getMessage(), 'timed out') !== false;
    }
}
