<?php

/**
 * Runs in its own PHP process for FailRunningJobOnFatalErrorTest: boots the
 * app, announces a queue job as running (or finished), then dies from memory
 * exhaustion. The fake job writes what it was failed with to the report path.
 *
 * Usage: php fatal-error-during-job.php <report-path> <processing|processed>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\Job as JobContract;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\Job;

require __DIR__.'/../../../../vendor/autoload.php';

$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $reportPath, $stage] = $argv;

$job = new class($reportPath) extends Job implements JobContract
{
    public function __construct(private string $reportPath) {}

    public function getJobId(): string
    {
        return 'fake-job';
    }

    public function getRawBody(): string
    {
        return '{}';
    }

    public function attempts(): int
    {
        return 1;
    }

    public function fail($e = null): void
    {
        $this->markAsFailed();
        file_put_contents($this->reportPath, $e::class."\n".$e->getMessage());
    }
};

event(new JobProcessing('redis', $job));

if ($stage === 'processed') {
    event(new JobProcessed('redis', $job));
}

// Above what booting the app took, which PHP refuses to go below.
ini_set('memory_limit', (string) (memory_get_usage(true) + 32 * 1024 * 1024));

$hog = [];

// Small pieces, so that hardly anything is left to report the error with.
while (true) {
    $hog[] = str_repeat('x', 8 * 1024);
}
