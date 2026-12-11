<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\Permission;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\TenantTestCase;

class PropertyControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();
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

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.show', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/Show')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $invoice->id));
    }

    public function test_index_no_longer_has_a_picker_mode(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.index', ['to_route' => 'office.treasury.properties.invoices.create']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/Index')
                ->has('properties.data', 1)
                ->missing('to_route')
                ->missing('back_href'));
    }

    public function test_search_returns_the_picker_rows_with_address_and_main_owner(): void
    {
        $this->property->records()->create(['fiscal_year' => 2025] + $this->recordAttributes());
        PropertyOwnerFactory::new()->for($this->property)->create(['fiscal_year' => 2025, 'name' => 'Ana Pérez', 'is_main' => true]);

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.properties.search'))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('data', [[
                'id' => $this->property->id,
                'cadastral_code' => $this->property->cadastral_code,
                'registration_number' => $this->property->registration_number,
                'address' => 'Calle 1',
                'owner' => 'Ana Pérez',
                'is_trashed' => false,
            ]]);
    }

    public function test_search_filters_like_the_index_and_includes_inactive_properties(): void
    {
        $byCode = PropertyFactory::new()->create(['cadastral_code' => '000100020003000400050006']);
        $byOwner = PropertyFactory::new()->create();
        PropertyOwnerFactory::new()->for($byOwner)->create(['name' => 'Zoila Múñoz']);
        $inactive = PropertyFactory::new()->create(['cadastral_code' => '000100020003000400059999']);
        $inactive->delete();

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.properties.search', ['search' => '00010002000300040005']))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $byCode->id, 'is_trashed' => false])
            ->assertJsonFragment(['id' => $inactive->id, 'is_trashed' => true]);

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.properties.search', ['search' => 'Zoila']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $byOwner->id);
    }

    public function test_search_pages_through_the_results(): void
    {
        PropertyFactory::new()->count(11)->create();

        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.properties.search', ['page' => 2]))
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonPath('current_page', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_search_rejects_an_overlong_term(): void
    {
        $this->actingAs($this->user, 'office')
            ->getJson(route('office.treasury.properties.search', ['search' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    }

    public function test_search_needs_the_permission_to_view_properties(): void
    {
        $withoutList = OfficeUserFactory::new()->withPermissions(Permission::InvoicesCreate)->create();
        $withList = OfficeUserFactory::new()->withPermissions(Permission::PropertiesView)->create();

        $this->actingAs($withoutList, 'office')
            ->getJson(route('office.treasury.properties.search'))
            ->assertForbidden();

        $this->actingAs($withList, 'office')
            ->getJson(route('office.treasury.properties.search'))
            ->assertOk();
    }

    public function test_search_requires_a_signed_in_user(): void
    {
        $this->getJson(route('office.treasury.properties.search'))
            ->assertUnauthorized();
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

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.show', $this->property))
            ->assertInertia(fn ($page) => $page
                ->where('owners.data.0.id', $newerYearOlderRow->id)
                ->where('owners.data.1.id', $olderYearNewerRow->id)
                ->where('records.data.0.fiscal_year', 2025)
                ->where('records.data.1.fiscal_year', 2020));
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

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.download', $this->property));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_show_lists_regular_and_authorized_invoices_together_newest_first(): void
    {
        $older = $this->invoiceOfKind(Invoice::class, 1, now()->subDays(3));
        $authorized = $this->invoiceOfKind(AuthorizedInvoice::class, 2, now()->subDays(2));
        $annulled = $this->invoiceOfKind(Invoice::class, 3, now()->subDay());
        $annulled->annul();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.show', $this->property))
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

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.show', [$this->property, 'invoices' => 2]))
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

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.download', $this->property))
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
