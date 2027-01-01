<?php

namespace Tests\Office\Feature;

use App\Office\Jobs\Treasury\GenerateMassPersuasiveInvoices;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Carbon\Carbon;
use Database\Factories\Office\Models\Treasury\PropertyTypeFactory;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class CreatePersuasiveInvoiceGenerationCommandTest extends TenantTestCase
{
    public function test_creates_generation_and_dispatches_job_for_the_given_tenant(): void
    {
        Queue::fake();

        $this->artisan('treasury:create-persuasive-invoice-generation', [
            'tenant' => $this->tenantId,
            '--name' => 'February batch',
            '--from-consecutive' => 501,
        ])->assertExitCode(0);

        tenancy()->initialize($this->tenant);

        $generation = PersuasiveInvoiceGeneration::latest()->firstOrFail();
        $this->assertEquals('February batch', $generation->name);
        $this->assertEquals(501, $generation->from_consecutive);

        Queue::assertPushed(GenerateMassPersuasiveInvoices::class, function (GenerateMassPersuasiveInvoices $job) use ($generation) {
            return $job->persuasiveInvoiceGeneration->is($generation) && $job->now === null;
        });
    }

    public function test_passes_now_through_to_the_job(): void
    {
        Queue::fake();

        $this->artisan('treasury:create-persuasive-invoice-generation', [
            'tenant' => $this->tenantId,
            '--now' => '2026-01-15 10:00:00',
        ])->assertExitCode(0);

        Queue::assertPushed(GenerateMassPersuasiveInvoices::class, function (GenerateMassPersuasiveInvoices $job) {
            // --now is read on the entity's clock (Bogotá, UTC-5).
            return $job->now?->equalTo(Carbon::parse('2026-01-15 15:00:00')) ?? false;
        });

        tenancy()->initialize($this->tenant);

        $generation = PersuasiveInvoiceGeneration::latest()->firstOrFail();
        $this->assertTrue($generation->created_at->equalTo(Carbon::parse('2026-01-15 15:00:00')));
    }

    public function test_accepts_property_type_ids(): void
    {
        Queue::fake();

        tenancy()->initialize($this->tenant);
        $propertyType = PropertyTypeFactory::new()->create();
        tenancy()->end();

        $this->artisan('treasury:create-persuasive-invoice-generation', [
            'tenant' => $this->tenantId,
            '--property-type' => [$propertyType->id],
        ])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $generation = PersuasiveInvoiceGeneration::latest()->firstOrFail();
        $this->assertEquals([$propertyType->id], $generation->property_type_ids);
    }

    public function test_fails_for_unknown_tenant(): void
    {
        Queue::fake();

        $this->artisan('treasury:create-persuasive-invoice-generation', [
            'tenant' => 'does-not-exist',
        ])->assertExitCode(1);

        Queue::assertNotPushed(GenerateMassPersuasiveInvoices::class);
    }

    public function test_fails_validation_and_does_not_create_a_generation(): void
    {
        Queue::fake();

        $this->artisan('treasury:create-persuasive-invoice-generation', [
            'tenant' => $this->tenantId,
            '--from-year' => 2026,
            '--to-year' => 2020,
        ])->assertExitCode(1);

        tenancy()->initialize($this->tenant);
        $this->assertSame(0, PersuasiveInvoiceGeneration::count());
        Queue::assertNotPushed(GenerateMassPersuasiveInvoices::class);
    }
}
