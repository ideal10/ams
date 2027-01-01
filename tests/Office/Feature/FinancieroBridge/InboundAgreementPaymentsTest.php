<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Api\Financiero\Concerns\DeliversBridgeMessages;
use Tests\TenantTestCase;

/**
 * The payments of an AMS agreement that Financiero receives, and their
 * reversals.
 */
class InboundAgreementPaymentsTest extends TenantTestCase
{
    use DeliversBridgeMessages;

    private const string PAYMENTS = 'agreement-payments';

    private const string REVERSALS = 'agreement-payment-reversals';

    private const string KEY = 'fin:agreement-payment:61:0';

    /** Of 1000 pesos, in installments of 600 and 400. */
    private Agreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 15:00:00');
        $this->enableTenantFeatures();
        $this->setUpPrincipal();
        $this->actAsFinanciero(['property-tax:write']);
        Queue::fake();

        $this->agreement = app(PropertyTaxDocumentGenerationService::class)->createAgreementFromAccountStatement(
            $this->makeAccountStatementWithAssessment(1000),
            [['due_date' => '2027-01-31', 'amount' => 600], ['due_date' => '2027-02-28', 'amount' => 400]],
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function prefixes(): array
    {
        return ['office' => [self::OFFICE], 'before the rename' => [self::PRIVATE]];
    }

    #[DataProvider('prefixes')]
    public function test_a_payment_is_recorded_once_and_not_sent_back(string $prefix): void
    {
        $this->assertSame(self::shape(self::example('agreement_payment')['request']), self::shape($this->payment()));

        $this->assertAnswers($this->deliver(self::PAYMENTS, self::KEY, $this->payment(), $prefix), 'agreement_payment', 'recorded', ['payment_consecutive' => 1]);
        $this->assertAnswers($this->deliver(self::PAYMENTS, self::KEY, $this->payment(), $prefix), 'agreement_payment', 'replayed', ['payment_consecutive' => 1]);

        $payment = AgreementPayment::sole();
        $this->assertSame(['600.00', '2026-12-29', '192.0.2.20'], [MoneyFactory::toDecimalString($payment->amount), $payment->paid_on->toDateString(), $payment->ip]);
        $this->assertSame([true, false], $this->agreement->installments()->orderBy('number')->get()->map(fn ($installment) => $installment->paid_at !== null)->all());
        $this->assertSame('2026-12-29', Transaction::where('kind', 'payment')->sole()->occurred_on->toDateString());

        $posting = FinancieroPosting::sole();
        $this->assertSame(
            [self::KEY, 'in', 'agreement_payment', FinancieroPostingStatus::EXTERNAL, $payment->id, '1'],
            [$posting->idempotency_key, $posting->direction, $posting->type, $posting->status, $posting->postable_id, $posting->document_number],
        );
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('refusedPayments')]
    public function test_a_payment_that_is_not_owed_records_nothing(array $changes, int $status, string $code): void
    {
        $this->deliver(self::PAYMENTS, self::KEY, $this->payment($changes))->assertStatus($status)->assertJsonPath('code', $code);

        $this->assertSame(0, AgreementPayment::count());
        $this->assertSame([FinancieroPostingStatus::FAILED, $code], [FinancieroPosting::sole()->status, FinancieroPosting::sole()->error_code]);
    }

    /**
     * @return array<string, array{array<string, mixed>, int, string}>
     */
    public static function refusedPayments(): array
    {
        return [
            'an unknown agreement' => [['agreement_consecutive' => 99], 404, 'data.document_missing'],
            'an unknown installment' => [['installments' => [['number' => 1, 'amount' => '600'], ['number' => 3, 'amount' => '1']]], 422, 'data.payload_invalid'],
            'an installment twice' => [['installments' => [['number' => 1, 'amount' => '300'], ['number' => 1, 'amount' => '300']]], 422, 'data.payload_invalid'],
            'more than the installment' => [['installments' => [['number' => 1, 'amount' => '601']]], 422, 'data.amount_mismatch'],
            'cents' => [['installments' => [['number' => 1, 'amount' => '599.50']]], 422, 'data.payload_invalid'],
            'nothing' => [['installments' => [['number' => 1, 'amount' => '0']]], 422, 'data.payload_invalid'],
            'no day' => [['collected_on' => null], 422, 'data.payload_invalid'],
        ];
    }

    public function test_an_installment_takes_what_it_still_lacks_and_no_more(): void
    {
        $part = fn (string $amount): array => $this->payment(['installments' => [['number' => 1, 'amount' => $amount]]]);

        $this->deliver(self::PAYMENTS, self::KEY, $part('200'))->assertCreated();
        $this->deliver(self::PAYMENTS, 'fin:agreement-payment:62:0', $part('401'))
            ->assertUnprocessable()->assertJsonPath('code', 'data.amount_mismatch')->assertJsonPath('message', 'A la cuota Nro. 1 le faltan $400, menos de lo que se abona.');
        $this->deliver(self::PAYMENTS, 'fin:agreement-payment:62:0', $part('400'))->assertCreated();

        $this->deliver(self::PAYMENTS, 'fin:agreement-payment:63:0', $part('1'))
            ->assertConflict()->assertJsonPath('code', 'data.installment_not_open')->assertJsonPath('message', 'La cuota Nro. 1 ya está pagada.');
        $this->assertSame('600.00', MoneyFactory::toDecimalString($this->agreement->activePaidAmount()));
    }

    public function test_an_annulled_agreement_takes_no_payment(): void
    {
        $this->agreement->annul();

        $this->assertAnswers($this->deliver(self::PAYMENTS, self::KEY, $this->payment()), 'agreement_payment', 'document_annulled');
        $this->assertSame(0, AgreementPayment::count());
    }

    #[DataProvider('prefixes')]
    public function test_a_reversal_opens_the_installment_once(string $prefix): void
    {
        $this->assertSame(self::shape(self::example('agreement_payment_reversal')['request']), self::shape($this->reversal()));
        $this->deliver(self::PAYMENTS, self::KEY, $this->payment(), $prefix)->assertCreated();

        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(), $prefix), 'agreement_payment_reversal', 'reversed', ['payment_consecutive' => 1]);
        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(), $prefix), 'agreement_payment_reversal', 'replayed', ['payment_consecutive' => 1]);

        $this->assertNotNull(AgreementPayment::sole()->reversed_at);
        $this->assertNull($this->agreement->installments()->where('number', 1)->value('paid_at'));
        $this->assertSame('2026-12-30', Transaction::where('kind', 'reversal')->sole()->occurred_on->toDateString());
        $this->assertSame(0, FinancieroPosting::where('direction', 'out')->where('status', FinancieroPostingStatus::PENDING)->count());

        $this->deliver(self::PAYMENTS, 'fin:agreement-payment:61:1', $this->payment(), $prefix)->assertCreated()->assertJsonPath('payment_consecutive', 2);
    }

    public function test_only_the_newest_payment_is_reversed(): void
    {
        $second = ['payment_key' => 'fin:agreement-payment:62:0', 'payment_consecutive' => 2];
        $this->deliver(self::PAYMENTS, self::KEY, $this->payment())->assertCreated();
        $this->deliver(self::PAYMENTS, $second['payment_key'], $this->payment(['installments' => [['number' => 2, 'amount' => '400']]]))->assertCreated();
        $message = __('exceptions.office.treasury.property_tax.reverse_latest_agreement_payment_first');
        $olderKeys = ['error' => $message, 'error_key' => 'exceptions.office.treasury.property_tax.reverse_latest_agreement_payment_first'];
        $reverseFirst = fn () => $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal());

        $this->assertAnswers($reverseFirst(), 'agreement_payment_reversal', 'not_latest_payment', $olderKeys);
        $this->assertSame([FinancieroPostingStatus::FAILED, 'data.not_latest_payment'], [$this->posting(self::KEY.':reversal')->status, $this->posting(self::KEY.':reversal')->error_code]);
        $this->assertSame(0, AgreementPayment::whereNotNull('reversed_at')->count());
        $this->assertNotNull($this->agreement->fresh()->paid_at);

        $this->deliver(self::REVERSALS, $second['payment_key'].':reversal', $this->reversal($second))->assertOk()->assertJsonPath('reversed', true);
        $this->assertAnswers($reverseFirst(), 'agreement_payment_reversal', 'reversed', ['payment_consecutive' => 1]);

        // Once reversed it stays so, whatever is paid later.
        $this->deliver(self::PAYMENTS, 'fin:agreement-payment:63:0', $this->payment())->assertCreated();
        $this->assertAnswers($reverseFirst(), 'agreement_payment_reversal', 'replayed', ['payment_consecutive' => 1]);
        $this->deleteJson(self::OFFICE.self::PAYMENTS.'/1')->assertOk();
    }

    #[DataProvider('prefixes')]
    public function test_an_older_release_reverses_only_the_newest_payment(string $prefix): void
    {
        foreach ([1 => 600, 2 => 400] as $number => $amount) {
            $this->postJson($prefix.self::PAYMENTS, ['agreement_consecutive' => 1, 'installments' => [['number' => $number, 'amount' => $amount]]])->assertCreated();
        }

        $this->deleteJson($prefix.self::PAYMENTS.'/1')->assertConflict()->assertJsonPath('code', 'data.not_latest_payment')->assertJsonPath('retryable', false);
        $this->assertSame(0, AgreementPayment::whereNotNull('reversed_at')->count());

        foreach ([2, 1, 1] as $consecutive) {
            $this->deleteJson($prefix.self::PAYMENTS."/{$consecutive}")->assertOk();
        }
        $this->assertSame(2, AgreementPayment::whereNotNull('reversed_at')->count());
    }

    public function test_a_reversal_finds_the_payment_whose_answer_was_lost(): void
    {
        $this->deliver(self::PAYMENTS, self::KEY, $this->payment())->assertCreated();

        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(['payment_consecutive' => null]))->assertOk()->assertJsonPath('payment_consecutive', 1);

        $this->assertNotNull(AgreementPayment::sole()->reversed_at);
    }

    public function test_a_reversal_finds_the_payment_an_older_release_recorded(): void
    {
        $this->postJson(self::OFFICE.self::PAYMENTS, ['agreement_consecutive' => 1, 'installments' => [['number' => 1, 'amount' => 600]]])->assertCreated();

        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())->assertOk()->assertJsonPath('reversed', true);

        $this->assertNotNull(AgreementPayment::sole()->reversed_at);
    }

    public function test_a_reversal_that_comes_first_blocks_its_payment(): void
    {
        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(['payment_consecutive' => null])), 'agreement_payment_reversal', 'nothing_to_reverse');
        $this->assertAnswers($this->deliver(self::PAYMENTS, self::KEY, $this->payment()), 'agreement_payment', 'booking_reversed');

        $this->assertSame(0, AgreementPayment::count());
    }

    public function test_an_older_release_pays_an_installment_once(): void
    {
        $pay = fn (float $amount) => $this->postJson(self::OFFICE.self::PAYMENTS, ['agreement_consecutive' => 1, 'installments' => [['number' => 1, 'amount' => $amount]]]);

        $pay(601)->assertUnprocessable()->assertJsonPath('code', 'data.amount_mismatch');
        $pay(599.25)->assertCreated()->assertJsonPath('consecutive', 1)->assertJsonCount(1, 'installments');
        $pay(600)->assertConflict()->assertJsonPath('code', 'data.installment_not_open');

        $this->agreement->fresh()->annul();
        $pay(600)->assertConflict()->assertJsonPath('code', 'data.document_annulled');
        $this->assertSame(1, AgreementPayment::count());
    }

    /**
     * Another payment completes the installment once the reversal has read its
     * own, before it locks the agreement.
     */
    public function test_a_reversal_opens_an_installment_another_process_completes_meanwhile(): void
    {
        $this->deliver(self::PAYMENTS, self::KEY, $this->payment(['installments' => [['number' => 1, 'amount' => '200']]]))->assertCreated();
        $this->meanwhile($this->reads('property_tax_agreement_payments'), function (): void {
            DB::table('property_tax_agreement_installments')->update(['paid_at' => now()]);
            DB::table('property_tax_agreements')->update(['paid_at' => now()]);
        });

        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())->assertOk()->assertJsonPath('reversed', true);

        $this->assertFalse($this->hadToWait);
        $this->assertNull($this->agreement->installments()->where('number', 1)->value('paid_at'));
        $this->assertNull($this->agreement->fresh()->paid_at);
    }

    public function test_nothing_changes_the_agreement_while_its_payment_is_applied(): void
    {
        $this->meanwhile($this->reads('property_tax_agreements'), fn () => DB::table('property_tax_agreements')->update(['annulled_at' => now()]));

        $this->deliver(self::PAYMENTS, self::KEY, $this->payment())->assertCreated();

        $this->assertTrue($this->hadToWait);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function payment(array $changes = []): array
    {
        return ['agreement_consecutive' => 1, 'installments' => [['number' => 1, 'amount' => '600']], 'collected_on' => '2026-12-29', 'receipt_number' => 61, 'ip' => '192.0.2.20', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function reversal(array $changes = []): array
    {
        return ['payment_key' => self::KEY, 'payment_consecutive' => 1, 'reversed_on' => '2026-12-30', ...$changes];
    }
}
