<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Symfony\Component\ErrorHandler\Error\FatalError;

/**
 * Fails the job a queue worker is running when a PHP fatal error (most often
 * "Allowed memory size exhausted") kills the worker process.
 *
 * Without this the job is never marked as failed: the worker just dies, the
 * reservation expires after `retry_after`, another worker picks the job up
 * again and, since our long-running jobs allow a single attempt, fails it with
 * a MaxAttemptsExceededException. failed_jobs and the job's own failed() hook
 * then only say "attempted too many times", hiding the real error, and a
 * ShouldBeUnique job keeps its lock until then.
 *
 * Failing the job from a shutdown function records the fatal error itself in
 * failed_jobs, runs the job's failed() hook and releases its unique lock. A
 * process killed with SIGKILL (the container's OOM killer, a redeploy) runs no
 * shutdown functions, so those cases still surface as attempts exceeded.
 */
class FailRunningJobOnFatalError
{
    private const FATAL_ERROR_TYPES = [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE];

    /** What a process that ran out of memory gets to report it. */
    private const int EXTRA_BYTES = 64 * 1024 * 1024;

    private static bool $isMemoryReserved = false;

    private static ?Job $runningJob = null;

    private static bool $isShutdownHandlerRegistered = false;

    /**
     * Gives a process that ran out of memory some more to report it. Laravel
     * reports the fatal error from its own shutdown function, and when that
     * runs out of memory again PHP skips the ones left, among them the one
     * that fails the job. So this has to be called before the framework boots
     * (bootstrap/app.php).
     */
    public static function reserveMemory(): void
    {
        if (self::$isMemoryReserved) {
            return;
        }

        self::$isMemoryReserved = true;

        register_shutdown_function(static function (): void {
            if (str_starts_with(error_get_last()['message'] ?? '', 'Allowed memory size')) {
                ini_set('memory_limit', (string) (memory_get_usage(true) + self::EXTRA_BYTES));
            }
        });
    }

    public function handle(JobProcessing|JobProcessed|JobExceptionOccurred $event): void
    {
        if (! $event instanceof JobProcessing) {
            self::$runningJob = null;

            return;
        }

        self::$runningJob = $event->job;

        if (! self::$isShutdownHandlerRegistered) {
            register_shutdown_function(self::failRunningJob(...));
            self::$isShutdownHandlerRegistered = true;
        }
    }

    public static function failRunningJob(): void
    {
        $job = self::$runningJob;
        $error = error_get_last();

        if ($job === null || $error === null || ! in_array($error['type'], self::FATAL_ERROR_TYPES, true)) {
            return;
        }

        if ($job->isDeleted() || $job->hasFailed()) {
            return;
        }

        self::$runningJob = null;

        // The worker may have died from memory exhaustion; failing the job
        // still needs to unserialize it and write to the database.
        ini_set('memory_limit', '-1');

        $job->fail(new FatalError($error['message'], 0, $error, 0));
    }
}
