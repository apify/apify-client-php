<?php

declare(strict_types=1);

namespace Apify\Client\Internal;

use Apify\Client\Model\ActorRun;
use Apify\Client\Resource\RunClient;
use Exception;

/**
 * The wait of {@code call()} of an Actor or a task: it waits for the run to finish and redirects the log of the run
 * meanwhile.
 *
 * @internal
 */
final class LogRedirection
{
    /**
     * A failure of the redirection never fails the wait, since the run has started already and the caller has to
     * get it: the run is then waited for without the redirection, and a warning goes to the standard error stream.
     *
     * @param (callable(string): void)|false|null $log where the log goes: a callable, {@code false} for nowhere,
     *                                                 {@code null} for the default (see {@see RunClient::redirectLog()})
     */
    public static function waitForFinish(RunClient $run, ?int $waitSecs, int|float|string|null $timeoutSecs, callable|false|null $log): ActorRun
    {
        if ($log !== false) {
            $start = microtime(true);
            try {
                $run->redirectLog($log, null, $waitSecs);
            } catch (Exception $e) {
                (new StderrLogSink('apify-client: '))('Waiting for the run without log redirection: ' . $e->getMessage());
            }
            if ($waitSecs !== null) {
                $waitSecs = max(0, (int) ceil($waitSecs - (microtime(true) - $start)));
            }
        }
        return $run->waitForFinish($waitSecs, $timeoutSecs);
    }
}
