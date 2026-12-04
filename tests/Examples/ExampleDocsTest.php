<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Examples;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks that every program in {@code docs/examples.md} is the code that {@see ExamplesTest} runs, so the documented
 * code cannot drift from the tested code. Runs offline.
 */
final class ExampleDocsTest extends TestCase
{
    /** @return array<string,array{class-string}> */
    public static function exampleProvider(): array
    {
        return ExamplesTest::exampleProvider();
    }

    /** @param class-string $exampleClass */
    #[DataProvider('exampleProvider')]
    public function testDocsContainTheTestedCode(string $exampleClass): void
    {
        $docs = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/examples.md');

        self::assertContains(
            self::runBody($exampleClass),
            self::phpBlocks($docs),
            $exampleClass . ' differs from its snippet in docs/examples.md',
        );
    }

    /** The body of {@code run()} of an example class, without the indentation of the method. */
    private static function runBody(string $exampleClass): string
    {
        $file = dirname(__DIR__) . '/Examples/' . substr($exampleClass, (int) strrpos($exampleClass, '\\') + 1) . '.php';
        $source = (string) file_get_contents($file);
        if (preg_match('/public static function run\(ApifyClient \$client\): void\n    \{\n(.*)\n    \}\n\}\n$/s', $source, $matches) !== 1) {
            self::fail($file . ' does not end with the run() method');
        }
        $lines = array_map(
            static fn (string $line): string => trim($line) === '' ? '' : substr($line, 8),
            explode("\n", $matches[1]),
        );
        return implode("\n", $lines);
    }

    /** @return list<string> the code of every php block, without the final newline */
    private static function phpBlocks(string $markdown): array
    {
        preg_match_all('/```php\n(.*?)\n```/s', $markdown, $matches);
        return $matches[1];
    }
}
