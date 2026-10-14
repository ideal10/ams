<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\ClearanceCertificate;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;
use Tests\Private\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class ClearanceCertificateControllerTest extends TenantTestCase
{
    use MakesBillableProperty;
    use RefreshDatabase;

    private PrivateUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
        $this->property = PropertyFactory::new()->create();
    }

    public function test_index_renders_with_clearance_certificates(): void
    {
        ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.clearance_certificates.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/clearance-certificates/Index')
            ->has('clearanceCertificates.data', 1)
        );
    }

    public function test_global_index_renders_with_clearance_certificates(): void
    {
        ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.clearance_certificates.index'));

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

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.clearance_certificates.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/clearance-certificates/Index')
            ->where('clearanceCertificates.data.0.property.latest_main_owner.name', 'Juan Pérez')
            ->where('clearanceCertificates.data.0.property.latest_record.address', 'Calle Falsa 123')
        );
    }

    public function test_create_renders(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.clearance_certificates.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/clearance-certificates/Create')
        );
    }

    public function test_create_flags_outstanding_debt_on_entry(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));
        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.clearance_certificates.create', $property))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/clearance-certificates/Create')
                ->where('has_debt', true)
                ->where('debt_total', fn ($total) => (float) $total > 0)
            );
    }

    public function test_create_reports_no_debt_for_a_property_without_outstanding_assessments(): void
    {
        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.clearance_certificates.create', $this->property))
            ->assertInertia(fn ($page) => $page->where('has_debt', false));
    }

    public function test_store_creates_clearance_certificate(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.clearance_certificates.store', $this->property), [
                'purpose' => 'Venta del predio',
            ]);

        $certificate = ClearanceCertificate::firstOrFail();
        $response->assertRedirect(route('private.treasury.properties.clearance_certificates.show', [$this->property, $certificate]));

        $this->assertSame($this->property->id, $certificate->property_id);
        $this->assertSame(1, $certificate->consecutive);
        $this->assertSame('Venta del predio', $certificate->purpose);
        $this->assertNotNull($certificate->valid_until);

        $activity = Activity::where('subject_type', ClearanceCertificate::class)
            ->where('subject_id', $certificate->id)
            ->where('event', 'created')
            ->firstOrFail();
        $this->assertSame($this->user->id, $activity->causer_id);
    }

    public function test_store_is_rejected_when_the_property_has_outstanding_debt(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));
        $property = $this->makeBillableProperty2026();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.clearance_certificates.store', $property), ['purpose' => 'Venta'])
            ->assertSessionHasErrors('error');

        $this->assertSame(0, ClearanceCertificate::count());
    }

    public function test_store_succeeds_once_the_debt_is_paid(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01'));
        $property = $this->makeBillableProperty2026();
        $property->records()->update(['paid_at' => now()]);

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.clearance_certificates.store', $property), ['purpose' => 'Venta'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ClearanceCertificate::count());
    }

    public function test_show_renders_with_clearance_certificate(): void
    {
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.clearance_certificates.show', [$this->property, $certificate]));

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

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.clearance_certificates.download', [$this->property, $certificate]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_trashed_toggle_soft_deletes_then_restores(): void
    {
        $certificate = ClearanceCertificate::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.clearance_certificates.trashed_toggle', [$this->property, $certificate]));

        $response->assertRedirect();
        $this->assertSoftDeleted('property_tax_clearance_certificates', ['id' => $certificate->id]);

        $response = $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.clearance_certificates.trashed_toggle', [$this->property, $certificate]));

        $response->assertRedirect();
        $this->assertDatabaseHas('property_tax_clearance_certificates', ['id' => $certificate->id, 'deleted_at' => null]);
    }
}
