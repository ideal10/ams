<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\ExemptionFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Concerns\DescribesPropertyOnGlobalLists;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class ExemptionControllerTest extends TenantTestCase
{
    use DescribesPropertyOnGlobalLists, MakesBillableProperty;

    private OfficeUser $user;

    private bool $financieroUnreachable = false;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        Storage::fake('local');
        Http::fake(fn () => $this->financieroUnreachable
            ? Http::response(null, 500)
            : Http::response(['ok' => true, 'numerotipo' => 12, 'already_reversed' => false]));

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->property = $this->makeBillablePropertyForYears([2024, 2025, 2026]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function store(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.exemptions.store', $this->property), [
                'kind' => ExemptionKind::EXONERATION->value,
                'years' => [2025, 2026],
                'document' => UploadedFile::fake()->create('acuerdo.pdf', 100),
                ...$overrides,
            ]);
    }

    /**
     * @return array<int>
     */
    private function outstandingYears(): array
    {
        return collect(app(PropertyTaxCalculationService::class)->calculate($this->property))
            ->map(fn ($assessment): int => (int) $assessment->fiscal_year)->sort()->values()->all();
    }

    public function test_index_renders_with_exemptions(): void
    {
        ExemptionFactory::new()->create(['property_id' => $this->property->id]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.exemptions.index', $this->property))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/exemptions/Index')
                ->has('exemptions.data', 1)
            );
    }

    public function test_global_index_lists_every_property_exemption(): void
    {
        ExemptionFactory::new()->create(['property_id' => $this->property->id]);
        ExemptionFactory::new()->exemption()->create();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.exemptions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/exemptions/Index')
                ->has('exemptions.data', 2)
            );
    }

    public function test_create_lists_both_kinds_and_the_outstanding_years(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.exemptions.create', $this->property))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/exemptions/Create')
                ->has('kinds', 2)
                ->has('outstandingYears', 3)
            );
    }

    public function test_store_requires_a_document_and_a_valid_kind(): void
    {
        $this->store(['document' => null, 'kind' => 'discount'])->assertSessionHasErrors(['document', 'kind']);

        $this->assertSame(0, Exemption::count());
    }

    public function test_an_exoneration_settles_its_years_without_the_art_817_check(): void
    {
        $response = $this->store();

        $exemption = Exemption::firstOrFail();
        $response->assertRedirect(route('office.treasury.properties.exemptions.show', [$this->property, $exemption]));

        $this->assertSame(ExemptionKind::EXONERATION, $exemption->kind);
        $this->assertSame(1, $exemption->consecutive);
        $this->assertSame([2025, 2026], $exemption->years);
        $this->assertTrue($exemption->amount->isPositive());
        $this->assertSame($this->user->id, $exemption->created_by);
        Storage::disk('local')->assertExists($exemption->document_path);
        $this->assertSame([2024], $this->outstandingYears());
        $this->assertSame(2, PropertyRecord::where('settled_by_id', $exemption->id)->count());
    }

    public function test_each_kind_has_its_own_consecutive_series(): void
    {
        $this->store(['years' => [2024]]);
        $this->store(['years' => [2025], 'kind' => ExemptionKind::EXEMPTION->value]);

        $this->assertSame(
            [ExemptionKind::EXONERATION->value => 1, ExemptionKind::EXEMPTION->value => 1],
            Exemption::all()->mapWithKeys(fn (Exemption $exemption) => [$exemption->kind->value => $exemption->consecutive])->all(),
        );
    }

    public function test_store_posts_the_voucher_type_of_its_kind(): void
    {
        $this->store(['kind' => ExemptionKind::EXEMPTION->value]);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'exemption-vouchers')
            && $request['kind'] === 'exemption'
            && $request['voucher_type'] === 33
            && collect($request['assessments'])->pluck('fiscal_year')->map(fn ($year) => (int) $year)->all() === [2025, 2026]);
        $this->assertSame(12, Exemption::firstOrFail()->financiero_voucher_number);
    }

    public function test_a_year_already_settled_by_another_document_cannot_be_exempted(): void
    {
        $this->store(['years' => [2025]]);

        $this->store(['years' => [2025, 2026], 'kind' => ExemptionKind::EXEMPTION->value])->assertSessionHas('office.error');

        $this->assertSame(1, Exemption::count());
    }

    public function test_annulling_reopens_its_years_and_reverses_the_voucher(): void
    {
        $this->store();
        $exemption = Exemption::firstOrFail();

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.exemptions.annul', [$this->property, $exemption]))
            ->assertRedirect();

        $this->assertTrue($exemption->fresh()->isAnnulled());
        $this->assertSame([2024, 2025, 2026], $this->outstandingYears());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'exemption-voucher-reversal')
            && $request['kind'] === 'exoneration'
            && $request['exemption_consecutive'] === $exemption->consecutive);
    }

    public function test_show_and_pdf_render(): void
    {
        $this->store();
        $exemption = Exemption::firstOrFail();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.exemptions.show', [$this->property, $exemption]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/properties/exemptions/Show')
                ->has('exemption.assessments', 2)
                ->where('exemption.years', [2025, 2026])
            );

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.exemptions.download', [$this->property, $exemption]))
            ->assertOk();
    }

    public function test_the_activity_log_records_who_created_it(): void
    {
        $this->store();
        $exemption = Exemption::firstOrFail();

        $this->assertTrue(Activity::query()
            ->where('subject_type', $exemption->getMorphClass())
            ->where('subject_id', $exemption->id)
            ->where('event', 'created')
            ->where('causer_id', $this->user->id)
            ->exists());
    }

    public function test_global_index_describes_each_exemption_property_like_the_invoices_list(): void
    {
        $property = $this->makeDescribedProperty();
        ExemptionFactory::new()->create(['property_id' => $property->id]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.exemptions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $this->assertDescribesProperty(
                $page->component('treasury/exemptions/Index')->has('exemptions.data', 1),
                'exemptions.data.0.property',
            ));
    }
}
