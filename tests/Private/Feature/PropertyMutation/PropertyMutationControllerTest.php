<?php

namespace Tests\Private\Feature\PropertyMutation;

use App\Private\Enums\Authorization\Permission;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Support\Money\MoneyFactory;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Private\Feature\PropertyMutation\Concerns\BuildsPropertyMutations;
use Tests\TenantTestCase;

class PropertyMutationControllerTest extends TenantTestCase
{
    use BuildsPropertyMutations;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01 10:00:00'));
        Storage::fake('local');
        $this->user = PrivateUserFactory::new()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function cancelPayload(): array
    {
        return ['operation' => 'cancel', 'cadastral_code' => self::CODE, 'fiscal_year' => self::YEAR];
    }

    /**
     * @return array<string, mixed>
     */
    private function linePayload(array $overrides = []): array
    {
        return [
            'operation' => 'inscribe',
            'cadastral_code' => self::CODE,
            'fiscal_year' => self::YEAR,
            'address' => 'CALLE 1 # 2-3',
            'appraisal_value' => '18000.50',
            'hectares' => 0,
            'square_meters' => 120,
            'built_area' => 80,
            'stratum' => 2,
            'rate_per_mille' => '7.25',
            'economic_destination_code' => 'A',
            'owners' => [
                ['order' => 1, 'name' => 'ANA GOMEZ', 'identification_type' => 'cc', 'identification_number' => self::MAIN_DOCUMENT, 'is_main' => true],
            ],
            ...$overrides,
        ];
    }

