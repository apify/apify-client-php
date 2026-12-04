<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Unit;

use Apify\Client\Internal\UrlParts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlPartsTest extends TestCase
{
    /** @return iterable<string,array{string,string,string}> */
    public static function urls(): iterable
    {
        yield 'path and query' => ['https://api.apify.com/v2/acts?limit=1', 'https://api.apify.com', '/v2/acts?limit=1'];
        yield 'port' => ['http://localhost:3000/v2/x', 'http://localhost:3000', '/v2/x'];
        yield 'no path' => ['https://api.apify.com', 'https://api.apify.com', ''];
        yield 'trailing slash' => ['https://api.apify.com/', 'https://api.apify.com', '/'];
        yield 'no scheme' => ['api.apify.com/v2', 'api.apify.com', '/v2'];
        yield 'empty' => ['', '', ''];
    }

    #[DataProvider('urls')]
    public function testOriginAndPathAndQuery(string $url, string $origin, string $pathAndQuery): void
    {
        self::assertSame($origin, UrlParts::origin($url));
        self::assertSame($pathAndQuery, UrlParts::pathAndQuery($url));
    }
}
