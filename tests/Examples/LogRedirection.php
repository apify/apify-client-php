<?php

declare(strict_types=1);

namespace Apify\Client\Tests\Examples;

use Apify\Client\ApifyClient;

/** Run an Actor with log redirection turned on (hand the run's log to a callable while the call waits). */
final class LogRedirection
{
    public static function run(ApifyClient $client): void
    {
        // call() redirects the log of the run while it waits. Without the `log` argument, the messages go to the
        // standard error stream, behind "{Actor name} runId:{run ID} -> ". A callable receives each message
        // instead, and `false` turns the redirection off.
        $run = $client->actor('apify/hello-world')->call(null, null, 120, log: static function (string $message): void {
            echo 'Actor log: ' . $message . PHP_EOL;
        });

        echo 'Run status: ' . $run->getStatus() . PHP_EOL;
    }
}
