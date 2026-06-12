<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Carbon\Carbon;
use Tests\TenantTestCase;

class PropertyTaxDocumentGenerationTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_can_generate_invoice_for_property(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        RateSetting::create([
            'type' => 'property',
            'value' => 10,
            'divisor' => 1000,
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id
        ]);

        $invoice_generation_service = app(PropertyTaxDocumentGenerationService::class);

        $invoice = $invoice_generation_service->generateAndPersistInvoiceForProperty(
            property: $property,
            now: Carbon::parse('2026-02-01'),
        );

        $this->assertSame(100, $invoice->amount);
        $this->assertSame(['2026'], $invoice->years);
    }
}
