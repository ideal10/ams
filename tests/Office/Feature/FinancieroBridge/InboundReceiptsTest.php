<?php

namespace Tests\Office\Feature\FinancieroBridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Office\Feature\Api\Financiero\Concerns\DeliversBridgeMessages;
use Tests\TenantTestCase;
use Throwable;

/**
 * The cash receipts Financiero collects for an AMS invoice, and their
 * annulments: each message once, whatever order they come in.
 */
class InboundReceiptsTest extends TenantTestCase
{
    use DeliversBridgeMessages;

    private const string RECEIPTS = 'payment-receipts';

    private const string REVERSALS = 'payment-receipt-reversals';

    private const string KEY = 'fin:receipt:501:0';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 15:00:00');
        $this->enableTenantFeatures();
        $this->setUpPrincipal();
        $this->actAsFinanciero(['property-tax:write']);
        Queue::fake();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function prefixes(): array
    {
        return ['office' => [self::OFFICE], 'before the rename' => [self::PRIVATE]];
    }

    #[DataProvider('prefixes')]
    public function test_a_receipt_pays_its_invoice_once(string $prefix): void
    {
        $invoice = $this->makeBilledInvoice();
        $this->assertSame(self::shape(self::example('payment_receipt')['request']), self::shape($this->receipt()));

        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt(), $prefix), 'payment_receipt', 'recorded', ['receipt_consecutive' => 1]);
        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt(), $prefix), 'payment_receipt', 'replayed', ['receipt_consecutive' => 1]);

        $receipt = PaymentReceipt::sole();
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(['1310.00', 501, '192.0.2.20'], [MoneyFactory::toDecimalString($receipt->amount), $receipt->financiero_receipt_number, $receipt->ip]);

        $posting = $this->posting(self::KEY);
        $this->assertSame(
            ['in', 'payment_receipt', FinancieroPostingStatus::EXTERNAL, 'payment_receipt', $receipt->id, 1, null],
            [$posting->direction, $posting->type, $posting->status, $posting->postable_type, $posting->postable_id, $posting->attempts, $posting->error_code],
        );
        $this->assertSame(self::CORRELATION_ID, $posting->correlation_id);
        $this->assertSame(1, $posting->attemptLog()->count());
        $this->assertSame(1, FinancieroPosting::where('direction', 'in')->count());
    }

    public function test_the_ledger_keeps_the_day_it_was_collected_and_its_split(): void
    {
        $this->makeBilledInvoice();

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['collected_on' => '2026-12-28']))->assertCreated();
        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(['reversed_on' => '2026-12-29']))->assertOk();

        $payment = Transaction::where('kind', 'payment')->sole();
        $this->assertSame('2026-12-28', $payment->occurred_on->toDateString());
        $this->assertSame($payment->id, $this->posting(self::KEY)->transaction_id);
        $this->assertSame(['property', 'fire_department', 'fire_department_interest', 'street_lighting'], $payment->lines->map(fn ($line) => $line->concept->value)->all());
        $this->assertSame('2026-12-29', Transaction::where('reverses_transaction_id', $payment->id)->sole()->occurred_on->toDateString());
    }

    public function test_a_key_that_comes_back_with_another_content_is_refused(): void
    {
        $this->makeBilledInvoice();
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();

        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['receipt_number' => 502])), 'payment_receipt', 'idempotency_conflict');
        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY, $this->reversal()), 'payment_receipt_reversal', 'idempotency_conflict');

        $this->assertSame(1, PaymentReceipt::count());
        $this->assertSame([FinancieroPostingStatus::EXTERNAL, 1], [$this->posting(self::KEY)->status, $this->posting(self::KEY)->attempts]);

        // A key belongs to one message, also while that one is refused.
        $this->deliver(self::RECEIPTS, 'fin:receipt:502:0', $this->receipt())->assertConflict()->assertJsonPath('code', 'data.document_paid');
        $this->deliver(self::REVERSALS, 'fin:receipt:502:0', $this->reversal())->assertConflict()->assertJsonPath('code', 'data.idempotency_conflict');
    }

    public function test_one_that_was_refused_is_applied_when_it_comes_back(): void
    {
        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt()), 'payment_receipt', 'document_missing');

        $posting = $this->posting(self::KEY);
        $this->assertSame([FinancieroPostingStatus::FAILED, 'data.document_missing', '7', 1], [$posting->status, $posting->error_code, $posting->document_number, $posting->attempts]);
        $this->assertFalse($posting->isRetryable());

        $this->makeBilledInvoice();
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['ip' => null]))->assertCreated();

        $posting->refresh();
        $this->assertSame([FinancieroPostingStatus::EXTERNAL, null, null, 2], [$posting->status, $posting->error_code, $posting->first_failed_at, $posting->attempts]);
        $this->assertSame(['failed', 'posted'], $posting->attemptLog()->orderBy('id')->pluck('outcome')->all());
        $this->assertNull($posting->payload['ip']);
    }

    public function test_what_fails_in_ams_leaves_nothing_but_the_message(): void
    {
        $invoice = $this->makeBilledInvoice();
        $isBroken = true;
        PaymentReceipt::created(function () use (&$isBroken): void {
            if ($isBroken) {
                throw new RuntimeException('select secret');
            }
        });

        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt()), 'payment_receipt', 'internal');

        $this->assertSame(0, PaymentReceipt::count());
        $this->assertNull($invoice->fresh()->paid_at);
        $posting = $this->posting(self::KEY);
        $this->assertSame([FinancieroPostingStatus::PENDING, 'temporary.internal', 'Error inesperado.'], [$posting->status, $posting->error_code, $posting->last_error]);

        // Only Financiero sends it again: it is neither swept nor taken for a stopped bridge.
        $this->travel(1)->days();
        FinancieroBridgeState::current()->update(['worker_seen_at' => now()]);
        $this->assertFalse($posting->fresh()->isSendable());
        $this->assertFalse(FinancieroPosting::query()->stalled()->whereKey($posting->id)->exists());
        $this->assertFalse(FinancieroBridgeState::current()->isStopped());

        $isBroken = false;
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();
    }

    public function test_one_the_database_gives_up_in_a_deadlock_is_applied_again(): void
    {
        $this->makeBilledInvoice();
        $this->failOnce(new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated()->assertJsonPath('replayed', false);

        $this->assertSame(1, PaymentReceipt::count());
        $this->assertSame(['posted'], $this->posting(self::KEY)->attemptLog()->pluck('outcome')->all());
    }

    public function test_a_failure_does_not_hide_that_another_delivery_went_through_meanwhile(): void
    {
        $this->makeBilledInvoice();
        $this->failOnce(new RuntimeException('broken'));
        $isDue = true;
        Event::listen(function (TransactionRolledBack $event) use (&$isDue): void {
            if ($isDue && $event->connection->transactionLevel() === 0) {
                $isDue = false;
                $this->elsewhere(fn () => $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated()->assertJsonPath('replayed', false));
            }
        });

        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt()), 'payment_receipt', 'replayed', ['receipt_consecutive' => 1]);

        $this->assertFalse($isDue);
        $this->assertSame(1, PaymentReceipt::count());
        $this->assertSame([FinancieroPostingStatus::EXTERNAL, 1], [$this->posting(self::KEY)->status, $this->posting(self::KEY)->attempts]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('invalidReceipts')]
    public function test_a_receipt_that_says_too_little_is_refused(array $changes, string $field): void
    {
        $this->makeBilledInvoice();

        $this->deliver(self::RECEIPTS, self::KEY, [...$this->receipt(), ...$changes])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'data.payload_invalid')
            ->assertJsonValidationErrors($field);

        $this->assertSame(FinancieroPostingStatus::FAILED, $this->posting(self::KEY)->status);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidReceipts(): array
    {
        return [
            'cents' => [['amount' => '1310.00'], 'amount'],
            'a part with cents' => [['allocation' => [['fiscal_year' => 2023, 'concept' => 'property', 'amount' => '1310.00']]], 'allocation.0.amount'],
            'thousandths received' => [['received' => '1310.001'], 'received'],
            'a negative fee' => [['desk_fee' => '-1'], 'desk_fee'],
            'another kind of document' => [['document_type' => 'agreement'], 'document_type'],
            'no day' => [['collected_on' => null], 'collected_on'],
            'no number' => [['receipt_number' => null], 'receipt_number'],
            'an unknown concept' => [['allocation' => [['fiscal_year' => 2023, 'concept' => 'predial', 'amount' => '1310']]], 'allocation.0.concept'],
            'an unknown adjustment' => [['adjustment' => ['kind' => 'other', 'amount' => '1']], 'adjustment.kind'],
        ];
    }

    public function test_a_message_without_its_key_is_refused_and_not_kept(): void
    {
        $this->makeBilledInvoice();

        foreach ([null, 'receipt:501:0', 'fin:'.str_repeat('1', 190)] as $key) {
            $this->deliver(self::RECEIPTS, $key, $this->receipt())->assertUnprocessable()->assertJsonPath('code', 'data.payload_invalid');
        }

        $this->deliver(self::RECEIPTS, self::KEY, [...$this->receipt(), 'amount' => 1310.5])->assertUnprocessable()->assertJsonPath('code', 'data.payload_invalid');
        $this->assertSame(0, FinancieroPosting::where('direction', 'in')->count());
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('sums')]
    public function test_what_was_received_is_the_document_and_the_parts_it_names(array $changes, bool $isAccepted): void
    {
        $invoice = $this->makeBilledInvoice();

        $response = $this->deliver(self::RECEIPTS, self::KEY, [...$this->receipt(), ...$changes]);

        $isAccepted ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonPath('code', 'data.amount_mismatch');
        $this->assertSame($isAccepted, $invoice->fresh()->paid_at !== null);
        $this->assertSame($isAccepted ? ['1310.00'] : [], PaymentReceipt::all()->map(fn (PaymentReceipt $receipt) => MoneyFactory::toDecimalString($receipt->amount))->all());
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function sums(): array
    {
        $part = fn (int $year, string $concept, string $amount): array => ['fiscal_year' => $year, 'concept' => $concept, 'amount' => $amount];

        return [
            'with the fee of Financiero' => [['received' => '6310', 'desk_fee' => '5000'], true],
            'short' => [['received' => '1300', 'adjustment' => ['kind' => 'short', 'amount' => '10']], true],
            'excess' => [['received' => '1320', 'adjustment' => ['kind' => 'excess', 'amount' => '10']], true],
            'fee and short' => [['received' => '6300', 'desk_fee' => '5000', 'adjustment' => ['kind' => 'short', 'amount' => '10']], true],
            'short by cents' => [['received' => '1309.50', 'adjustment' => ['kind' => 'short', 'amount' => '0.50']], true],
            'a fee with cents' => [['received' => '1310.75', 'desk_fee' => '0.75'], true],
            'cents, unexplained' => [['received' => '1310.01'], false],
            'short, unexplained' => [['received' => '1300'], false],
            'excess said to be short' => [['received' => '1320', 'adjustment' => ['kind' => 'short', 'amount' => '10']], false],
            'less than the document' => [['amount' => '1309', 'received' => '1309'], false],
            'one year left out' => [['allocation' => [$part(2023, 'property', '800')]], false],
            'a peso in another concept' => [['allocation' => [$part(2023, 'property', '800'), $part(2024, 'fire_department', '299'), $part(2024, 'fire_department_interest', '61'), $part(2024, 'street_lighting', '150')]], false],
            'a concept in two lines' => [['allocation' => [$part(2023, 'property', '500'), $part(2023, 'property', '300'), $part(2024, 'fire_department', '300'), $part(2024, 'fire_department_interest', '60'), $part(2024, 'street_lighting', '150')]], true],
        ];
    }

    public function test_an_invoice_already_paid_says_by_what(): void
    {
        $invoice = $this->makeBilledInvoice();
        $payment = $this->electronicPayment($invoice);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())
            ->assertConflict()
            ->assertJsonPath('code', 'data.document_paid')
            ->assertJsonPath('paid_by', 'electronic_payment')
            ->assertJsonPath('message', "El documento ya está pagado en línea (wompi {$payment->id}).");

        $this->makeInvoice(consecutive: 8);
        PaymentReceipt::record(Invoice::where('consecutive', 8)->sole(), 1000, financieroReceiptNumber: 400);
        $this->deliver(self::RECEIPTS, 'fin:receipt:502:0', $this->receipt(['consecutive' => 8]))
            ->assertConflict()
            ->assertJsonPath('paid_by', 'payment_receipt')
            ->assertJsonPath('message', 'El documento ya está pagado con el recibo Nro. 1 de AMS (recibo de caja Nro. 400 de Financiero).');

        $this->assertSame(1, PaymentReceipt::count());
    }

    public function test_an_annulled_invoice_takes_only_what_was_collected_while_it_was_in_force(): void
    {
        $invoice = $this->makeBilledInvoice();
        // Still 29 December in Bogota.
        $this->travelTo('2026-12-30 03:00:00');
        $invoice->annul();

        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['collected_on' => '2026-12-30'])), 'payment_receipt', 'document_annulled');
        $this->assertTrue($invoice->fresh()->isAnnulled());

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['collected_on' => '2026-12-29']))->assertCreated();
        $this->assertFalse($invoice->fresh()->isAnnulled());
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    /**
     * However Financiero says it, the reversal leaves the invoice as staff had
     * left it, with the day it was annulled, and sends that to its copy.
     */
    #[DataProvider('reversals')]
    public function test_a_receipt_that_undid_an_annulment_gives_it_back_when_it_is_annulled(string $how): void
    {
        $invoice = $this->makeBilledInvoice();
        $officeUser = OfficeUserFactory::new()->create();
        $this->travelTo('2026-12-30 03:00:00');
        $this->actingAs($officeUser, 'office');
        $invoice->annul();
        $this->app['auth']->forgetGuards();
        $this->travelTo('2026-12-30 15:00:00');
        $this->actAsFinanciero(['property-tax:write']);
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['collected_on' => '2026-12-29']))->assertCreated();
        FinancieroPosting::query()->where('operation', 'sync')->update(['status' => FinancieroPostingStatus::POSTED, 'attempts' => 1]);
        $this->assertSame('P', app(FinancieroPropertyTaxLiquidation::class)->stateFor($invoice->refresh()));

        match ($how) {
            'by its key' => $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())->assertOk()->assertJsonPath('reversed', true),
            'by its number' => $this->deleteJson(self::OFFICE.'payment-receipts/1')->assertOk(),
            'by its invoice' => $this->deleteJson(self::OFFICE.'invoices/7/payment-receipt')->assertOk(),
        };

        $invoice->refresh();
        $this->assertNull($invoice->paid_at);
        $this->assertSame('2026-12-30 03:00:00', $invoice->annulled_at->toDateTimeString());
        $this->assertSame([null, null], $invoice->assessments->map(fn ($assessment) => $assessment->record->paid_at)->all());

        $sync = FinancieroPosting::query()->where('operation', 'sync')->latest('booking_cycle')->firstOrFail();
        $this->assertSame(FinancieroPostingStatus::PENDING, $sync->status);
        $this->assertSame('N', app(FinancieroPropertyTaxLiquidation::class)->stateFor($invoice));

        $trail = Activity::query()->whereMorphedTo('subject', $invoice)->whereNotNull('attribute_changes->attributes->annulled_at')->oldest('id')->get();
        $this->assertCount(2, $trail);
        $this->assertSame($officeUser->id, $trail[0]->causer_id);
        $this->assertSame([true, $officeUser->id], [$trail[1]->getProperty('annulment_resumed'), $trail[1]->getProperty('annulled_by.causer_id')]);
        $this->assertNotSame($officeUser->id, $trail[1]->causer_id);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reversals(): array
    {
        return ['by its key' => ['by its key'], 'an older release, by its number' => ['by its number'], 'an older release, by its invoice' => ['by its invoice']];
    }

    /**
     * It was annulled because another invoice took its years, and that one was paid.
     */
    public function test_the_years_another_invoice_paid_are_not_owed_again(): void
    {
        $invoice = $this->makeBilledInvoice();
        $invoice->annul();
        $other = Invoice::create([...$invoice->only(['property_id', 'amount', 'due_date']), 'consecutive' => 8, 'years' => [2024]]);
        $other->assessments()->attach($invoice->assessments->firstWhere('fiscal_year', 2024));
        PaymentReceipt::record($other, 1310);
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();

        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())->assertOk();

        $this->assertTrue($invoice->fresh()->isAnnulled());
        $paid = $invoice->assessments()->with('record')->get()->mapWithKeys(fn ($assessment): array => [$assessment->fiscal_year => $assessment->record->paid_at !== null])->all();
        $this->assertSame([2023 => false, 2024 => true], $paid);
    }

    #[DataProvider('prefixes')]
    public function test_a_reversal_frees_the_invoice_once(string $prefix): void
    {
        $invoice = $this->makeBilledInvoice();
        $this->assertSame(self::shape(self::example('payment_receipt_reversal')['request']), self::shape($this->reversal()));
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(), $prefix)->assertCreated();

        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(), $prefix), 'payment_receipt_reversal', 'reversed', ['receipt_consecutive' => 1]);
        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal(), $prefix), 'payment_receipt_reversal', 'replayed', ['receipt_consecutive' => 1]);

        $this->assertNotNull(PaymentReceipt::sole()->reversed_at);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame(PaymentReceipt::sole()->id, $this->posting(self::KEY.':reversal')->postable_id);

        // The payment's own message is answered as it was, and does not pay again.
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(), $prefix)->assertCreated()->assertJsonPath('replayed', true);
        $this->assertNull($invoice->fresh()->paid_at);

        $this->deliver(self::RECEIPTS, 'fin:receipt:501:1', $this->receipt(), $prefix)->assertCreated()->assertJsonPath('receipt_consecutive', 2);
    }

    public function test_a_reversal_of_one_undone_in_ams_says_it_already_was(): void
    {
        $this->makeBilledInvoice();
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();
        PaymentReceipt::sole()->reverse();

        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())
            ->assertOk()->assertJsonPath('outcome', 'reversed')->assertJsonPath('already_reversed', true)->assertJsonPath('replayed', false)->assertJsonMissingPath('reversed');
    }

    public function test_a_reversal_that_comes_first_blocks_its_receipt(): void
    {
        $invoice = $this->makeBilledInvoice();

        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal()), 'payment_receipt_reversal', 'nothing_to_reverse');
        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt()), 'payment_receipt', 'booking_reversed');

        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertSame([FinancieroPostingStatus::SKIPPED, FinancieroPostingStatus::EXTERNAL], [$this->posting(self::KEY)->status, $this->posting(self::KEY.':reversal')->status]);
    }

    public function test_a_reversal_calls_off_a_receipt_that_was_refused(): void
    {
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertNotFound();
        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())->assertOk()->assertJsonPath('nothing_to_reverse', true);

        $this->assertSame(FinancieroPostingStatus::SKIPPED, $this->posting(self::KEY)->status);
        $this->makeBilledInvoice();
        $this->assertAnswers($this->deliver(self::RECEIPTS, self::KEY, $this->receipt()), 'payment_receipt', 'booking_reversed');
    }

    /**
     * Receipt 400 was collected and annulled while AMS could not be reached,
     * and 501 then paid the same invoice.
     */
    public function test_a_late_reversal_leaves_another_receipt_of_the_invoice_standing(): void
    {
        $invoice = $this->makeBilledInvoice();
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();

        $this->deliver(self::REVERSALS, 'fin:receipt:400:0:reversal', $this->reversal(['receipt_key' => 'fin:receipt:400:0', 'receipt_number' => 400]))
            ->assertOk()->assertJsonPath('nothing_to_reverse', true);

        $this->assertNull(PaymentReceipt::sole()->reversed_at);
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    /**
     * An older release recorded the receipt that pays the invoice, without its
     * number. AMS refused 501, so that one is not it.
     */
    public function test_the_reversal_of_a_refused_receipt_leaves_the_one_without_a_number_standing(): void
    {
        $invoice = $this->makeBilledInvoice();
        PaymentReceipt::record($invoice, 1310);
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertConflict()->assertJsonPath('code', 'data.document_paid');

        $this->assertAnswers($this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal()), 'payment_receipt_reversal', 'nothing_to_reverse');

        $this->assertNull(PaymentReceipt::sole()->reversed_at);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(FinancieroPostingStatus::SKIPPED, $this->posting(self::KEY)->status);
    }

    public function test_an_invoice_stays_paid_while_another_payment_of_it_stands(): void
    {
        $invoice = $this->makeBilledInvoice();
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();
        $this->electronicPayment($invoice)->forceFill(['status' => TransactionStatus::SUCCEEDED])->saveQuietly();

        $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal())->assertOk()->assertJsonPath('reversed', true);

        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertSame(0, $invoice->assessments()->with('record')->get()->whereNull('record.paid_at')->count());
    }

    /**
     * @param  list<int|null>  $numbers  the standing receipts an older release recorded
     */
    #[DataProvider('unkeyedReceipts')]
    public function test_the_reversal_of_a_receipt_from_an_older_release_finds_it(array $numbers, ?int $reversed, ?string $code): void
    {
        $invoice = $this->makeBilledInvoice();
        array_map(fn (?int $number) => PaymentReceipt::record($invoice, 1310, financieroReceiptNumber: $number), $numbers);

        $response = $this->deliver(self::REVERSALS, self::KEY.':reversal', $this->reversal());

        $code === null ? $response->assertOk() : $this->assertAnswers($response, 'payment_receipt_reversal', $code);
        $this->assertSame($reversed === null ? [] : [$reversed], PaymentReceipt::whereNotNull('reversed_at')->pluck('consecutive')->all());
    }

    /**
     * @return array<string, array{list<int|null>, int|null, string|null}>
     */
    public static function unkeyedReceipts(): array
    {
        return [
            'by its number' => [[400, 501], 2, null],
            'the only one, which has no number' => [[null], 1, null],
            'one of two without a number' => [[null, null], null, 'receipt_ambiguous'],
            'one without a number beside another' => [[null, 400], null, 'receipt_ambiguous'],
            'none of its number' => [[400], null, 'nothing_to_reverse'],
        ];
    }

    public function test_a_reversal_names_the_key_its_own_comes_from(): void
    {
        $this->makeBilledInvoice();
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();

        $this->deliver(self::REVERSALS, 'fin:receipt:400:0:reversal', $this->reversal())->assertUnprocessable()->assertJsonPath('code', 'data.payload_invalid');

        $this->assertNull(PaymentReceipt::sole()->reversed_at);
    }

    public function test_an_authorized_invoice_is_not_taken_for_an_invoice(): void
    {
        $invoice = $this->makeBilledInvoice();

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt(['document_type' => (new AuthorizedInvoice)->getMorphClass()]))->assertNotFound();

        $this->assertNull($invoice->fresh()->paid_at);
    }

    public function test_a_receipt_waits_for_another_payment_of_the_invoice(): void
    {
        $invoice = $this->makeBilledInvoice();

        DB::transaction(function () use ($invoice): void {
            $invoice->forceFill(['paid_at' => now()])->save();
            $this->elsewhere(fn () => $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertStatus(500)->assertJsonPath('retryable', true));
        });

        $this->assertSame(FinancieroPostingStatus::PENDING, $this->posting(self::KEY)->status);
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertConflict()->assertJsonPath('code', 'data.document_paid');
        $this->assertSame(0, PaymentReceipt::count());
    }

    public function test_nothing_changes_the_invoice_while_its_receipt_is_applied(): void
    {
        $this->makeBilledInvoice();
        $this->meanwhile($this->reads('property_tax_invoices'), fn () => DB::table('property_tax_invoices')->update(['annulled_at' => now()]));

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated();

        $this->assertTrue($this->hadToWait);
    }

    public function test_the_same_message_twice_at_once_is_taken_one_after_the_other(): void
    {
        $this->makeBilledInvoice();
        $second = null;
        $readBySecond = 0;
        DB::listen(function (QueryExecuted $query) use (&$readBySecond): void {
            $readBySecond += $query->connectionName === 'worker' && $this->reads('property_tax_invoices')($query) ? 1 : 0;
        });
        $this->meanwhile(
            fn (QueryExecuted $query): bool => in_array(self::KEY.':reversal', $query->bindings, true),
            function () use (&$second): void {
                $second = $this->deliver(self::RECEIPTS, self::KEY, $this->receipt());
            },
        );

        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated()->assertJsonPath('replayed', false);

        $second->assertStatus(500)->assertJsonPath('retryable', true);
        $this->assertSame(0, $readBySecond);
        $this->assertSame(1, PaymentReceipt::count());
        $this->assertSame(FinancieroPostingStatus::EXTERNAL, $this->posting(self::KEY)->status);
        $this->deliver(self::RECEIPTS, self::KEY, $this->receipt())->assertCreated()->assertJsonPath('replayed', true);
    }

    public function test_the_write_ability_is_needed(): void
    {
        $this->actAsFinanciero(['property-tax:read']);

        foreach ([self::RECEIPTS, self::REVERSALS, 'authorized-invoices', 'invoice-annulments', 'agreement-payments', 'agreement-payment-reversals'] as $endpoint) {
            $this->deliver($endpoint, self::KEY, [])->assertForbidden()->assertJsonPath('code', 'config.token_invalid');
        }

        $this->assertSame(0, FinancieroPosting::count());
    }

    /**
     * The first receipt saved fails so, and no later one.
     */
    private function failOnce(Throwable $failure): void
    {
        $isDue = true;
        PaymentReceipt::created(function () use (&$isDue, $failure): void {
            if ($isDue) {
                $isDue = false;

                throw $failure;
            }
        });
    }

    private function electronicPayment(Invoice $invoice): ElectronicPayment
    {
        return ElectronicPayment::create(['status' => 'created', 'provider' => 'wompi', 'amount' => 1310, 'currency' => 'COP', 'payable_id' => $invoice->id, 'payable_type' => $invoice->getMorphClass()]);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed> the receipt of `makeBilledInvoice()`
     */
    private function receipt(array $changes = []): array
    {
        return [
            'document_type' => 'invoice',
            'consecutive' => 7,
            'amount' => '1310',
            'received' => '1310',
            'desk_fee' => '0',
            'adjustment' => null,
            'collected_on' => '2026-12-30',
            'receipt_number' => 501,
            'allocation' => [
                ['fiscal_year' => 2023, 'concept' => 'property', 'amount' => '800'],
                ['fiscal_year' => 2024, 'concept' => 'fire_department', 'amount' => '300'],
                ['fiscal_year' => 2024, 'concept' => 'fire_department_interest', 'amount' => '60'],
                ['fiscal_year' => 2024, 'concept' => 'street_lighting', 'amount' => '150'],
            ],
            'ip' => '192.0.2.20',
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function reversal(array $changes = []): array
    {
        return ['receipt_key' => self::KEY, 'receipt_number' => 501, 'document_type' => 'invoice', 'consecutive' => 7, 'reversed_on' => '2026-12-30', ...$changes];
    }
}
