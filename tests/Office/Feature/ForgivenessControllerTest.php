<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Concerns\DescribesPropertyOnGlobalLists;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class ForgivenessControllerTest extends TenantTestCase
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
            : Http::response(['ok' => true, 'numerotipo' => 77, 'already_reversed' => false]));

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->property = $this->makeBillablePropertyForYears([2018, 2019, 2026]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function store(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.forgiveness.store', $this->property), [
                'years' => [2018, 2019],
                'document' => UploadedFile::fake()->create('resolucion.pdf', 100),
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

    public function test_index_renders_with_forgiveness_records(): void
    {
        Forgiveness::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.forgiveness.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/forgiveness/Index')
            ->has('forgiveness.data', 1)
        );
    }

    public function test_global_index_lists_every_property_forgiveness(): void
    {
        Forgiveness::create(['property_id' => $this->property->id, 'consecutive' => 1]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.forgiveness.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/forgiveness/Index')
                ->has('forgiveness.data', 1)
            );
    }

    public function test_create_lists_outstanding_years_flagging_the_prescribed_ones(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.forgiveness.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/forgiveness/Create')
            ->has('outstandingYears', 3)
            ->where('outstandingYears.0.fiscal_year', 2018)
            ->where('outstandingYears.0.prescribed', true)
            ->where('outstandingYears.2.fiscal_year', 2026)
            ->where('outstandingYears.2.prescribed', false)
            ->where('calculationError', null)
        );
    }

    public function test_store_requires_a_document(): void
    {
        $this->store(['document' => null])->assertSessionHasErrors('document');

        $this->assertSame(0, Forgiveness::count());
    }

    public function test_store_settles_the_years_and_computes_the_amount_from_their_assessments(): void
    {
        $response = $this->store();

        $forgiveness = Forgiveness::firstOrFail();
        $response->assertRedirect(route('office.treasury.properties.forgiveness.show', [$this->property, $forgiveness]));

        $this->assertSame([2018, 2019], $forgiveness->years);
        $this->assertSame([2018, 2019], $forgiveness->assessments()->orderBy('fiscal_year')->pluck('fiscal_year')->map(fn ($year) => (int) $year)->all());
        $assessmentsTotal = $forgiveness->assessments->reduce(fn ($carry, $assessment) => $carry->add($assessment->total), MoneyFactory::zero());
        $this->assertTrue($forgiveness->amount->isPositive());
        $this->assertTrue($forgiveness->amount->equals($assessmentsTotal));
        $this->assertSame($this->user->id, $forgiveness->created_by);
        $this->assertSame('127.0.0.1', $forgiveness->ip);
        $this->assertSame('resolucion.pdf', $forgiveness->document_filename);
        Storage::disk('local')->assertExists($forgiveness->document_path);

        $this->assertSame([2026], $this->outstandingYears());
        $this->assertSame(2, PropertyRecord::where('settled_by_id', $forgiveness->id)->count());
    }

    public function test_a_year_short_of_the_five_year_term_cannot_be_forgiven(): void
    {
        $this->store(['years' => [2019, 2026]])->assertSessionHas('office.error');

        $this->assertSame(0, Forgiveness::count());
        $this->assertSame(0, Assessment::count(), 'a refused forgiveness persists nothing');
        $this->assertSame([2018, 2019, 2026], $this->outstandingYears());
    }

    public function test_a_year_that_is_not_outstanding_cannot_be_forgiven(): void
    {
        $this->property->records()->inYear(2018)->first()->update(['paid_at' => now()]);

        $this->store()->assertSessionHas('office.error');

        $this->assertSame(0, Forgiveness::count());
    }

    public function test_store_posts_the_voucher_with_one_line_per_year_to_financiero(): void
    {
        $this->store();

        $forgiveness = Forgiveness::firstOrFail();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'forgiveness-vouchers')
            && $request['forgiveness_consecutive'] === $forgiveness->consecutive
            && $request['user_document'] === '1010'
            && $request['cadastral_code'] === $this->property->cadastral_code
            && collect($request['assessments'])->pluck('fiscal_year')->map(fn ($year) => (int) $year)->all() === [2018, 2019]);
        $this->assertSame(77, $forgiveness->financiero_voucher_number);
        $this->assertNotNull($forgiveness->financiero_synced_at);
    }

    public function test_store_succeeds_even_if_financiero_bridge_is_unreachable(): void
    {
        $this->financieroUnreachable = true;

        $this->store()->assertRedirect();

        $forgiveness = Forgiveness::firstOrFail();
        $this->assertNull($forgiveness->financiero_synced_at);
        $this->assertNotNull($forgiveness->financiero_sync_error);
        $this->assertSame([2026], $this->outstandingYears());
    }

    public function test_download_document_streams_the_uploaded_file(): void
    {
        $this->store();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.forgiveness.document.download', [$this->property, Forgiveness::firstOrFail()]))
            ->assertOk();
    }

    public function test_download_renders_the_pdf(): void
    {
        $this->store();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.forgiveness.download', [$this->property, Forgiveness::firstOrFail()]))
            ->assertOk();
    }

    public function test_annulling_reopens_only_its_years_and_reverses_the_voucher(): void
    {
        $annuller = OfficeUserFactory::new()->create(['identification_number' => '2020']);
        $this->property->records()->inYear(2026)->first()->update(['paid_at' => now()]);
        $this->store();
        $forgiveness = Forgiveness::firstOrFail();

        $this->actingAs($annuller, 'office')
            ->post(route('office.treasury.properties.forgiveness.annul', [$this->property, $forgiveness]))
            ->assertRedirect();

        $this->assertTrue($forgiveness->fresh()->isAnnulled());
        $this->assertSame([2018, 2019], $this->outstandingYears());
        $this->assertNotNull($this->property->records()->inYear(2026)->first()->paid_at);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'forgiveness-voucher-reversal')
            && $request['forgiveness_consecutive'] === $forgiveness->consecutive
            && $request['user_document'] === '2020');
        $this->assertSame(
            ['charge', 'settlement', 'reversal', 'reversal'],
            Transaction::orderBy('consecutive')->get()->map(fn (Transaction $transaction) => $transaction->kind->value)->all(),
        );
        $this->assertSame(
            ['voucher' => 'posted', 'voucher_reversal' => 'posted'],
            FinancieroPosting::orderBy('created_at')->get()->mapWithKeys(fn (FinancieroPosting $posting) => [$posting->operation->value => $posting->status->value])->all(),
        );
    }

    public function test_restoring_settles_the_years_again(): void
    {
        $this->store();
        $forgiveness = Forgiveness::firstOrFail();

        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.forgiveness.annul', [$this->property, $forgiveness]));
        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.forgiveness.restore', [$this->property, $forgiveness]))->assertRedirect();

        $this->assertDatabaseHas('property_tax_forgiveness', ['id' => $forgiveness->id, 'annulled_at' => null]);
        $this->assertSame([2026], $this->outstandingYears());
        $this->assertSame(2, Transaction::where('kind', TransactionKind::SETTLEMENT)->count());
        $this->assertSame(3, FinancieroPosting::count());
    }

    public function test_restoring_is_blocked_once_a_year_was_paid_meanwhile(): void
    {
        $this->store();
        $forgiveness = Forgiveness::firstOrFail();
        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.forgiveness.annul', [$this->property, $forgiveness]));
        $this->property->records()->inYear(2019)->first()->update(['paid_at' => now()]);

        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.forgiveness.restore', [$this->property, $forgiveness]))->assertSessionHas('office.error');

        $this->assertTrue($forgiveness->fresh()->isAnnulled());
    }

    public function test_the_activity_log_records_who_created_and_annulled_it(): void
    {
        $this->store();
        $forgiveness = Forgiveness::firstOrFail();
        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.forgiveness.annul', [$this->property, $forgiveness]));

        $events = Activity::query()
            ->where('subject_type', $forgiveness->getMorphClass())
            ->where('subject_id', $forgiveness->id)
            ->orderBy('id')
            ->get();

        $this->assertSame(['created', 'updated'], $events->pluck('event')->all());
        $this->assertTrue($events->every(fn (Activity $activity) => $activity->causer_id === $this->user->id));
        $this->assertTrue(Activity::query()
            ->where('subject_type', (new PropertyRecord)->getMorphClass())
            ->where('causer_id', $this->user->id)
            ->exists());
    }

    public function test_global_index_describes_each_forgiveness_property_like_the_invoices_list(): void
    {
        $property = $this->makeDescribedProperty();
        Forgiveness::create(['property_id' => $property->id, 'consecutive' => 2, 'years' => [2026]]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.forgiveness.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $this->assertDescribesProperty(
                $page->component('treasury/forgiveness/Index')->has('forgiveness.data', 1),
                'forgiveness.data.0.property',
            ));
    }
}
