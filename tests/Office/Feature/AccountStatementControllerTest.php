<?php

namespace Tests\Office\Feature;

use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\PropertyTaxCalculationService;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\TenantTestCase;

class AccountStatementControllerTest extends TenantTestCase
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
     * account statement PDF download threw a RelationNotFoundException.
     */
    public function test_download_returns_pdf_for_account_statement_with_assessment_data(): void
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

        /** @var AccountStatement $accountStatement */
        $accountStatement = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->actingAs($this->user, 'office')->get(route(
            'office.treasury.properties.account_statements.download',
            ['property' => $property->id, 'account_statement' => $accountStatement->id],
            false,
        ));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_download_renders_a_page_for_a_property_without_debt(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'paid_at' => Carbon::parse('2026-01-15')])
            ->create();

        /** @var AccountStatement $accountStatement */
        $accountStatement = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $this->assertSame([], $accountStatement->years);

        $html = view('pdf.treasury.property-tax.AccountStatement', [
            'property' => $property,
            'account_statement' => $accountStatement->load('assessments'),
            'latest_record' => $property->latest_record,
            'owners' => app(PropertyTaxDocumentGenerationService::class)->activeOwnersForProperty($property),
        ])->render();

        $this->assertStringContainsString('Estado de cuenta predial unificado', $html);
        $this->assertStringContainsString($property->cadastral_code, $html);
        $this->assertStringContainsString('Sin deuda pendiente', $html);

        $this->actingAs($this->user, 'office')->get(route(
            'office.treasury.properties.account_statements.download',
            ['property' => $property->id, 'account_statement' => $accountStatement->id],
            false,
        ))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_download_renders_one_table_row_per_owner_paired_with_their_own_id(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));

        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'Juan Pérez', 'identification_number' => '111'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000, 'paid_at' => Carbon::parse('2026-01-15')])
            ->create();
        $property->owners()->create([
            'fiscal_year' => 2026, 'is_main' => false, 'order' => 2,
            'name' => 'Ana Gómez', 'identification_type' => 'cc', 'identification_number' => '222',
        ]);

        /** @var AccountStatement $accountStatement */
        $accountStatement = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $html = view('pdf.treasury.property-tax.AccountStatement', [
            'property' => $property,
            'account_statement' => $accountStatement->load('assessments'),
            'latest_record' => $property->latest_record,
            'owners' => app(PropertyTaxDocumentGenerationService::class)->activeOwnersForProperty($property),
        ])->render();

        $this->assertMatchesRegularExpression(
            '/<tr>\s*<td>Juan Pérez<\/td>\s*<td>111<\/td>\s*<\/tr>/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/<tr>\s*<td>Ana Gómez<\/td>\s*<td>222<\/td>\s*<\/tr>/',
            $html,
        );
    }

    public function test_index_renders_with_account_statements(): void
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

        app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.account_statements.index', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/account-statements/Index')
            ->has('account_statements.data', 1)
            ->where('account_statements.data.0.total', fn ($total) => $total !== null)
        );
    }

    public function test_global_index_renders_with_property_data_and_computed_total(): void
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

        /** @var AccountStatement $accountStatement */
        $accountStatement = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $expectedTotal = $accountStatement->assessments->reduce(
            fn ($carry, $assessment) => $carry->add($assessment->total),
            MoneyFactory::zero(),
        );
        $expectedTotalString = MoneyFactory::toDecimalString($expectedTotal);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.account_statements.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/account-statements/Index')
            ->where('account_statements.data.0.property.latest_main_owner.name', 'Juan Pérez')
            ->where('account_statements.data.0.property.latest_record.address', 'Calle Falsa 123')
            ->where('account_statements.data.0.total', $expectedTotalString)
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

        /** @var AccountStatement $accountStatement */
        $accountStatement = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistAccountStatementForProperty(
            property: $property,
            interest_enabled: false,
            now: Carbon::parse('2026-02-01 12:00:00'),
        );

        $response = $this->actingAs($this->user, 'office')->get(route(
            'office.treasury.properties.account_statements.show',
            ['property' => $property->id, 'account_statement' => $accountStatement->id],
        ));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/account-statements/Show')
            ->has('lookups.propertyTypes')
            ->has('lookups.economicDestinations')
            ->has('lookups.fiscalUnitRanges')
            ->where('account_statement.assessments.0.details.0.type', 'property')
        );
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

        $response = $this->actingAs($this->user, 'office')->get(route('office.treasury.properties.account_statements.create', $property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/account-statements/Create')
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

        $response = $this->actingAs($this->user, 'office')->get(route('office.treasury.properties.account_statements.create', $property));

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
            ->from(route('office.treasury.account_statements.index'))
            ->get(route('office.treasury.properties.account_statements.create', $property))
            ->assertRedirect(route('office.treasury.account_statements.index'))
            ->assertSessionHas('office.error', __('exceptions.office.treasury.property_tax.no_pending_debt'))
            ->assertSessionHasNoErrors();
    }
}
