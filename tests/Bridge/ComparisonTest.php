<?php

namespace Tests\Bridge;

use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroDifferences;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\MakesDocuments;

/**
 * What the nightly comparison finds when the two sides were moved apart, and
 * that its repairs bring them together again. That it finds nothing when they
 * were not is checked at the end of every other flow.
 */
#[Group('bridge')]
class ComparisonTest extends BridgeTestCase
{
    use MakesDocuments;

    /**
     * @param  callable(self): Model  $book
     */
    #[DataProvider('bookings')]
    public function test_what_financiero_lost_is_booked_again_once_approved(callable $book): void
    {
        $document = $book($this);
        $this->work();
        $books = $this->balances();
        $this->forgetBookings();
        $this->assertSame([], $this->balances());

        $difference = $this->soleDifference('booking_missing', $document);
        $this->approve($difference);

        $this->assertSame($books, $this->balances());
        $this->assertSame([FinancieroDifferenceStatus::REPAIRED, $this->user->id], [$difference->refresh()->status, $difference->resolved_by]);
        $this->assertEverythingIsTold();
    }

    /**
     * @param  callable(self): Model  $book
     */
    #[DataProvider('bookings')]
    public function test_what_staff_annulled_in_financiero_is_booked_again_in_its_next_cycle(callable $book): void
    {
        $document = $book($this);
        $this->work();
        $books = $this->balances();
        $this->financiero->books->exec("UPDATE comprobante_cab SET estado = '0'");
        $this->financiero->books->exec("UPDATE tesoreciboscaja SET estado = 'N'");
        $this->assertSame([], $this->balances());

        $difference = $this->soleDifference('booking_reversed_only_there', $document);
        $this->approve($difference);

        $this->assertSame($books, $this->balances());
        $this->assertSame(1, $difference->refresh()->posting->booking_cycle);
        $this->assertEverythingIsTold();
    }

    /**
     * @param  callable(self): Model  $book
     * @param  callable(Model): mixed  $undo
     */
    #[DataProvider('undoings')]
    public function test_what_still_counts_after_it_was_undone_is_undone_again_once_approved(callable $book, callable $undo): void
    {
        $document = $book($this);
        $this->work();
        $undo($document);
        $this->work();
        $this->assertSame([], $this->balances());

        foreach ($this->registries() as $table) {
            $this->financiero->books->exec("UPDATE {$table} SET ".($table === 'ams_registro_contable' ? 'reversado_en' : 'reversed_at').' = NULL');
        }

        $this->financiero->books->exec("UPDATE comprobante_cab SET estado = '1'");
        $this->financiero->books->exec("UPDATE tesoreciboscaja SET estado = 'S'");
        $this->assertNotSame([], $this->balances());

        $this->approve($this->soleDifference('booking_active_after_reversal', $document));

        $this->assertSame([], $this->balances());
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{callable(self): Model}>
     */
    public static function bookings(): array
    {
        return array_map(fn (array $case): array => [$case[0]], self::undoings());
    }

    /**
     * @return array<string, array{callable(self): Model, callable(Model): mixed}>
     */
    public static function undoings(): array
    {
        return [
            'electronic payment' => [
                fn (self $test): Model => $test->payOnline($test->invoice()),
                fn (ElectronicPayment $payment) => $payment->updateStatus(TransactionStatus::CANCELLED),
            ],
            'agreement payment' => [fn (self $test): Model => $test->payAgreement(), fn (AgreementPayment $payment) => $payment->reverse()],
            'forgiveness' => [fn (self $test): Model => $test->forgiveness(), fn (Model $document) => app(PropertyTaxSettlementDocumentService::class)->annul($document)],
        ];
    }

    public function test_a_booking_whose_amount_was_changed_is_only_told(): void
    {
        $payment = $this->payOnline($this->invoice());
        $this->work();
        $this->financiero->books->exec("UPDATE comprobante_det SET valdebito = valdebito + 1000 WHERE cuenta = '111005'");

        $difference = $this->soleDifference('debit_not_receipt', $payment);

        $this->expectException(DomainException::class);
        $this->approve($difference);
    }

    /** What is in a closed period would only fail later. */
    public function test_a_repair_in_a_closed_period_is_not_approved(): void
    {
        $payment = $this->payOnline($this->invoice());
        $this->work();
        $this->forgetBookings();
        $difference = $this->soleDifference('booking_missing', $payment);
        $this->financiero->books->exec("UPDATE dominios SET valor_final = '2099-01-01' WHERE nombre_dominio = 'PERMISO_MODIFICA_DOC'");

        try {
            $this->approve($difference);
            $this->fail('It was approved.');
        } catch (DomainException $e) {
            $this->assertStringStartsWith('Financiero no la contabilizaría:', $e->getMessage());
        }

        $this->assertSame([FinancieroDifferenceStatus::OPEN, null], [$difference->refresh()->status, $difference->posting_id]);
        $this->assertSame([], $this->balances());
    }

    public function test_a_wrong_or_lost_copy_is_sent_again_by_itself(): void
    {
        $wrongState = $this->invoice(7);
        $wrongAmount = $this->invoice(8);
        $lost = $this->invoice(9);
        $this->work();
        $copies = $this->copies();
        $this->financiero->books->exec("UPDATE tesoliquidapredial SET estado = 'N' WHERE idpredial = {$wrongState->consecutive}");
        $this->financiero->books->exec("UPDATE tesoliquidapredial SET totaliquida = totaliquida + 1 WHERE idpredial = {$wrongAmount->consecutive}");
        $this->financiero->books->exec("DELETE FROM tesoliquidapredial WHERE idpredial = {$lost->consecutive}");

        $this->assertSame([], $this->compareTomorrow());

        $this->assertSame($copies, $this->copies());
        $this->assertSame(
            ['invoice_state', 'invoice_amount', 'invoice_missing'],
            FinancieroDifference::query()->where('status', FinancieroDifferenceStatus::REPAIRED)->orderBy('document_number')->get()->pluck('kind.value')->all(),
        );
        $this->assertEverythingIsTold();
    }

    public function test_the_copy_of_an_invoice_ams_never_had_is_told(): void
    {
        $this->invoice();
        $this->work();
        $this->financiero->books->exec("UPDATE tesoliquidapredial SET idpredial = '12'");

        $this->assertSame([['invoice_only_in_financiero', 'invoice 12']], $this->compareTomorrow());
        $this->assertSame(['7', '12'], array_column($this->financiero->rows('SELECT idpredial FROM tesoliquidapredial ORDER BY idpredial'), 'idpredial'));
    }

    /**
     * AMS annuls an invoice the cash desk had collected and was still to tell,
     * and the receipt is annulled there too, before AMS has heard of it. The
     * receipt and its annulment arrive together, and the invoice ends annulled
     * in both.
     */
    public function test_an_invoice_annulled_while_its_receipt_was_on_its_way_ends_the_same_on_both_sides(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $this->toAms->loseNextCallTo('/payment-receipts');
        $receipt = $this->financiero->collect($invoice->consecutive, LocalDate::today())['receipt'];
        $invoice->annul();
        $this->work();
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));

