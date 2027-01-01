<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Api\Financiero\Concerns\DeliversBridgeMessages;
use Tests\TenantTestCase;

/**
 * The authorized invoices a screen of Financiero asks for, and their
 * annulment by the key that asked for them.
 */
class InboundInvoicesTest extends TenantTestCase
{
    use DeliversBridgeMessages;

    private const string INVOICES = 'authorized-invoices';

    private const string ANNULMENTS = 'invoice-annulments';

    private const string KEY = 'fin:desk:7b0e4b9e-0000-4000-8000-000000000001:invoice';

    private const string ANNUL_KEY = 'fin:desk:7b0e4b9e-0000-4000-8000-000000000001:annul';

    private AccountStatement $statement;

    /** @var list<string> The statement's assessments: 2023 owes 800 and 2024 owes 510 */
    private array $assessmentIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
        $this->actAsFinanciero(['property-tax:write']);
        Queue::fake();

        $billed = $this->makeBilledInvoice(consecutive: 1);
        $billed->annul();
        $this->statement = AccountStatement::create(['property_id' => $billed->property_id, 'consecutive' => 300, 'years' => [2023, 2024], 'valid_before' => now()->addDays(30)]);
        $this->assessmentIds = $billed->assessments()->orderBy('fiscal_year')->pluck('property_tax_assessments.id')->all();
        $this->statement->assessments()->attach($this->assessmentIds);
        Statute::query()->update(['administrative_charge' => 5000]);
        FinancieroPosting::query()->delete();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function prefixes(): array
    {
        return ['office' => [self::OFFICE], 'before the rename' => [self::PRIVATE]];
    }

    #[DataProvider('prefixes')]
    public function test_an_invoice_is_created_once_for_its_key(string $prefix): void
    {
        $this->assertSame(self::shape(self::example('authorized_invoice')['request']), self::shape($this->order()));

        $response = $this->deliver(self::INVOICES, self::KEY, $this->order(), $prefix);

        $this->assertSame(self::shape($this->example('authorized_invoice')['answers'][0]['body']), self::shape($response->json()));
        $years = $response->assertCreated()->json('years');
        $this->assertSame([[2023, '800', '0'], [2024, '510', '0']], array_map(fn (array $year): array => [$year['fiscal_year'], $year['total'], $year['administrative_charge']], $years));

        $values = ['consecutive' => 2, 'amount' => '1310', 'years' => $years];
        $this->assertAnswers($response, 'authorized_invoice', 'recorded', $values);
        $this->assertAnswers($this->deliver(self::INVOICES, self::KEY, $this->order(), $prefix), 'authorized_invoice', 'replayed', $values);

        $invoice = AuthorizedInvoice::sole();
        $posting = $this->posting(self::KEY);
        $this->assertSame(
            ['in', 'authorized_invoice', FinancieroPostingStatus::EXTERNAL, $invoice->id, '2'],
            [$posting->direction, $posting->type, $posting->status, $posting->postable_id, $posting->document_number],
        );
        $this->assertSame('invoice:2:sync:1', FinancieroPosting::where('direction', 'out')->sole()->idempotency_key);
    }

    public function test_only_the_years_of_an_agreement_payment_go_without_the_administrative_charge(): void
    {
        $this->deliver(self::INVOICES, self::KEY, $this->order(['assessment_ids' => [$this->assessmentIds[1]], 'purpose' => null]))
            ->assertCreated()
            ->assertJsonPath('amount', '5510')
            ->assertJsonPath('administrative_charge', '5000')
            ->assertJsonPath('years.*.fiscal_year', [2024]);

        $this->deliver(self::INVOICES, 'fin:desk:2:invoice', $this->order(['assessment_ids' => [$this->assessmentIds[0]]]))
            ->assertCreated()->assertJsonPath('amount', '800')->assertJsonPath('administrative_charge', '0');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('refusedOrders')]
    public function test_an_order_that_cannot_be_met_creates_nothing(array $changes, int $status, string $code): void
    {
        $this->deliver(self::INVOICES, self::KEY, $this->order($changes))->assertStatus($status)->assertJsonPath('code', $code);

        $this->assertSame(0, AuthorizedInvoice::count());
        $this->assertSame([FinancieroPostingStatus::FAILED, $code], [$this->posting(self::KEY)->status, $this->posting(self::KEY)->error_code]);
    }

    /**
     * @return array<string, array{array<string, mixed>, int, string}>
     */
    public static function refusedOrders(): array
    {
        return [
            'an unknown statement' => [['account_statement_consecutive' => 99], 404, 'data.document_missing'],
            'a year that is not of the statement' => [['assessment_ids' => ['01JGF0000000000000000000A1']], 422, 'data.payload_invalid'],
            'no years' => [['assessment_ids' => []], 422, 'data.payload_invalid'],
            'an unknown purpose' => [['purpose' => 'other'], 422, 'data.payload_invalid'],
        ];
    }

    public function test_a_year_outside_the_statement_is_not_left_out_in_silence(): void
    {
        $this->deliver(self::INVOICES, self::KEY, $this->order(['assessment_ids' => [$this->assessmentIds[0], '01JGF0000000000000000000A1']]))->assertUnprocessable();

        $this->assertSame(0, AuthorizedInvoice::count());
    }

