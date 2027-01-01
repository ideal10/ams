<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Support\Money\MoneyFactory;
use Carbon\Carbon;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

/**
 * The pages where years are ticked show what the document of those years will
 * charge, computed by the server: 2024, 2025 and 2026 owe 100.40, 100.40 and
 * 100.30, so 2025 and 2026 together are 201 pesos and not 101 + 101.
 */
class AmountsPreviewTest extends TenantTestCase
{
    private OfficeUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        Storage::fake();
        Queue::fake();
        $this->enableTenantFeatures();
        $this->user = OfficeUserFactory::new()->create();
        $this->property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026])
            ->hasRecords(1, fn () => ['fiscal_year' => 2024, 'appraisal_value' => 10040])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'appraisal_value' => 10040])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10030])
            ->create();
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024, 'administrative_charge' => '10.20']);
        Concept::create(['type' => 'property', 'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false, 'statute_id' => $statute->id])
            ->rates()->create(['value' => 10, 'divisor' => 1000]);
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);
        InterestRate::create(['applies_in_year' => 2026, 'applies_in_month' => 2, 'late_rate' => 0, 'current_rate' => 0]);
    }

    /**
     * @return array<string, array{string, list<int>, class-string<Invoice|PersuasiveInvoice>|null}>
     */
    public static function pages(): array
    {
        return [
            'invoice' => ['office.treasury.properties.invoices', [2024, 2025, 2026], Invoice::class],
            'persuasive invoice' => ['office.treasury.properties.persuasive_invoices', [2024, 2025, 2026], PersuasiveInvoice::class],
            'account statement' => ['office.treasury.properties.account_statements', [], null],
            'counter' => ['counter.property-tax', [], null],
        ];
    }

    /**
     * @param  list<int>  $tickedAtFirst
     * @param  class-string<Invoice|PersuasiveInvoice>|null  $document
     */
    #[DataProvider('pages')]
    public function test_the_page_shows_what_the_document_of_the_ticked_years_charges(string $routes, array $tickedAtFirst, ?string $document): void
    {
        $page = $routes === 'counter.property-tax' ? "{$routes}.show" : "{$routes}.create";
        $first = $this->open($page);
        $first->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preview.years', $tickedAtFirst)
            ->where('preview.total', $tickedAtFirst === [] ? 0 : 302 + 11)
            ->has('preview.rows', 3));

        $this->open($page, ['preview_years' => '2025,2026'])->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preview.years', [2025, 2026])
            ->where('preview.administrative_charge', 11)
            ->where('preview.total', 212)
            ->where('preview.rows.2024.total', 101)
            ->where('preview.rows', fn ($rows) => $rows[2025]['total'] + $rows[2026]['total'] === 201));

        $this->open($page, ['preview_years' => ''])->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preview.years', [])
            ->where('preview.total', 0)
            ->where('preview.administrative_charge', 0));

        if ($document !== null) {
            $this->post(route("{$routes}.store", $this->property), ['years' => [2025, 2026], 'notice_date' => '2026-02-01'])->assertSessionHasNoErrors();
            $this->assertSame('212.00', MoneyFactory::toDecimalString($document::sole()->amount));
        }
    }

    /**
     * @return array<string, array{string, class-string<Forgiveness|Exemption>, array<string, string>}>
     */
    public static function settlements(): array
    {
        return [
            'forgiveness' => ['forgiveness', Forgiveness::class, []],
            'exemption' => ['exemptions', Exemption::class, ['kind' => 'exoneration']],
        ];
    }

    /**
     * @param  class-string<Forgiveness|Exemption>  $document
     * @param  array<string, string>  $input
     */
    #[DataProvider('settlements')]
    public function test_a_settlement_page_lists_the_amounts_the_settlement_will_have(string $routes, string $document, array $input): void
    {
        $page = "office.treasury.properties.{$routes}";
        $this->open("{$page}.create")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('outstandingYears', fn ($years) => collect($years)->pluck('total')->all() === ['101', '101', '101'] && ! collect($years)->contains('chosen', true)));

        $this->open("{$page}.create", ['preview_years' => '2025,2026'])->assertInertia(fn (AssertableInertia $page) => $page
            ->where('outstandingYears', fn ($years) => collect($years)->where('chosen', true)->sum('total') === 201
                && collect($years)->where('chosen', true)->pluck('fiscal_year')->all() === [2025, 2026]));

        if ($document === Forgiveness::class) {
            return; // None of these years is prescribed.
        }

        $this->post(route("{$page}.store", $this->property), [...$input, 'years' => [2025, 2026], 'document' => UploadedFile::fake()->create('acuerdo.pdf', 10)])->assertSessionHasNoErrors();
        $settlement = $document::sole();
        $this->assertSame('201.00', MoneyFactory::toDecimalString($settlement->amount));
        $this->assertSame(201, array_sum(array_column($settlement->year_amounts ?? [], 'total')));

        $this->get(route("{$page}.show", [$this->property, $settlement]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('yearRows', fn ($rows) => collect($rows)->sum('total') === 201));
    }

    public function test_an_agreement_is_made_with_the_statement_amounts_it_shows(): void
    {
        $this->actingAs($this->user, 'office')->post(route('office.treasury.properties.account_statements.store', $this->property))->assertSessionHasNoErrors();
        $statement = AccountStatement::sole();
        $rows = collect($statement->year_amounts)->keyBy('fiscal_year');
        $total = $rows->only([2025, 2026])->sum(fn (array $year): int => (int) $year['total'] - (int) $year['administrative_charge']);

        $this->get(route('office.treasury.properties.account_statements.show', [$this->property, $statement]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('yearRows', fn ($years) => collect($years)->sum('total') === 302));
        $this->open('office.treasury.properties.agreements.create')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accountStatements.data.0.year_amounts', fn ($years) => collect($years)->pluck('total', 'fiscal_year')->all() === $rows->map(fn (array $year) => $year['total'])->all()));

        $store = fn (int|float ...$amounts) => $this->post(route('office.treasury.properties.agreements.store', $this->property), [
            'account_statement_id' => $statement->id,
            'assessment_ids' => $statement->assessments()->whereIn('fiscal_year', [2025, 2026])->pluck('property_tax_assessments.id')->all(),
            'installments' => array_map(fn (int|float $amount): array => ['due_date' => '2026-03-01', 'amount' => $amount], $amounts),
        ]);

        $store(100.5, $total - 100.5)->assertSessionHasErrors(['installments.0.amount', 'installments.1.amount']);
        $store(100, $total - 100)->assertSessionHasNoErrors();
        $agreement = Agreement::sole();
        $this->assertSame("{$total}.00", MoneyFactory::toDecimalString($agreement->total_amount));

        $this->post(route('office.treasury.properties.agreements.payments.store', [$this->property, $agreement]), [
            'installments' => [['id' => $agreement->installments()->value('id'), 'amount' => 99.5]], 'payment_method' => 'cash', 'paid_on' => '2026-02-01',
        ])->assertSessionHasErrors('installments.0.amount');
    }

    /**
     * @param  array<string, string>  $query
     */
    private function open(string $route, array $query = []): TestResponse
    {
        return $this->actingAs($this->user, 'office')->get(route($route, [$this->property, ...$query]))->assertOk();
    }
}
