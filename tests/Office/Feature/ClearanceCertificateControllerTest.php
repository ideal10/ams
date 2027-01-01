<?php

namespace Tests\Office\Feature;

use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class ClearanceCertificateControllerTest extends TenantTestCase
{
    use MakesBillableProperty;

    private OfficeUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();
        $this->property = PropertyFactory::new()->create();
        PropertyRecordFactory::new()->for($this->property)->create(['fiscal_year' => LocalDate::at()->year, 'paid_at' => now()]);
    }

    public function test_index_renders_with_clearance_certificates(): void
    {
        ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/clearance-certificates/Index')
            ->has('clearanceCertificates.data', 1)
        );
    }

    public function test_global_index_renders_with_clearance_certificates(): void
    {
        ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.clearance_certificates.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/clearance-certificates/Index')
            ->has('clearanceCertificates.data', 1)
        );
    }

    public function test_global_index_renders_with_property_owner_and_record_data(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'Juan Pérez', 'identification_number' => '123456789'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'address' => 'Calle Falsa 123'])
            ->create();
        ClearanceCertificate::create(['property_id' => $property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.clearance_certificates.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/clearance-certificates/Index')
            ->where('clearanceCertificates.data.0.property.latest_main_owner.name', 'Juan Pérez')
            ->where('clearanceCertificates.data.0.property.latest_record.address', 'Calle Falsa 123')
        );
    }

    public function test_create_renders(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/clearance-certificates/Create')
        );
    }

    public function test_create_flags_outstanding_debt_on_entry(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.create', $property))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/clearance-certificates/Create')
                ->where('has_debt', true)
                ->where('debt_total', fn ($total) => (float) $total > 0)
            );
    }

    public function test_create_reports_no_debt_for_a_property_without_outstanding_assessments(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.create', $this->property))
            ->assertInertia(fn ($page) => $page->where('has_debt', false));
    }

    public function test_create_flags_a_property_without_a_record_for_the_current_vigencia(): void
    {
        $property = PropertyFactory::new()->create();
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => LocalDate::at()->year - 1, 'paid_at' => now()]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.create', $property))
            ->assertInertia(fn ($page) => $page->where('has_current_vigencia', false));
    }

    public function test_create_reports_the_current_vigencia_when_the_property_has_a_record_for_it(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.create', $this->property))
            ->assertInertia(fn ($page) => $page->where('has_current_vigencia', true));
    }

    public function test_store_is_rejected_without_a_record_for_the_current_vigencia(): void
    {
        $property = PropertyFactory::new()->create();
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => LocalDate::at()->year - 1, 'paid_at' => now()]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $property), ['purpose' => 'Venta'])
            ->assertSessionHas('office.error');

        $this->assertSame(0, ClearanceCertificate::count());
    }

    public function test_store_creates_clearance_certificate(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), [
                'purpose' => 'Venta del predio',
            ]);

        $certificate = ClearanceCertificate::firstOrFail();
        $response->assertRedirect(route('office.treasury.properties.clearance_certificates.show', [$this->property, $certificate]));

        $this->assertSame($this->property->id, $certificate->property_id);
        $this->assertSame(1, $certificate->consecutive);
        $this->assertSame('Venta del predio', $certificate->purpose);
        $this->assertNotNull($certificate->valid_until);
        $this->assertSame($this->user->id, $certificate->created_by);

        $activity = Activity::where('subject_type', (new ClearanceCertificate)->getMorphClass())
            ->where('subject_id', $certificate->id)
            ->where('event', 'created')
            ->firstOrFail();
        $this->assertSame($this->user->id, $activity->causer_id);
    }

    public function test_store_is_rejected_when_the_property_has_outstanding_debt(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $property), ['purpose' => 'Venta'])
            ->assertSessionHas('office.error');

        $this->assertSame(0, ClearanceCertificate::count());
    }

    public function test_store_succeeds_once_the_debt_is_paid(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        $property = $this->makeBillableProperty2026();
        $property->records()->update(['paid_at' => now()]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $property), ['purpose' => 'Venta'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ClearanceCertificate::count());
    }

    public function test_store_saves_a_cash_receipt_confirmed_by_financiero(): void
    {
        Http::fake(['*/cash-receipt*' => Http::response(['valid' => true])]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), ['cash_receipt_number' => '4521'])
            ->assertSessionHasNoErrors();

        $this->assertSame('4521', ClearanceCertificate::firstOrFail()->cash_receipt_number);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/cash-receipt') && $request['receipt'] === '4521');
    }

    public function test_store_rejects_a_cash_receipt_financiero_does_not_accept(): void
    {
        Http::fake(['*/cash-receipt*' => Http::response(['valid' => false])]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), ['cash_receipt_number' => '4521'])
            ->assertSessionHasErrors('cash_receipt_number');

        $this->assertSame(0, ClearanceCertificate::count());
    }

    public function test_store_rejects_a_cash_receipt_already_used_by_another_certificate(): void
    {
        Http::fake(['*/cash-receipt*' => Http::response(['valid' => true])]);
        ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1, 'cash_receipt_number' => '4521']);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), ['cash_receipt_number' => '4521'])
            ->assertSessionHasErrors('cash_receipt_number');

        $this->assertSame(1, ClearanceCertificate::count());
    }

    public function test_store_allows_reusing_the_cash_receipt_of_an_annulled_certificate(): void
    {
        Http::fake(['*/cash-receipt*' => Http::response(['valid' => true])]);
        $annulled = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1, 'cash_receipt_number' => '4521']);
        $annulled->annul();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), ['cash_receipt_number' => '4521'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ClearanceCertificate::notAnnulled()->count());
    }

    public function test_store_fails_with_a_clear_error_when_financiero_cannot_verify_the_receipt(): void
    {
        Http::fake(['*/cash-receipt*' => Http::response(null, 503)]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), ['cash_receipt_number' => '4521'])
            ->assertSessionHasErrors('cash_receipt_number');

        $this->assertSame(0, ClearanceCertificate::count());
    }

    public function test_store_does_not_call_financiero_without_a_cash_receipt(): void
    {
        Http::fake();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.store', $this->property), ['purpose' => 'Venta'])
            ->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $this->assertNull(ClearanceCertificate::firstOrFail()->cash_receipt_number);
    }

    public function test_the_certificate_pdf_view_prints_the_cash_receipt_only_when_present(): void
    {
        $render = fn (ClearanceCertificate $certificate) => view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $this->property,
            'clearanceCertificate' => $certificate,
            'latest_record' => null,
            'main_owner' => null,
            'owners' => collect(),
            'processed_by_name' => null,
            'signer_name' => null,
            'signer_title' => null,
        ])->render();

        $with = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1, 'cash_receipt_number' => '4521']);
        $without = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 2]);

        $this->assertStringContainsString('Recibo de Caja No. 4521', $render($with));
        $this->assertStringNotContainsString('Recibo de Caja No.', $render($without));
    }

    public function test_the_certificate_pdf_prints_who_processed_it_title_cased(): void
    {
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $html = view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $this->property,
            'clearanceCertificate' => $certificate,
            'latest_record' => null,
            'main_owner' => null,
            'owners' => collect(),
            'processed_by_name' => 'maría josé pérez',
            'signer_name' => null,
            'signer_title' => null,
        ])->render();

        $this->assertStringContainsString('Procesado por: María José Pérez', $html);
    }

    public function test_the_certificate_pdf_omits_the_processed_by_line_when_absent(): void
    {
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $html = view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $this->property,
            'clearanceCertificate' => $certificate,
            'latest_record' => null,
            'main_owner' => null,
            'owners' => collect(),
            'processed_by_name' => null,
            'signer_name' => null,
            'signer_title' => null,
        ])->render();

        $this->assertStringNotContainsString('Procesado por:', $html);
    }

    public function test_the_certificate_pdf_lists_additional_owners_when_there_is_more_than_one(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'Juan Pérez', 'identification_number' => '111'])
            ->create();
        $property->owners()->create([
            'fiscal_year' => 2026, 'is_main' => false, 'order' => 2,
            'name' => 'Ana Gómez', 'identification_type' => 'cc', 'identification_number' => '222',
        ]);
        $certificate = ClearanceCertificate::create(['property_id' => $property->id, 'consecutive' => 1]);
        $mainOwner = $property->owners()->main()->latest()->first();
        $owners = app(PropertyTaxDocumentGenerationService::class)->activeOwnersForProperty($property);

        $html = view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $property,
            'clearanceCertificate' => $certificate,
            'latest_record' => null,
            'main_owner' => $mainOwner,
            'owners' => $owners,
            'processed_by_name' => null,
            'signer_name' => null,
            'signer_title' => null,
        ])->render();

        $this->assertStringContainsString('NOTA: El predio No. '.$property->cadastral_code.' tiene 2 propietarios', $html);
        $this->assertStringContainsString('222 - Ana Gómez', $html);
        $this->assertStringContainsString('111 y OTROS,', $html);
    }

    public function test_the_certificate_pdf_repeats_the_document_header_and_footer_on_every_page(): void
    {
        $property = PropertyFactory::new()->create();
        $certificate = ClearanceCertificate::create(['property_id' => $property->id, 'consecutive' => 1]);

        $html = view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $property,
            'clearanceCertificate' => $certificate,
            'latest_record' => null,
            'main_owner' => null,
            'owners' => collect(),
            'processed_by_name' => null,
            'signer_name' => null,
            'signer_title' => null,
        ])->render();

        $this->assertStringContainsString('class="doc-header"', $html);
        $this->assertStringContainsString('class="doc-footer"', $html);
        $this->assertStringContainsString('<meta name="pdf-page-numbers"', $html);
        $this->assertStringContainsString('CERTIFICADO DE PAZ Y SALVO PREDIAL', mb_strtoupper($html));
    }

    public function test_the_certificate_pdf_omits_the_owners_note_for_a_single_owner(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->create();
        $certificate = ClearanceCertificate::create(['property_id' => $property->id, 'consecutive' => 1]);
        $owners = app(PropertyTaxDocumentGenerationService::class)->activeOwnersForProperty($property);

        $html = view('pdf.treasury.property-tax.ClearanceCertificate', [
            'property' => $property,
            'clearanceCertificate' => $certificate,
            'latest_record' => null,
            'main_owner' => $owners->first(),
            'owners' => $owners,
            'processed_by_name' => null,
            'signer_name' => null,
            'signer_title' => null,
        ])->render();

        $this->assertStringNotContainsString('NOTA: El predio', $html);
    }

    public function test_active_owners_for_property_dedup_by_identification_number_across_fiscal_years(): void
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2025, 'is_main' => true, 'name' => 'Old Name', 'identification_number' => '999'])
            ->create();
        $property->owners()->create([
            'fiscal_year' => 2026, 'is_main' => true, 'order' => 1,
            'name' => 'Juan Pérez', 'identification_type' => 'cc', 'identification_number' => '999',
        ]);
        $property->owners()->create([
            'fiscal_year' => 2026, 'is_main' => false, 'order' => 2,
            'name' => 'Juan Pérez Duplicate', 'identification_type' => 'cc', 'identification_number' => '999',
        ]);

        $owners = app(PropertyTaxDocumentGenerationService::class)->activeOwnersForProperty($property);

        $this->assertCount(1, $owners);
        $this->assertSame('999', $owners->first()->identification_number);
    }

    public function test_the_latest_record_is_the_newest_fiscal_year_not_the_newest_created_row(): void
    {
        $property = PropertyFactory::new()
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 2600])
            ->create();
        PropertyRecordFactory::new()
            ->for($property)
            ->create(['fiscal_year' => 2025, 'appraisal_value' => 2500]);

        $this->assertSame(2026, $property->fresh()->latest_record->fiscal_year);
        $this->assertSame(2026, $property->fresh()->load('records')->latest_record->fiscal_year);
    }

    public function test_show_renders_with_clearance_certificate(): void
    {
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.show', [$this->property, $certificate]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/clearance-certificates/Show')
            ->has('clearanceCertificate')
        );
    }

    public function test_download_streams_pdf(): void
    {
        Http::fake(['*' => Http::response([
            'clearance_certificate_signer_name' => 'Jane Doe',
            'clearance_certificate_signer_title' => 'Tesorera',
        ])]);
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.clearance_certificates.download', [$this->property, $certificate]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_it_can_be_annulled_and_restored(): void
    {
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.annul', [$this->property, $certificate]));

        $response->assertRedirect();
        $this->assertTrue($certificate->fresh()->isAnnulled());

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.clearance_certificates.restore', [$this->property, $certificate]));

        $response->assertRedirect();
        $this->assertDatabaseHas('property_tax_clearance_certificates', ['id' => $certificate->id, 'annulled_at' => null]);
    }
}