        $this->financiero->annul($receipt);
        $this->deliverWhatIsOwed();

        $this->assertTrue($invoice->refresh()->isAnnulled());
        $this->assertNull($invoice->paid_at);
        $this->assertSame(['N'], array_column($this->copies(), 'estado'));
        $this->assertBooked([]);
        $this->assertEverythingIsTold();
    }

    public function test_an_invoice_paid_online_and_at_the_desk_is_told_as_paid_twice(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $this->toAms->loseNextCallTo('/payment-receipts');
        $receipt = $this->financiero->collect($invoice->consecutive, LocalDate::today())['receipt'];
        $this->payOnline($invoice);
        $this->work();
        $this->deliverWhatIsOwed();

        $this->assertSame([['double_payment', "payment_receipt {$receipt}"]], $this->compareTomorrow());
    }

    public function test_a_receipt_lost_in_financiero_is_told_and_its_invoice_stays_as_it_is(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $receipt = $this->financiero->collect($invoice->consecutive, LocalDate::today())['receipt'];
        $this->work();
        $this->financiero->books->exec("UPDATE tesoreciboscaja SET estado = 'N'");
        $this->financiero->books->exec("UPDATE tesoliquidapredial SET estado = 'S'");

        $this->assertSame([['payment_without_receipt', "payment_receipt {$receipt}"]], $this->compareTomorrow());
        $this->assertSame(['S'], array_column($this->copies(), 'estado'));
    }

    public function test_a_paid_agreement_whose_years_were_not_all_collected_is_told(): void
    {
        $agreement = $this->agreement([40, 60]);

        foreach ($agreement->installments()->orderBy('number')->get() as $installment) {
            AgreementPayment::record($agreement->refresh(), [$installment->id => MoneyFactory::toDecimalString($installment->amount)], officeUserId: $this->user->id);
        }

        $this->work();
        $this->assertSame(0, $this->bridgeBalance());
        $this->financiero->books->exec('UPDATE tesoreciboscaja SET valor = valor - 5000 WHERE id_recibos = (SELECT MIN(id_recibos) FROM (SELECT id_recibos FROM tesoreciboscaja) r)');

        $this->assertSame([['agreement_bridge_not_zero', "agreement {$agreement->consecutive}"]], $this->compareTomorrow());
    }

    private function payAgreement(): AgreementPayment
    {
        $agreement = $this->agreement([40, 60]);
        $first = $agreement->installments()->orderBy('number')->first();

        return AgreementPayment::record($agreement, [$first->id => MoneyFactory::toDecimalString($first->amount)], officeUserId: $this->user->id);
    }

    /**
     * The registry of Financiero and the ones before it, which are made when first used.
     *
     * @return list<string>
     */
    private function registries(): array
    {
        return array_merge(...array_map(array_values(...), $this->financiero->rows("SHOW TABLES WHERE Tables_in_{$this->financiero->database} REGEXP '^ams_(registro_contable|.*_vouchers)$'")));
    }

    /**
     * As after restoring Financiero from a backup of before they were made.
     */
    private function forgetBookings(): void
    {
        foreach ([...$this->registries(), 'tesoreciboscaja', 'comprobante_det', 'comprobante_cab'] as $table) {
            $this->financiero->books->exec("DELETE FROM {$table}");
        }
    }

    private function soleDifference(string $kind, Model $document): FinancieroDifference
    {
        $number = $document instanceof ElectronicPayment ? $document->id : $document->getAttribute('consecutive');
        $this->assertSame([[$kind, "{$document->getMorphClass()} {$number}"]], $this->compareTomorrow());

        return FinancieroDifference::query()->where('status', FinancieroDifferenceStatus::OPEN)->sole();
    }

    private function approve(FinancieroDifference $difference): void
    {
        app(FinancieroDifferences::class)->approve($difference, $this->user);
        $this->assertSame(FinancieroPostingStatus::PENDING, $difference->refresh()->posting->status);
        $this->work();
    }
}