    public function test_years_already_paid_settled_or_in_another_invoice_are_not_open(): void
    {
        $record = PropertyRecord::where('fiscal_year', 2023)->sole();

        foreach (['paid_at', 'settled_at'] as $column) {
            $record->forceFill(['paid_at' => null, 'settled_at' => null, $column => now()])->saveQuietly();
            $this->deliver(self::INVOICES, self::KEY, $this->order())->assertUnprocessable()->assertJsonPath('code', 'data.years_not_open');
        }

        $record->forceFill(['settled_at' => null])->saveQuietly();
        $this->deliver(self::INVOICES, 'fin:desk:2:invoice', $this->order())->assertCreated();
        $this->deliver(self::INVOICES, self::KEY, $this->order())->assertUnprocessable()->assertJsonPath('code', 'data.years_not_open');

        // The same key works once the other invoice is annulled.
        AuthorizedInvoice::sole()->annul();
        $this->deliver(self::INVOICES, self::KEY, $this->order())->assertCreated();
    }

    /**
     * Another process creates an invoice of the same years once this message
     * has read its statement, or once it has locked the property.
     */
    #[DataProvider('moments')]
    public function test_an_invoice_another_process_creates_meanwhile_is_not_repeated(string $table, int $created): void
    {
        $this->meanwhile($this->reads($table), fn () => DB::table('property_tax_invoices')->insert([
            'id' => (string) Str::ulid(), 'property_id' => $this->statement->property_id, 'consecutive' => 50, 'amount' => 800,
            'years' => '[2023]', 'due_date' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now(),
        ]));

        $this->deliver(self::INVOICES, self::KEY, $this->order());

        $this->assertSame($created === 1, $this->hadToWait);
        $this->assertSame([$created, 1 - $created], [AuthorizedInvoice::count(), Invoice::where('consecutive', 50)->count()]);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function moments(): array
    {
        return ['before the property is locked' => ['property_tax_account_statements', 0], 'after' => ['property_tax_assessments', 1]];
    }

    #[DataProvider('prefixes')]
    public function test_an_annulment_finds_the_invoice_by_its_key(string $prefix): void
    {
        $this->assertSame(self::shape(self::example('invoice_annulment')['request']), self::shape($this->annulment()));
        $this->deliver(self::INVOICES, self::KEY, $this->order(), $prefix)->assertCreated();

        // The screen lost the answer, so it has no number to give.
        $this->assertAnswers($this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment(), $prefix), 'invoice_annulment', 'recorded', ['consecutive' => 2]);
        $this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment(), $prefix)->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('consecutive', 2);

        $this->assertTrue(AuthorizedInvoice::sole()->isAnnulled());
        $this->assertSame(AuthorizedInvoice::sole()->id, $this->posting(self::ANNUL_KEY)->postable_id);

        // And its years are free again.
        $this->deliver(self::INVOICES, 'fin:desk:2:invoice', $this->order(), $prefix)->assertCreated();
    }

    public function test_an_annulment_that_comes_first_blocks_the_invoice(): void
    {
        $this->assertAnswers($this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment()), 'invoice_annulment', 'nothing_to_reverse');
        $this->assertAnswers($this->deliver(self::INVOICES, self::KEY, $this->order()), 'authorized_invoice', 'booking_reversed');

        $this->assertSame(0, AuthorizedInvoice::count());
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $this->posting(self::KEY)->status);
    }

    public function test_an_invoice_an_older_release_asked_for_is_found_by_its_number(): void
    {
        $this->postJson(self::OFFICE.self::INVOICES, ['account_statement_consecutive' => 300])->assertCreated()->assertJsonPath('consecutive', 2);

        $this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment(['consecutive' => 2]))->assertOk()->assertJsonPath('outcome', 'recorded');

        $this->assertTrue(AuthorizedInvoice::sole()->isAnnulled());
    }

    public function test_one_annulled_in_ams_is_annulled_all_the_same(): void
    {
        $this->deliver(self::INVOICES, self::KEY, $this->order())->assertCreated();
        AuthorizedInvoice::sole()->annul();

        $this->assertAnswers($this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment()), 'invoice_annulment', 'recorded', ['consecutive' => 2]);
    }

    public function test_a_paid_invoice_is_not_annulled_and_says_what_paid_it(): void
    {
        $this->deliver(self::INVOICES, self::KEY, $this->order())->assertCreated();
        $invoice = AuthorizedInvoice::sole();
        $receipt = PaymentReceipt::record($invoice, 1310, financieroReceiptNumber: 501);

        $this->assertAnswers($this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment()), 'invoice_annulment', 'document_paid', ['message' => 'El documento ya está pagado con el recibo Nro. 1 de AMS (recibo de caja Nro. 501 de Financiero).']);

        $receipt->reverse();
        ElectronicPayment::create(['status' => 'created', 'provider' => 'wompi', 'amount' => 1310, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => $invoice->getMorphClass()])->updateStatus(TransactionStatus::SUCCEEDED);
        $this->deliver(self::ANNULMENTS, self::ANNUL_KEY, $this->annulment())->assertConflict()->assertJsonPath('paid_by', 'electronic_payment');

        $this->assertFalse($invoice->fresh()->isAnnulled());
        $this->assertSame([FinancieroPostingStatus::FAILED, 2], [$this->posting(self::ANNUL_KEY)->status, $this->posting(self::ANNUL_KEY)->attempts]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function order(array $changes = []): array
    {
        return ['account_statement_consecutive' => 300, 'assessment_ids' => $this->assessmentIds, 'purpose' => 'agreement_payment', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function annulment(array $changes = []): array
    {
        return ['invoice_key' => self::KEY, 'document_type' => 'authorized_invoice', 'consecutive' => null, ...$changes];
    }
}
