<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyOwnerFactory;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\TenantTestCase;

class PropertyControllerTest extends TenantTestCase
{
    private PrivateUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
        $this->property = PropertyFactory::new()->create();
    }

    public function test_show_includes_invoice_history(): void
    {
        $invoice = Invoice::create([
            'property_id' => $this->property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/Show')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $invoice->id));
    }

    public function test_show_orders_owners_and_records_by_fiscal_year_not_creation_time(): void
    {
        $newerYearOlderRow = PropertyOwnerFactory::new()->for($this->property)->create(['fiscal_year' => 2025, 'order' => 1, 'is_main' => true]);
        $newerYearOlderRow->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $olderYearNewerRow = PropertyOwnerFactory::new()->for($this->property)->create(['fiscal_year' => 2020, 'order' => 1, 'is_main' => true]);
        $olderYearNewerRow->forceFill(['created_at' => now()])->saveQuietly();
        $this->property->records()->create(['fiscal_year' => 2025] + $this->recordAttributes())
            ->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        $this->property->records()->create(['fiscal_year' => 2020] + $this->recordAttributes());

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', $this->property))
            ->assertInertia(fn ($page) => $page
                ->where('owners.data.0.id', $newerYearOlderRow->id)
                ->where('owners.data.1.id', $olderYearNewerRow->id)
                ->where('records.data.0.fiscal_year', 2025)
                ->where('records.data.1.fiscal_year', 2020));
    }

    public function test_show_lists_an_owner_whose_document_number_is_zero_and_filters_by_it(): void
    {
        $zero = PropertyOwnerFactory::new()->for($this->property)->create(['identification_type' => 'cc', 'identification_number' => '0', 'order' => 1]);
        PropertyOwnerFactory::new()->for($this->property)->create(['identification_number' => '123', 'order' => 2]);

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', $this->property))
            ->assertInertia(fn ($page) => $page->has('owners.data', 2));

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', [$this->property, 'owner_document' => '0']))
            ->assertInertia(fn ($page) => $page
                ->has('owners.data', 1)
                ->where('owners.data.0.id', $zero->id));
    }

    /**
     * @return array<string, mixed>
     */
    private function recordAttributes(): array
    {
        return ['address' => 'Calle 1', 'appraisal_value' => 1000, 'stratum' => 1, 'hectares' => 0, 'square_meters' => 10, 'built_area' => 0, 'economic_destination_code' => 'A'];
    }

    public function test_download_streams_pdf(): void
    {
        Invoice::create([
            'property_id' => $this->property->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.download', $this->property));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_show_lists_regular_and_authorized_invoices_together_newest_first(): void
    {
        $older = $this->invoiceOfKind(Invoice::class, 1, now()->subDays(3));
        $authorized = $this->invoiceOfKind(AuthorizedInvoice::class, 2, now()->subDays(2));
        $annulled = $this->invoiceOfKind(Invoice::class, 3, now()->subDay());
        $annulled->delete();

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', $this->property))
            ->assertInertia(fn ($page) => $page
                ->has('invoices.data', 3)
                ->where('invoices.total', 3)
                ->where('invoices.data.0.id', $annulled->id)
                ->where('invoices.data.0.kind', 'invoice')
                ->where('invoices.data.1.id', $authorized->id)
                ->where('invoices.data.1.kind', 'authorized_invoice')
                ->where('invoices.data.1.consecutive', 2)
                ->where('invoices.data.2.id', $older->id));
    }

    public function test_show_pages_through_both_kinds_of_invoices(): void
    {
        foreach (range(1, 6) as $consecutive) {
            $this->invoiceOfKind($consecutive % 2 ? Invoice::class : AuthorizedInvoice::class, $consecutive, now()->subDays(10 - $consecutive));
        }

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.show', [$this->property, 'invoices' => 2]))
            ->assertInertia(fn ($page) => $page
                ->where('invoices.total', 6)
                ->has('invoices.data', 1)
                ->where('invoices.data.0.consecutive', 1));
    }

    public function test_download_lists_authorized_invoices_in_the_history(): void
    {
        Pdf::fake();
        $this->invoiceOfKind(Invoice::class, 8, now()->subDay());
        $this->invoiceOfKind(AuthorizedInvoice::class, 9, now());

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.download', $this->property))
            ->assertOk();

        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf) => $pdf->viewData['invoices']->pluck('consecutive')->all() === [9, 8]);
    }

    /**
     * @param  class-string<Invoice|AuthorizedInvoice>  $model
     */
    private function invoiceOfKind(string $model, int $consecutive, \DateTimeInterface $createdAt): Invoice|AuthorizedInvoice
    {
        $invoice = $model::create([
            'property_id' => $this->property->id,
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);
        $invoice->forceFill(['created_at' => $createdAt])->saveQuietly();

        return $invoice;
    }
}
