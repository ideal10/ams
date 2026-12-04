<?php

namespace Tests\Private\Unit;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Symfony\Component\ErrorHandler\Error\FatalError;
use Tests\TestCase;

class FailRunningJobOnFatalErrorTest extends TestCase
{
    private string $reportPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reportPath = sys_get_temp_dir().'/fatal-error-job-report-'.uniqid();
    }

    protected function tearDown(): void
    {
        @unlink($this->reportPath);

        parent::tearDown();
    }

    public function test_a_fatal_error_fails_the_running_job_with_that_error(): void
    {
        $result = $this->runFixture('processing');

        $this->assertFalse($result->successful());
        $this->assertFileExists($this->reportPath);

        [$exceptionClass, $message] = explode("\n", file_get_contents($this->reportPath), 2);

        $this->assertSame(FatalError::class, $exceptionClass);
        $this->assertStringContainsString('Allowed memory size', $message);
    }

    public function test_a_fatal_error_after_the_job_finished_fails_nothing(): void
    {
        $result = $this->runFixture('processed');

        $this->assertFalse($result->successful());
        $this->assertFileDoesNotExist($this->reportPath);
    }

    private function runFixture(string $stage): ProcessResult
    {
        return Process::timeout(60)->run([
            PHP_BINARY,
            __DIR__.'/Fixtures/fatal-error-during-job.php',
            $this->reportPath,
            $stage,
        ]);
    }
}
