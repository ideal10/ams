<?php

namespace Tests\Private\Feature;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Jobs\Treasury\GenerateMassAccountStatements;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;
use Throwable;

class MassAccountStatementGenerationJobTest extends TenantTestCase
{
    use RefreshDatabase;

    /**
     * @return Collection<int, Property>
     */
    private function createPropertiesWithDebt(int $count): Collection
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        return PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->count($count)
            ->create();
    }

    private function failForProperty(string $failingPropertyId, Throwable $exception): void
    {
        $realDocumentService = app(PropertyTaxDocumentGenerationService::class);

        $this->partialMock(PropertyTaxDocumentGenerationService::class, function ($mock) use ($realDocumentService, $failingPropertyId, $exception) {
            $mock->shouldReceive('generateAndPersistAccountStatementForProperty')
                ->andReturnUsing(function (
                    Property $property,
                    ?array $filter_years = null,
                    ?float $minimum_debt = null,
                    ?float $maximum_debt = null,
                ) use ($realDocumentService, $failingPropertyId, $exception) {
                    if ($property->id === $failingPropertyId) {
                        throw $exception;
                    }

                    return $realDocumentService->generateAndPersistAccountStatementForProperty(
                        property: $property,
                        filter_years: $filter_years,
                        minimum_debt: $minimum_debt,
                        maximum_debt: $maximum_debt,
                    );
                });
        });
    }

    private function runGeneration(): MassAccountStatementGeneration
    {
        $generation = MassAccountStatementGeneration::create([]);
        (new GenerateMassAccountStatements($generation))->handle(app(PropertyTaxDocumentGenerationService::class));

        return $generation->refresh();
    }

    public function test_run_without_errors_is_completed(): void
    {
        $this->createPropertiesWithDebt(2);

        $generation = $this->runGeneration();

        $this->assertEquals('completed', $generation->state);
        $this->assertNotNull($generation->path);
        $this->assertEquals(2, $generation->processed_count);
    }

    public function test_calculation_error_on_one_property_completes_with_errors_and_keeps_the_export(): void
    {
        $properties = $this->createPropertiesWithDebt(2);
        $this->failForProperty($properties->first()->id, new PropertyTaxCalculationException('exceptions.private.treasury.property_tax.no_pending_debt'));

        $generation = $this->runGeneration();

        $this->assertEquals('completed_with_errors', $generation->state);
        $this->assertNotNull($generation->path);
        $this->assertFileExists(storage_path('app/'.$generation->path));
        $this->assertEquals(2, $generation->processed_count);
        $this->assertEquals(1, AccountStatement::where('mass_account_statement_generation_id', $generation->id)->count());
        $this->assertCount(1, array_filter($generation->log_entries, fn (array $entry) => $entry['type'] === 'error'));
    }

    public function test_unexpected_per_property_failure_does_not_abort_the_batch(): void
    {
        $properties = $this->createPropertiesWithDebt(2);
        $this->failForProperty($properties->first()->id, new \RuntimeException('Unexpected failure'));

        $generation = $this->runGeneration();

        $this->assertEquals('completed_with_errors', $generation->state);
        $this->assertNotNull($generation->path);
        $this->assertEquals(1, AccountStatement::where('mass_account_statement_generation_id', $generation->id)->count());

        $errorEntries = array_values(array_filter($generation->log_entries, fn (array $entry) => $entry['type'] === 'error'));
        $this->assertCount(1, $errorEntries);
        $this->assertSame('Unexpected failure', $errorEntries[0]['message']);
    }

    public function test_failed_marks_the_generation_failed(): void
    {
        $generation = MassAccountStatementGeneration::create([]);

        (new GenerateMassAccountStatements($generation))->failed(new \RuntimeException('boom'));

        $this->assertEquals('failed', $generation->refresh()->state);
    }
}
