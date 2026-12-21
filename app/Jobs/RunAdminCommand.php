<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AdminCommandRunStatus;
use App\Models\AdminCommandRun;
use App\Services\CommandRunner\AdminCommandRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Runs one Admin command run. Never retried: a command that failed halfway
 * may not be safe to run again, so the user decides.
 */
class RunAdminCommand implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public AdminCommandRun $run)
    {
        // The process has its own timeout; this leaves room to record it.
        $this->timeout = (int) config('admin.command_runner.timeout') + 60;
    }

    public function handle(AdminCommandRunner $runner): void
    {
        $runner->run($this->run);
    }

    public function failed(?Throwable $exception): void
    {
        $this->run->refresh();

        if (! $this->run->status->isFinished()) {
            $this->run->update([
                'status' => AdminCommandRunStatus::Failed,
                'output' => trim($this->run->output."\n[runner] The job stopped: ".$exception?->getMessage()),
                'finished_at' => now(),
            ]);
        }
    }
}
