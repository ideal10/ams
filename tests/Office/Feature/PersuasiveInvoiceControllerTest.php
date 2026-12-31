<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\DocumentSetting;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Tests\Office\Feature\Concerns\DescribesPropertyOnGlobalLists;
use Tests\TenantTestCase;

class PersuasiveInvoiceControllerTest extends TenantTestCase
{
    use DescribesPropertyOnGlobalLists;

    private OfficeUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));

        $this->user = OfficeUserFactory::new()->create();
        $this->property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2030]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_create_renders_with_outstanding_assessments(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/persuasive-invoices/Create')
            ->has('assessments', 1)
            ->where('assessments.0.fiscal_year', 2026));
    }

    public function test_store_creates_a_manual_invoice_with_no_generation(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), [
                'years' => [2026],
                'notice_date' => '2026-02-01',
            ]);

        $invoice = PersuasiveInvoice::firstOrFail();
        $response->assertRedirect(route('office.treasury.properties.persuasive_invoices.show', [$this->property, $invoice]));

        $this->assertSame($this->property->id, $invoice->property_id);
        $this->assertNull($invoice->persuasive_invoice_generation_id);
        $this->assertEquals([2026], $invoice->years);
        $this->assertSame(1, $invoice->consecutive);
    }

    public function test_store_surfaces_years_validation_errors(): void
    {
        // Property has debt only in 2026; picking an unrelated year is still
        // "required|array" valid at the HTTP layer, but the service-level
        // years-validation guard rejects it (doesn't match the latest year with debt).
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), [
                'years' => [2099],
            ]);

        $response->assertSessionHasErrors('error');
        $this->assertSame(0, PersuasiveInvoice::count());
    }

    public function test_show_renders_with_the_invoice(): void
    {
        $invoice = PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.show', [$this->property, $invoice]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/persuasive-invoices/Show')
            ->where('persuasiveInvoice.id', $invoice->id));
    }

    public function test_download_returns_pdf(): void
    {
        $invoice = PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.download', [$this->property, $invoice]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_word_returns_a_docx(): void
    {
        $invoice = PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.word', [$this->property, $invoice]));

        $response->assertOk();
        $response->assertHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        );
    }

    public function test_it_can_be_annulled_and_restored(): void
    {
        $invoice = PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.annul', [$this->property, $invoice]));
        $this->assertTrue($invoice->fresh()->isAnnulled());

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.restore', [$this->property, $invoice]));
        $this->assertFalse($invoice->fresh()->isAnnulled());
    }

    public function test_index_lists_only_manually_created_invoices_for_the_property(): void
    {
        $manual = PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => null,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $generation = PersuasiveInvoiceGeneration::create([]);
        PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => $generation->id,
            'consecutive' => 2,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/persuasive-invoices/Index')
            ->has('persuasiveInvoices.data', 1)
            ->where('persuasiveInvoices.data.0.id', $manual->id));
    }

    public function test_store_rejects_years_already_in_an_active_manual_invoice(): void
    {
        $this->makeExistingInvoice(generation: null);

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), [
                'years' => [2026],
            ]);

        $response->assertSessionHasErrors(['error' => __('exceptions.office.treasury.property_tax.notice_years_already_invoiced', ['years' => '2026', 'consecutive' => '7'])]);
        $this->assertSame(1, PersuasiveInvoice::count());
    }

    public function test_store_rejects_years_already_in_an_active_mass_generated_invoice(): void
    {
        $this->makeExistingInvoice(generation: PersuasiveInvoiceGeneration::create([]));

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), [
                'years' => [2026],
            ]);

        $response->assertSessionHasErrors('error');
        $this->assertSame(1, PersuasiveInvoice::count());
    }

    public function test_store_allows_years_of_an_annulled_invoice(): void
    {
        $this->makeExistingInvoice(generation: null)->annul();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), [
                'years' => [2026],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PersuasiveInvoice::notAnnulled()->count());
    }

    public function test_store_allows_years_of_a_paid_invoice(): void
    {
        $this->makeExistingInvoice(generation: null)->forceFill(['paid_at' => now()])->save();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), [
                'years' => [2026],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, PersuasiveInvoice::count());
    }

    public function test_create_sends_the_years_active_invoices_already_carry(): void
    {
        $this->makeExistingInvoice(generation: null);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.create', $this->property));

        $response->assertInertia(fn ($page) => $page->where('invoiced_years', ['2026' => 7]));
    }

    public function test_manual_generation_is_forbidden_when_the_tenant_only_mass_generates(): void
    {
        $this->useGenerationMode(PersuasiveInvoiceGenerationMode::MASS);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.create', $this->property))
            ->assertForbidden();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $this->property), ['years' => [2026]])
            ->assertForbidden();

        $this->assertSame(0, PersuasiveInvoice::count());
    }

    public function test_manual_generation_is_allowed_when_the_tenant_uses_both_ways(): void
    {
        $this->useGenerationMode(PersuasiveInvoiceGenerationMode::BOTH);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.create', $this->property))
            ->assertOk();
    }

    public function test_index_pages_tell_whether_manual_generation_is_enabled(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.persuasive_invoices.index'))
            ->assertInertia(fn ($page) => $page->where('manual_generation_enabled', true));

        $this->useGenerationMode(PersuasiveInvoiceGenerationMode::MASS);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.persuasive_invoices.index', $this->property))
            ->assertInertia(fn ($page) => $page->where('manual_generation_enabled', false));
    }

    private function makeExistingInvoice(?PersuasiveInvoiceGeneration $generation): PersuasiveInvoice
    {
        return PersuasiveInvoice::create([
            'property_id' => $this->property->id,
            'persuasive_invoice_generation_id' => $generation?->id,
            'consecutive' => 7,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);
    }

    private function useGenerationMode(PersuasiveInvoiceGenerationMode $mode): void
    {
        DocumentSetting::query()->update(['persuasive_invoice_generation_mode' => $mode]);
    }

    public function test_global_index_describes_each_persuasive_invoice_property_like_the_invoices_list(): void
    {
        $property = $this->makeDescribedProperty();
        PersuasiveInvoice::create([
            'property_id' => $property->id,
            'consecutive' => 8,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addDays(30),
        ]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.persuasive_invoices.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $this->assertDescribesProperty(
                $page->component('treasury/persuasive-invoices/Index')->has('persuasiveInvoices.data', 1),
                'persuasiveInvoices.data.0.property',
            ));
    }
}
