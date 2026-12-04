<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Examples;

use Apify\Client\ApifyClient;
use Apify\Client\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Runs each documentation example against the live API. Skipped without {@code APIFY_TOKEN}. This is the "Test
 * examples" CI step.
 */
final class ExamplesTest extends TestCase
{
    private function client(): ApifyClient
    {
        $token = getenv('APIFY_TOKEN');
        if ($token === false || $token === '') {
            self::markTestSkipped('skipping: APIFY_TOKEN is not set');
        }
        $apiUrl = getenv('APIFY_API_URL');
        return new ApifyClient(token: $token, baseUrl: IntegrationTestCase::resolveBaseUrl($apiUrl === false ? null : $apiUrl));
    }

    /**
     * @return array<string,array{class-string}>
     */
    public static function exampleProvider(): array
    {
        return [
            'RunStoreActor' => [RunStoreActor::class],
            'Storages' => [Storages::class],
            'GetAccount' => [GetAccount::class],
            'CreateBuildRunActor' => [CreateBuildRunActor::class],
            'RunAndLastRunStorages' => [RunAndLastRunStorages::class],
            'IterateStore' => [IterateStore::class],
            'LogRedirection' => [LogRedirection::class],
        ];
    }

    /**
     * @param class-string $exampleClass
     * @dataProvider exampleProvider
     */
    public function testExampleRuns(string $exampleClass): void
    {
        $client = $this->client();
        ob_start();
        try {
            /** @var callable $runner */
            $runner = [$exampleClass, 'run'];
            $runner($client);
        } catch (Throwable $e) {
            ob_end_clean();
            self::fail($exampleClass . ' failed: ' . $e->getMessage());
        }
        ob_end_clean();
        self::assertTrue(true);
    }

    /** Runs the standalone program of {@code docs/examples.md} as a separate PHP process, as a reader would. */
    public function testStandaloneProgramRuns(): void
    {
        $this->client();
        $root = dirname(__DIR__, 2);
        $docs = (string) file_get_contents($root . '/docs/examples.md');
        if (preg_match('/```php\n(<\?php.*?)\n```/s', $docs, $matches) !== 1) {
            self::fail('no standalone program in docs/examples.md');
        }

        // The program must call the API that the tests target, not always production.
        self::assertStringContainsString("getenv('APIFY_API_URL')", $matches[1]);

        $program = tempnam(sys_get_temp_dir(), 'apify_example_');
        self::assertNotFalse($program);
        try {
            file_put_contents($program, $matches[1] . "\n");
            $output = [];
            $exit = 0;
            // The program requires 'vendor/autoload.php' relative to the project root, like a reader's project.
            exec('cd ' . escapeshellarg($root) . ' && ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($program) . ' 2>&1', $output, $exit);
            self::assertSame(0, $exit, implode("\n", $output));
            self::assertStringContainsString('Item count: ', implode("\n", $output));
        } finally {
            unlink($program);
        }
    }
}
