<?php

namespace Tests\Bridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\MakesDocuments;

/**
 * The connection is cut while AMS tells Financiero something, before it
 * arrives or after it was done: the books end as if nothing had happened.
 */
#[Group('bridge')]
class LostAnswersTest extends BridgeTestCase
{
    use MakesDocuments;

    /**
     * @param  callable(self): Model  $book
     */
    #[DataProvider('bookings')]
    public function test_a_booking_and_its_reversal_go_through_once(string $endpoint, callable $book, string $cut): void
    {
        $this->toFinanciero->{$cut}($endpoint);
        $document = $book($this);
        $this->work();
        $this->assertSame($cut === 'loseNextAnswerFrom', $this->balances() !== []);

        $this->travel(1)->minutes();
        $this->work();
        $booked = $this->balances();
        $this->assertSame(0, array_sum($booked));
        $this->assertNotSame([], $booked);
        $this->assertSame([['1']], array_map(array_values(...), $this->financiero->rows('SELECT COUNT(*) FROM ams_registro_contable')));

        $this->toFinanciero->{$cut}("{$endpoint}-reversal");
        $this->undo($document);
        $this->work();
        $this->assertSame($cut === 'loseNextAnswerFrom' ? [] : $booked, $this->balances());

        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame([], $this->balances());
        $this->assertEverythingIsTold();
    }

    /**
     * @return iterable<string, array{string, callable(self): Model, string}>
     */
    public static function bookings(): iterable
    {
        $bookings = [
            'online payment' => ['/electronic-payment-voucher', fn (self $test): ElectronicPayment => $test->payOnline($test->invoice())],
            'agreement payment' => ['/agreement-payment-voucher', fn (self $test): AgreementPayment => $test->payAgreement()],
            'forgiveness' => ['/forgiveness-voucher', fn (self $test): Forgiveness => $test->forgiveness()],
            'exemption' => ['/exemption-voucher', fn (self $test): Exemption => $test->exemption(ExemptionKind::EXEMPTION)],
        ];

        foreach ($bookings as $name => $booking) {
            yield "{$name}, the calls are lost" => [...$booking, 'loseNextCallTo'];
            yield "{$name}, the answers are lost" => [...$booking, 'loseNextAnswerFrom'];
        }
    }

    /**
     * The payment is undone before AMS learns whether it was booked. Its
     * reversal waits until the booking can no longer be on its way.
     */
    #[DataProvider('cuts')]
    public function test_a_payment_undone_while_its_booking_is_in_doubt_leaves_nothing_in_the_books(string $cut): void
    {
        $this->toFinanciero->{$cut}('/electronic-payment-voucher');
        $payment = $this->payOnline($this->invoice());
        $this->work();

        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame(FinancieroPostingStatus::PENDING, FinancieroPosting::query()->where('type', 'electronic_payment_voucher_reversal')->sole()->status);

        $this->travel(16)->minutes();
        $this->work();
        $this->assertSame([], $this->balances());
        $this->assertSame(['S'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    #[DataProvider('cuts')]
    public function test_the_last_state_of_an_invoice_wins(string $cut): void
    {
        $this->toFinanciero->{$cut}('/property-tax-liquidations');
        $invoice = $this->invoice();
        $this->work();
        $invoice->annul();
        $this->work();

        $this->travel(1)->minutes();
        $this->work();
        $this->assertSame(['N'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    /** The worker died and the jobs are gone: what is pending is found again. */
    public function test_what_lost_its_job_is_sent_by_the_sweep(): void
    {
        $invoice = $this->invoice();
        $this->payOnline($invoice);
        $this->app['queue']->connection()->clear('financiero');
        $this->work();
        $this->assertSame([], $this->copies());

        $this->maintain(afterMinutes: 11);

        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    /** An account nobody set up stops the entity until it is. */
    public function test_a_missing_account_pauses_and_what_waited_is_booked_once_it_is_set_up(): void
    {
        $this->financiero->books->exec("UPDATE conceptoscontables_det SET estado = 'N'");
        $paid = $this->invoice(7);
        $this->payOnline($paid);
        $this->work();
        $this->invoice(8);
        $this->work();
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));
        $this->assertBooked([]);

        $this->financiero->books->exec("UPDATE conceptoscontables_det SET estado = 'S'");
        $this->maintain(afterMinutes: 6);

        $this->assertBooked([$this->pesos($paid->amount)]);
        $this->assertSame(['P', 'S'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cuts(): array
    {
        return ['the call' => ['loseNextCallTo'], 'the answer' => ['loseNextAnswerFrom']];
    }

    private function payAgreement(): AgreementPayment
    {
        $agreement = $this->agreement([100]);
        $installment = $agreement->installments()->sole();

        return AgreementPayment::record($agreement, [$installment->id => MoneyFactory::toDecimalString($installment->amount)], officeUserId: $this->user->id);
    }

    private function undo(Model $document): void
    {
        match (true) {
            $document instanceof ElectronicPayment => $document->updateStatus(TransactionStatus::CANCELLED),
            $document instanceof AgreementPayment => $document->reverse(),
            default => app(PropertyTaxSettlementDocumentService::class)->annul($document),
        };
    }
}
