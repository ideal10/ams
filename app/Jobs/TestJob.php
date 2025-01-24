<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class TestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 3600;

    public function __construct(public bool $fail = false)
    {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if ($this->fail) {
            throw new \Exception('Test Exception');
        }

        sleep(1);

        Log::info('Test Job executed');
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Test Job failed: ' . $exception->getMessage());
    }
}