    private function store(array $overrides = [], ?PrivateUser $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->user, 'private')
            ->post(route('private.treasury.property_mutations.store'), [
                'document' => UploadedFile::fake()->create('resolucion-igac.pdf', 100),
                'lines' => [$this->cancelPayload(), $this->linePayload()],
                ...$overrides,
            ]);
    }

    public function test_inscribed_cadastral_code_must_have_exactly_25_characters(): void
    {
        foreach ([substr(self::CODE, 0, 24), self::CODE.'1'] as $code) {
            $this->store(['lines' => [$this->cancelPayload(), $this->linePayload(['cadastral_code' => $code])]])
                ->assertSessionHasErrors('lines.1.cadastral_code');
        }
    }

    public function test_cancelled_cadastral_code_can_have_any_length(): void
    {
        $this->store(['lines' => [
            [...$this->cancelPayload(), 'cadastral_code' => '12345'],
            $this->linePayload(),
        ]])->assertSessionDoesntHaveErrors();
    }

    public function test_index_and_create_render(): void
    {
        $this->makeDraft();

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_mutations.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/property-mutations/Index')
                ->has('mutations.data', 1)
                ->where('mutations.data.0.lines_count', 2));

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_mutations.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/property-mutations/Create')
                ->has('operations', 2)
                ->has('idTypes'));
    }

    public function test_financiero_update_igac_link_opens_the_mutations(): void
    {
        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.update_igac.index'))
            ->assertRedirect(route('private.treasury.property_mutations.index'));
    }

    public function test_store_saves_a_draft_with_its_proof_and_lines(): void
    {
        $this->store()->assertRedirect();

        $mutation = PropertyMutation::with('lines.owners')->sole();
        $this->assertSame(PropertyMutationStatus::DRAFT, $mutation->status);
        $this->assertSame(1, $mutation->consecutive);
        $this->assertSame($this->user->id, $mutation->created_by);
        $this->assertSame('resolucion-igac.pdf', $mutation->document_filename);
        Storage::disk('local')->assertExists($mutation->document_path);
        $this->assertSame(['cancel', 'inscribe'], $mutation->lines->pluck('operation')->map->value->all());
        $this->assertNull($mutation->lines[0]->appraisal_value);
        $this->assertCount(0, $mutation->lines[0]->owners);
        $this->assertSame('ANA GOMEZ', $mutation->lines[1]->owners[0]->name);
        $this->assertEquals(7.25, $mutation->lines[1]->rate_per_mille);
        $this->assertTrue(Activity::query()
            ->where('subject_type', $mutation->getMorphClass())
            ->where('subject_id', $mutation->id)
            ->where('causer_id', $this->user->id)
            ->exists());
    }

    public function test_store_requires_a_valid_proof_document_and_line_shape(): void
    {
        $this->store(['document' => null])->assertSessionHasErrors('document');
        $this->store(['document' => UploadedFile::fake()->create('script.exe', 10)])->assertSessionHasErrors('document');
        $this->store(['document' => UploadedFile::fake()->create('big.pdf', 20_000)])->assertSessionHasErrors('document');
        $this->store(['lines' => []])->assertSessionHasErrors('lines');
        $this->store(['lines' => [$this->linePayload(['operation' => 'cancel_inscribe', 'fiscal_year' => 'abc'])]])
            ->assertSessionHasErrors(['lines.0.operation', 'lines.0.fiscal_year']);

        $this->assertSame(0, PropertyMutation::count());
    }

    public function test_update_replaces_lines_and_discards_the_previous_validation(): void
    {
        $this->makeProperty();
        $this->store();
        $mutation = PropertyMutation::sole();
        $oldDocument = $mutation->document_path;
        $this->actingAs($this->user, 'private')->post(route('private.treasury.property_mutations.validate', $mutation));
        $this->assertNotNull($mutation->refresh()->validated_at);

        $this->actingAs($this->user, 'private')
            ->put(route('private.treasury.property_mutations.update', $mutation), [
                'document' => UploadedFile::fake()->create('resolucion-corregida.pdf', 100),
                'lines' => [$this->cancelPayload(), $this->linePayload(['appraisal_value' => '99000'])],
            ])
            ->assertRedirect(route('private.treasury.property_mutations.show', $mutation));

        $mutation->refresh()->load('lines');
        $this->assertNull($mutation->validated_at);
        $this->assertSame('99000.00', MoneyFactory::toDecimalString($mutation->lines[1]->appraisal_value));
        $this->assertSame('resolucion-corregida.pdf', $mutation->document_filename);
        Storage::disk('local')->assertMissing($oldDocument);
    }

    public function test_validate_apply_and_annul_round_trip(): void
    {
        $property = $this->makeProperty(['paid_at' => '2026-01-10']);
        $this->store();
        $mutation = PropertyMutation::sole();
        $as = $this->actingAs($this->user, 'private');

        $as->post(route('private.treasury.property_mutations.validate', $mutation))
            ->assertSessionHas('private.warning');

        $as->get(route('private.treasury.property_mutations.show', $mutation))
            ->assertInertia(fn ($page) => $page
                ->component('treasury/property-mutations/Show')
                ->where('issues.0.code', 'record_paid')
                ->where('lines.0.before.record.paid_at', '2026-01-10'));

        $as->post(route('private.treasury.property_mutations.apply', $mutation), ['acknowledge_warnings' => false])
            ->assertSessionHasErrors('error');
        $this->assertSame(PropertyMutationStatus::DRAFT, $mutation->refresh()->status);

        $as->post(route('private.treasury.property_mutations.apply', $mutation), ['acknowledge_warnings' => true])
            ->assertSessionHas('private.success');
        $this->assertSame(PropertyMutationStatus::APPLIED, $mutation->refresh()->status);
        $this->assertNotNull($mutation->issues()->first()->acknowledged_at);

        $as->get(route('private.treasury.property_mutations.show', $mutation))
            ->assertInertia(fn ($page) => $page
                ->where('mutation.status', 'applied')
                ->has('lines.0.effects', 2)
                ->has('lines.1.effects', 2)
                ->where('lines.1.before.record.paid_at', '2026-01-10')
                ->where('annulBlockers', []));

        $as->patch(route('private.treasury.property_mutations.annul', $mutation))
            ->assertSessionHas('private.success');
        $this->assertSame(PropertyMutationStatus::ANNULLED, $mutation->refresh()->status);
        $this->assertSame(1, $property->records()->count());
    }

    public function test_applied_mutations_cannot_be_edited_or_discarded(): void
    {
        $mutation = $this->makeDraft([[]], ['status' => PropertyMutationStatus::APPLIED]);
        $as = $this->actingAs($this->user, 'private');

        $as->get(route('private.treasury.property_mutations.edit', $mutation))
            ->assertRedirect(route('private.treasury.property_mutations.show', $mutation));
        $as->delete(route('private.treasury.property_mutations.destroy', $mutation))
            ->assertSessionHasErrors('error');
        $as->post(route('private.treasury.property_mutations.validate', $mutation))
            ->assertSessionHasErrors('error');
        $this->assertNotSoftDeleted($mutation);
    }

    public function test_destroy_discards_drafts(): void
    {
        $mutation = $this->makeDraft();

        $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.property_mutations.destroy', $mutation))
            ->assertRedirect(route('private.treasury.property_mutations.index'));

        $this->assertSoftDeleted($mutation);
    }

    public function test_lookup_returns_the_years_current_data(): void
    {
        $this->makeProperty();

        $this->actingAs($this->user, 'private')
            ->getJson(route('private.treasury.property_mutations.lookup', ['cadastral_code' => self::CODE, 'fiscal_year' => self::YEAR]))
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('record.appraisal_value', '10000.00')
            ->assertJsonPath('owners.0.identification_number', self::MAIN_DOCUMENT);
    }

    public function test_proof_document_can_be_downloaded(): void
    {
        $this->store();

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.property_mutations.document.download', PropertyMutation::sole()))
            ->assertOk()
            ->assertDownload('resolucion-igac.pdf');
    }

    public function test_each_step_requires_its_own_permission(): void
    {
        $viewer = PrivateUserFactory::new()->withPermissions(Permission::PropertyMutationsView)->create();
        $editor = PrivateUserFactory::new()->withPermissions(Permission::PropertyMutationsView, Permission::PropertyMutationsCreate)->create();
        $mutation = $this->makeDraft();

        $this->actingAs($viewer, 'private')->get(route('private.treasury.property_mutations.show', $mutation))->assertOk();
        $this->store(user: $viewer)->assertForbidden();
        $this->actingAs($viewer, 'private')->get(route('private.treasury.property_mutations.document.download', $mutation))->assertForbidden();

        $this->store(user: $editor)->assertRedirect();
        $this->actingAs($editor, 'private')->post(route('private.treasury.property_mutations.apply', $mutation))->assertForbidden();
        $this->actingAs($editor, 'private')->patch(route('private.treasury.property_mutations.annul', $mutation))->assertForbidden();
    }
}
