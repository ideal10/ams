<?php

namespace Tests\Office\Feature;

use App\Office\Calculators\Treasury\PropertyTax\CalculationContext;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Financiero\Treasury\FinancieroAgreementPaymentVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroExemptionVoucher;
use App\Office\Services\Financiero\Treasury\FinancieroForgivenessVoucher;
use App\Office\Services\Treasury\PropertyTaxBarcodeService;
use App\Office\Services\Treasury\PropertyTaxCalculationContextResolver;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\LocalDate;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use App\Services\Pdf\DocumentDate;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

/**
 * Late in the evening in Bogotá it is already the next day in UTC, the zone
 * instants are stored in. Every calendar day the application decides, sends or
 * prints is still the Bogotá one.
 */
class BogotaCalendarTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    /**
     * @return array<string, array{string, string}> the instant, and the day it is in Bogotá at 23:30
     */
    public static function lateEvenings(): array
    {
        return [
            'an ordinary day' => ['2026-10-02 04:30:00', '2026-10-01'],
            'the last of the year' => ['2027-01-01 04:30:00', '2026-12-31'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        Queue::fake();
        $this->setUpPrincipal();
        $this->actAsFinanciero(['property-tax:read']);
    }

    #[DataProvider('lateEvenings')]
    public function test_a_document_due_today_says_today_on_every_channel(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $invoice = $this->makeBilledInvoice();
        $invoice->update(['due_date' => LocalDate::endOfDay($today)]);

        $barcode = app(PropertyTaxBarcodeService::class)->fromCodes('415', '1234567', 7, $invoice->amount, $invoice->due_date);
        $this->assertStringEndsWith('(96)'.str_replace('-', '', $today), $barcode['human']);

        $this->postJson(route('office.api.financiero.property-tax.documents.lookup'), ['consecutives' => [7]])
            ->assertOk()
            ->assertJsonPath('data.0.due_date', $today)
            ->assertJsonPath('data.0.issued_at', $today);

        $records = app(InvoiceQueryController::class)
            ->store(Request::create('/', 'POST', ['ReferenceArray' => [['Reference2' => '7', 'ServiceCode' => '01']]]))
            ->getData(true)['RecordsArray'];
        $this->assertSame([$today.'T23:59:59'], $records[0]['MaxDateArray']);
    }

    #[DataProvider('lateEvenings')]
    public function test_interest_counts_bogota_days_at_the_rate_of_the_bogota_month(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $day = CarbonImmutable::parse($today);

        $property = PropertyFactory::new()->create();
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $day->year, 'appraisal_value' => 10000]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => $day->year, 'interest_start_year' => $day->year, 'interest_start_month' => 1]);
        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => true, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ])->rates()->create(['value' => 10, 'divisor' => 1000]);
        InterestRate::create(['applies_in_year' => $day->year, 'applies_in_month' => $day->month, 'late_rate' => 1.5, 'current_rate' => 0]);

        $context = app(PropertyTaxCalculationContextResolver::class)->resolve($record);

        $this->assertInstanceOf(CalculationContext::class, $context);
        $this->assertSame((float) ($day->dayOfYear - 1), $context->daysOfDelay());
    }

    #[DataProvider('lateEvenings')]
    public function test_a_clearance_certificate_is_for_the_year_it_is_in_bogota(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $year = (int) substr($today, 0, 4);
        $property = PropertyFactory::new()->create();
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year, 'paid_at' => now()]);

        $certificate = app(PropertyTaxDocumentGenerationService::class)->createClearanceCertificateForProperty($property, []);

        $this->assertSame($year.'-12-31', LocalDate::of($certificate->valid_until));
        $this->assertSame("31 de diciembre de {$year}", DocumentDate::long($certificate->valid_until));
    }

    #[DataProvider('lateEvenings')]
    public function test_what_goes_to_financiero_and_the_ledger_is_dated_today(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $invoice = $this->makeBilledInvoice();

        $forgiveness = Forgiveness::forceCreate(['property_id' => $invoice->property_id, 'consecutive' => 4, 'years' => [2023], 'amount' => 800]);
        $forgiveness->assessments()->attach($invoice->assessments->firstWhere('fiscal_year', 2023)->id);
        $this->assertSame($today, app(FinancieroForgivenessVoucher::class)->voucher($forgiveness)->date);

        PaymentReceipt::record($invoice, $invoice->amount, null);

        $event = LedgerEvent::query()->latest('id')->firstOrFail();
        $this->assertSame($today, $event->toArray()['occurred_on']);
    }

    #[DataProvider('lateEvenings')]
    public function test_the_bridge_reads_by_bogota_days_and_writes_bogota_times(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $invoice = $this->makeBilledInvoice();
        Forgiveness::forceCreate(['property_id' => $invoice->property_id, 'consecutive' => 4, 'years' => [2023], 'amount' => 800]);

        $this->getJson(route('office.api.financiero.property-tax.settlements.index', ['kind' => 'forgiveness', 'from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.created_at', $today.' 23:30:00');

        $this->getJson(route('office.api.financiero.property-tax.documents.index', ['issued_from' => $today, 'issued_to' => $today]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[DataProvider('lateEvenings')]
    public function test_a_staff_list_filtered_to_today_shows_what_was_made_tonight(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $invoice = $this->makeBilledInvoice();
        Agreement::create(['property_id' => $invoice->property_id, 'consecutive' => 1, 'years' => [2024], 'total_amount' => 1000, 'agreed_at' => now()]);

        $this->actingAs(OfficeUserFactory::new()->create(), 'office')
            ->get(route('office.treasury.agreements.index', ['from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('agreements.data', 1));
    }

    #[DataProvider('lateEvenings')]
    public function test_a_calendar_day_reaches_the_screen_as_that_day(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));

        $installment = new AgreementInstallment(['due_date' => $today]);

        $this->assertSame($today, $installment->toArray()['due_date']);
    }

    public function test_an_invoice_stays_pending_until_bogotas_midnight_of_its_due_day(): void
    {
        $invoice = $this->makeBilledInvoice();
        $invoice->update(['due_date' => LocalDate::endOfDay('2026-12-31')]);

        $isPending = fn (string $utc): bool => InvoiceSeries::pending($invoice->property_id, Carbon::parse($utc, 'UTC'))->isNotEmpty();

        $this->assertTrue($isPending('2027-01-01 04:30:00'));
        $this->assertFalse($isPending('2027-01-01 05:30:00'));
    }

    #[DataProvider('lateEvenings')]
    public function test_a_debt_is_asked_for_as_of_today_in_bogota(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);

        $this->getJson(route('office.api.financiero.property-tax.property-debt.show', ['cadastral_code' => '01-02-03']))
            ->assertOk()
            ->assertJsonPath('as_of', $today);
    }

    #[DataProvider('lateEvenings')]
    public function test_the_bridge_lists_what_was_made_tonight_as_made_today(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $this->makeAccountStatementWithAssessment();
        $this->payment();

        // Made this morning, and the day before in the evening.
        AccountStatement::query()->firstOrFail()->replicate()->fill(['consecutive' => 2])->forceFill(['created_at' => LocalDate::startOfDay($today)])->save();
        AccountStatement::query()->firstOrFail()->replicate()->fill(['consecutive' => 3])->forceFill(['created_at' => LocalDate::startOfDay($today)->subMinute()])->save();

        $this->getJson(route('office.api.financiero.property-tax.account-statements.index', ['created_today' => 1]))
            ->assertOk()
            ->assertJsonCount(2);

        $this->getJson(route('office.api.financiero.property-tax.agreement-payments.index', ['paid_from' => $today, 'paid_to' => $today]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[DataProvider('lateEvenings')]
    public function test_the_vouchers_of_a_payment_without_a_day_and_of_an_exemption_are_dated_today(string $utc, string $today): void
    {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $invoice = $this->makeBilledInvoice();
        $exemption = Exemption::forceCreate(['property_id' => $invoice->property_id, 'kind' => ExemptionKind::EXONERATION, 'consecutive' => 5, 'amount' => 800]);
        $exemption->assessments()->attach($invoice->assessments->firstWhere('fiscal_year', 2023)->id);

        $this->assertSame($today, app(FinancieroExemptionVoucher::class)->voucher($exemption)->date);
        $this->assertSame($today, app(FinancieroAgreementPaymentVoucher::class)->voucher($this->payment())->paidOn);
    }

    public function test_an_invoice_noticed_on_a_day_is_due_by_the_end_of_that_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 15:00:00', 'UTC'));
        $property = PropertyFactory::new()->create();
        PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2026, 'appraisal_value' => 10000]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2030]);
        Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ])->rates()->create(['value' => 10, 'divisor' => 1000]);
        DocumentSettingFactory::new()->create(['persuasive_invoice_generation_mode' => PersuasiveInvoiceGenerationMode::MANUAL]);

        $this->actingAs(OfficeUserFactory::new()->create(), 'office')
            ->post(route('office.treasury.properties.persuasive_invoices.store', $property), ['years' => [2026], 'notice_date' => '2027-01-01'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-01-01', LocalDate::of(PersuasiveInvoice::query()->firstOrFail()->due_date));
    }

    #[DataProvider('lateEvenings')]
    public function test_every_staff_list_with_a_date_filter_goes_by_bogota_days(string $utc, string $today): void
    {
        // What setUp logged has the day of the real clock, which may be the next one here.
        Activity::query()->delete();
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        $this->actingAs(OfficeUserFactory::new()->create(), 'office');
        $invoice = $this->makeBilledInvoice();
        ElectronicPayment::create(['status' => TransactionStatus::CREATED, 'amount' => 1310, 'currency' => 'COP', 'payable_type' => $invoice->getMorphClass(), 'payable_id' => $invoice->id]);
        PaymentReceipt::record($invoice, $invoice->amount, null);

        $lists = [
            'office.treasury.electronic_payments.index' => 'payments.data',
            'office.treasury.financiero_postings.index' => 'postings.data',
            'office.audit.activity_log.index' => 'activities.data',
        ];
        $tomorrow = CarbonImmutable::parse($today)->addDay()->toDateString();

        foreach ($lists as $route => $rows) {
            $count = fn (string $day): int => count(Arr::get($this->get(route($route, ['from' => $day, 'to' => $day]))->assertOk()->viewData('page')['props'], $rows));

            $this->assertGreaterThan(0, $count($today), $route);
            $this->assertSame(0, $count($tomorrow), $route);
        }
    }

    public function test_a_day_typed_in_another_accepted_format_is_stored_as_that_day(): void
    {
        $statement = $this->makeAccountStatementWithAssessment();

        $this->actingAs(OfficeUserFactory::new()->create(), 'office')
            ->post(route('office.treasury.properties.agreements.store', $statement->property_id), [
                'account_statement_id' => $statement->id,
                'installments' => [['due_date' => '15-10-2026', 'amount' => 1000]],
            ])
            ->assertSessionHasNoErrors();

        $agreement = Agreement::query()->firstOrFail();
        $installment = $agreement->installments()->firstOrFail();
        $this->assertSame('2026-10-15', $installment->toArray()['due_date']);

        $this->post(route('office.treasury.properties.agreements.payments.store', [$statement->property_id, $agreement]), [
            'installments' => [['id' => $installment->id, 'amount' => 1000]],
            'payment_method' => 'cash',
            'paid_on' => '01-10-2026',
        ])->assertSessionHasNoErrors();

        $this->assertSame('2026-10-01', AgreementPayment::query()->firstOrFail()->toArray()['paid_on']);
    }

    /**
     * A payment of an agreement over 2023, recorded now with no day of its own.
     */
    private function payment(): AgreementPayment
    {
        $invoice = $this->makeBilledInvoice(consecutive: 70, cadastralCode: '09-09-09');
        $assessment = $invoice->assessments->firstWhere('fiscal_year', 2023);
        $agreement = Agreement::create(['property_id' => $invoice->property_id, 'consecutive' => 70, 'years' => [2023], 'total_amount' => 800, 'agreed_at' => now()]);
        $agreement->assessments()->attach($assessment->id);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => '2026-12-31', 'amount' => 800]);

        return AgreementPayment::record($agreement, [$installment->id => 800], syncToFinanciero: false);
    }
}
