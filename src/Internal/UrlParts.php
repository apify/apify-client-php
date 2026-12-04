<?php

declare(strict_types=1);

namespace Apify\Client\Internal;

/**
 * Splits a URL at the first slash after its authority, without parsing the URL any further.
 *
 * @internal
 */
final class UrlParts
{
    private const SCHEME_SEPARATOR = '://';

    private function __construct()
    {
    }

    /** The origin of a URL: {@code scheme://host[:port]}. */
    public static function origin(string $url): string
    {
        $pathStart = self::pathStart($url);
        return $pathStart === null ? $url : substr($url, 0, $pathStart);
    }

    /** The path and query of a URL, or an empty string if it has none. */
    public static function pathAndQuery(string $url): string
    {
        $pathStart = self::pathStart($url);
        return $pathStart === null ? '' : substr($url, $pathStart);
    }

    private static function pathStart(string $url): ?int
    {
        $schemeEnd = strpos($url, self::SCHEME_SEPARATOR);
        $authorityStart = $schemeEnd === false ? 0 : $schemeEnd + strlen(self::SCHEME_SEPARATOR);
        $slash = strpos($url, '/', $authorityStart);
        return $slash === false ? null : $slash;
    }
}
