<?php

namespace Tests\Private\Unit;

use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoiceDocuments;
use App\Private\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QueueConfigTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function longRunningJobs(): array
    {
        return [
            'mass account statements' => [GenerateMassAccountStatements::class],
            'mass persuasive invoices' => [GenerateMassPersuasiveInvoices::class],
            'mass persuasive invoice documents' => [GenerateMassPersuasiveInvoiceDocuments::class],
            'property data import' => [ProcessPropertyDataImport::class],
        ];
    }

    #[DataProvider('longRunningJobs')]
    public function test_every_reservable_connection_outlasts_the_job_timeout(string $job): void
    {
        $timeout = (new \ReflectionClass($job))->getDefaultProperties()['timeout'];

        foreach (['database', 'redis', 'redis_central'] as $connection) {
            $this->assertGreaterThan(
                $timeout,
                config("queue.connections.{$connection}.retry_after"),
                "{$connection}.retry_after must exceed {$job}::\$timeout or a second worker re-runs the job."
            );
        }
    }

    #[DataProvider('longRunningJobs')]
    public function test_long_running_jobs_are_unique_and_never_retried_from_scratch(string $job): void
    {
        $this->assertContains(ShouldBeUnique::class, class_implements($job));
        $this->assertSame(1, (new \ReflectionClass($job))->getDefaultProperties()['tries']);
    }
}
