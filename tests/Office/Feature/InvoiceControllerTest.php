<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class InvoiceControllerTest extends TenantTestCase
{
    use MakesBillableProperty;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();
    }

    /**
     * Regression test: AssessmentDetail::rate() was renamed to conceptRate()
     * during the Concept/ConceptRate refactor, but this controller's download()
     * eager-load ('assessments.details.rate') was never updated, so every
     * invoice PDF download threw a RelationNotFoundException.
     */
    public function test_download_returns_pdf_for_invoice_with_assessment_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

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

        /** @var Invoice $invoice */
        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->actingAs($this->user, 'office')->get(route(
            'office.treasury.properties.invoices.download',
            ['property' => $property->id, 'invoice' => $invoice->id],
            false,
        ));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    /**
     * Hotfix regression: invoices with a missing barcode (e.g. generated
     * while the Financiero barcode configuration was unavailable) must have it
     * backfilled on download instead of shipping a PDF with no barcode.
     */
    public function test_download_retroactively_fills_in_a_missing_barcode(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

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

        /** @var Invoice $invoice */
        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $this->assertNull($invoice->barcode_string);
        $this->assertNull($invoice->barcode_bytes);

        DocumentSettingFactory::new()->create(['barcode_prefix' => '891', 'barcode_code' => '1234567']);

        $response = $this->actingAs($this->user, 'office')->get(route(
            'office.treasury.properties.invoices.download',
            ['property' => $property->id, 'invoice' => $invoice->id],
            false,
        ));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');

        $invoice->refresh();
        $this->assertNotNull($invoice->barcode_string);
        $this->assertNotNull($invoice->barcode_bytes);
    }

    public function test_global_index_renders_with_property_owner_and_record_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'Juan Pérez', 'identification_number' => '123456789'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'Calle Falsa 123'])
            ->create();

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

        app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.invoices.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/invoices/Index')
            ->where('invoices.data.0.property.latest_main_owner.name', 'Juan Pérez')
            ->where('invoices.data.0.property.latest_main_owner.identification_number', '123456789')
            ->where('invoices.data.0.property.latest_record.address', 'Calle Falsa 123')
        );
    }

    /**
     * The Show page renders each assessment detail's concept-rate "why this
     * rate" tooltip, which needs the property type/economic destination/fiscal
     * unit range lookups to resolve filter values into names.
     */
    public function test_show_includes_property_tax_lookups_for_assessment_detail_tooltips(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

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

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->actingAs($this->user, 'office')->get(route(
            'office.treasury.properties.invoices.show',
            ['property' => $property->id, 'invoice' => $invoice->id],
        ));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/invoices/Show')
            ->has('lookups.propertyTypes')
            ->has('lookups.economicDestinations')
            ->has('lookups.fiscalUnitRanges')
            ->where('invoice.assessments.0.details.0.type', 'property')
        );
    }

    public function test_show_includes_the_property_registration_data_and_current_owners(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025, 'name' => 'Dueño Antiguo'])
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'name' => 'Dueño Vigente'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'address' => 'Calle 1 # 2-3'])
            ->create(['registration_number' => '50C-123456']);

        $invoice = Invoice::create([
            'property_id' => $property->id,
            'consecutive' => Invoice::nextConsecutive(),
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(10),
            'ip' => '127.0.0.1',
        ]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.invoices.show', ['property' => $property->id, 'invoice' => $invoice->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/invoices/Show')
                ->where('property.registration_number', '50C-123456')
                ->where('property.cadastral_code', $property->cadastral_code)
                ->where('property.latest_record.address', 'Calle 1 # 2-3')
                ->has('owners', 1)
                ->where('owners.0.name', 'Dueño Vigente')
            );
    }

    private function makeBareInvoice(Property $property, array $attributes = []): Invoice
    {
        return Invoice::create([
            'property_id' => $property->id,
            'consecutive' => Invoice::nextConsecutive(),
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(10),
            'ip' => '127.0.0.1',
            ...$attributes,
        ]);
    }

    public function test_an_unpaid_invoice_can_be_annulled_and_restored(): void
    {
        Queue::fake();
        $property = PropertyFactory::new()->create();
        $invoice = $this->makeBareInvoice($property);

        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.invoices.annul', [$property->id, $invoice->id]))->assertSessionHasNoErrors();
        $this->assertTrue($invoice->fresh()->isAnnulled());

        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.invoices.restore', [$property->id, $invoice->id]))->assertSessionHasNoErrors();
        $this->assertFalse($invoice->fresh()->isAnnulled());
    }

    public function test_a_paid_invoice_cannot_be_annulled(): void
    {
        Queue::fake();
        $property = PropertyFactory::new()->create();
        $invoice = $this->makeBareInvoice($property, ['paid_at' => now()]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.invoices.annul', [$property->id, $invoice->id]))
            ->assertSessionHas('office.error');

        $this->assertFalse($invoice->fresh()->isAnnulled());
    }

    public function test_a_paid_invoice_cannot_be_deleted(): void
    {
        Queue::fake();
        $property = PropertyFactory::new()->create();
        $invoice = $this->makeBareInvoice($property, ['paid_at' => now()]);

        $this->actingAs($this->user, 'office')
            ->delete(route('office.treasury.properties.invoices.destroy', [$property->id, $invoice->id]))
            ->assertSessionHas('office.error');

        $this->assertModelExists($invoice);
    }

    public function test_an_invoice_with_a_payment_in_progress_cannot_be_annulled_but_an_abandoned_one_can(): void
    {
        Queue::fake();
        $property = PropertyFactory::new()->create();
        $inProgress = $this->makeBareInvoice($property);
        $abandoned = $this->makeBareInvoice($property);

        foreach ([[$inProgress, now()], [$abandoned, now()->subDays(3)]] as [$invoice, $updatedAt]) {
            $payment = ElectronicPayment::create([
                'status' => TransactionStatus::PROCESSING,
                'amount' => 1000,
                'currency' => 'COP',
                'payable_id' => $invoice->id,
                'payable_type' => (new Invoice)->getMorphClass(),
            ]);
            $payment->timestamps = false;
            $payment->forceFill(['updated_at' => $updatedAt])->save();
        }

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.invoices.annul', [$property->id, $inProgress->id]))
            ->assertSessionHas('office.error');
        $this->assertFalse($inProgress->fresh()->isAnnulled());

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.invoices.annul', [$property->id, $abandoned->id]))
            ->assertSessionHasNoErrors();
        $this->assertTrue($abandoned->fresh()->isAnnulled());
    }

    /**
     * The Neto tooltip on the Show page lists the caps that fired, so the
     * bulk insert of the details must store them (it used to drop the column).
     */
    public function test_generated_invoice_keeps_the_applied_caps_on_its_details(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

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

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $detail = $invoice->assessments()->first()->details()->first();

        $this->assertSame([], $detail->applied_caps);
    }

    /**
     * Details calculated from a cached rate_per_mille are saved without a
     * concept rate, yet the Show page still has to flag the minimum value.
     */
    public function test_saved_detail_without_a_concept_rate_still_reports_the_minimum_value_applied(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000, 'rate_per_mille' => 10])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);
        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
            'min_value' => 500,
        ])->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $detail = $invoice->assessments()->first()->details()->first();

        $this->assertNull($detail->concept_rate_id);
        $this->assertTrue($detail->min_value_applied);
    }

    public function test_store_requires_at_least_one_selected_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.invoices.store', $property), ['years' => []])
            ->assertSessionHasErrors('years');

        $this->assertSame(0, Invoice::count());
    }

    public function test_store_generates_the_invoice_for_the_selected_years(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.invoices.store', $property), ['years' => [2026]])
            ->assertSessionDoesntHaveErrors();

        $this->assertSame([2026], Invoice::first()->assessments->pluck('fiscal_year')->map(fn ($year) => (int) $year)->all());
    }

    public function test_store_ignores_years_that_were_not_selected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.invoices.store', $property), ['years' => [2025]])
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(0, Invoice::first()->assessments->count());
    }

    public function test_store_reports_the_pending_invoice_that_overlaps_the_selected_years(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = $this->makeBillableProperty2026();
        $url = route('office.treasury.properties.invoices.store', $property);

        $this->actingAs($this->user, 'office')->post($url, ['years' => [2026]]);
        Invoice::query()->update(['due_date' => now()->addDays(10)]);

        $this->actingAs($this->user, 'office')
            ->post($url, ['years' => [2026]])
            ->assertSessionHas('office.error');

        $this->assertSame(1, Invoice::count());
    }

    /**
     * The create page picks years out of the property's whole debt, so the
     * assessments arrive as one list (a paginated one lost the totals of
     * selections made on other pages).
     */
    public function test_create_sends_the_assessments_as_one_unpaginated_list(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = $this->makeBillableProperty2026();

        $response = $this->actingAs($this->user, 'office')->get(route('office.treasury.properties.invoices.create', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/invoices/Create')
            ->has('assessments', 1)
            ->where('assessments.0.fiscal_year', fn ($year) => (int) $year === 2026)
        );
    }

    /**
     * The calculator needs the oldest year first, but the table is read
     * newest year first (same as the PDFs).
     */
    public function test_create_sends_the_assessments_newest_fiscal_year_first(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10000])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2025]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);

        $response = $this->actingAs($this->user, 'office')->get(route('office.treasury.properties.invoices.create', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('assessments', 2)
            ->where('assessments.0.fiscal_year', fn ($year) => (int) $year === 2026)
            ->where('assessments.1.fiscal_year', fn ($year) => (int) $year === 2025)
        );
    }

    /**
     * The property picker on the global listing opens the create page; when
     * the debt cannot be calculated, staff land back on the listing with the
     * reason flashed for the layout's error toast.
     */
    public function test_create_flashes_the_calculation_error_back_to_the_listing(): void
    {
        $property = PropertyFactory::new()->create();
        $exception = new PropertyTaxCalculationException('exceptions.office.treasury.property_tax.no_pending_debt');
        $this->mock(PropertyTaxCalculationService::class, fn ($mock) => $mock->shouldReceive('calculate')->andThrow($exception));

        $this->actingAs($this->user, 'office')
            ->from(route('office.treasury.invoices.index'))
            ->get(route('office.treasury.properties.invoices.create', $property))
            ->assertRedirect(route('office.treasury.invoices.index'))
            ->assertSessionHas('office.error', __('exceptions.office.treasury.property_tax.no_pending_debt'))
            ->assertSessionMissing('office.error_action')
            ->assertSessionHasNoErrors();
    }

    /**
     * A missing interest rate is fixed on the interest rates page, so the
     * error toast links there.
     */
    public function test_create_links_a_missing_interest_rate_error_to_the_interest_rates_page(): void
    {
        $property = PropertyFactory::new()->create();
        $exception = new PropertyTaxCalculationException('exceptions.office.treasury.no_applicable_interest_rate', ['month' => 2, 'year' => 2026]);
        $this->mock(PropertyTaxCalculationService::class, fn ($mock) => $mock->shouldReceive('calculate')->andThrow($exception));

        $this->actingAs($this->user, 'office')
            ->from(route('office.treasury.invoices.index'))
            ->get(route('office.treasury.properties.invoices.create', $property))
            ->assertRedirect(route('office.treasury.invoices.index'))
            ->assertSessionHas('office.error', __('exceptions.office.treasury.no_applicable_interest_rate', ['month' => 2, 'year' => 2026]))
            ->assertSessionHas('office.error_action', [
                'label' => 'Ir a tasas de interés',
                'href' => route('office.treasury.interest_rates.index'),
            ]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.invoices.index'))
            ->assertInertia(fn ($page) => $page->where('flash.errorAction.href', route('office.treasury.interest_rates.index')));
    }
}
