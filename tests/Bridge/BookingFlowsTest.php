<?php

namespace Tests\Bridge;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use App\Office\Support\Money\MoneyFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\MakesDocuments;

/**
 * What AMS books, undoes and books again, as it ends in Financiero's books.
 */
#[Group('bridge')]
class BookingFlowsTest extends BridgeTestCase
{
    use MakesDocuments;

    public function test_an_online_payment_is_booked_undone_and_booked_again(): void
    {
        $invoice = $this->invoice(charge: MoneyFactory::fromDecimalString('12000'));
        $this->work();
        $this->assertSame([['estado' => 'S', 'totaliquida' => $this->pesos($invoice->amount)]], $this->copies());

        $payment = $this->payOnline($invoice);
        $this->work();
        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));

        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->work();
        $this->assertBooked([]);
        $this->assertSame(['S'], array_column($this->copies(), 'estado'));

        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->work();
        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    public function test_an_agreement_is_paid_undone_and_paid_again(): void
    {
        $agreement = $this->agreement([30, 30, 40]);
        $installments = $agreement->installments()->orderBy('number')->get();
        $pay = fn (int $index): AgreementPayment => AgreementPayment::record($agreement->refresh(), [$installments[$index]->id => MoneyFactory::toDecimalString($installments[$index]->amount)], officeUserId: $this->user->id);

        $pay(0);
        $pay(1);
        $last = $pay(2);
        $this->work();
        $this->assertSame(0, $this->bridgeBalance());

        $last->reverse();
        $this->work();
        $this->assertNotSame(0, $this->bridgeBalance());

        $pay(2);
        $this->work();
        $this->assertSame(0, $this->bridgeBalance());

        $agreement->refresh()->annul();
        $this->work();
        $this->assertSame([], $this->balances());
        $this->assertEverythingIsTold();
    }

    /**
     * @param  callable(self): (Forgiveness|Exemption)  $settle
     */
    #[DataProvider('settlements')]
    public function test_a_settlement_is_booked_annulled_and_restored(callable $settle): void
    {
        $document = $settle($this);
        $service = app(PropertyTaxSettlementDocumentService::class);
        $this->work();
        $booked = $this->balances();
        $this->assertNotSame([], $booked);

        $service->annul($document);
        $this->work();
        $this->assertSame([], $this->balances());

        $service->restore($document->refresh());
        $this->work();
        $this->assertSame($booked, $this->balances());
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{callable(self): (Forgiveness|Exemption)}>
     */
    public static function settlements(): array
    {
        return [
            'forgiveness' => [fn (self $test): Forgiveness => $test->forgiveness()],
            'exoneration' => [fn (self $test): Exemption => $test->exemption(ExemptionKind::EXONERATION)],
            'exemption' => [fn (self $test): Exemption => $test->exemption(ExemptionKind::EXEMPTION)],
        ];
    }

    public function test_what_falls_in_a_closed_period_waits_for_staff_and_is_booked_once_it_opens(): void
    {
        $invoice = $this->invoice();
        $this->payOnline($invoice);
        $this->financiero->books->exec("UPDATE dominios SET valor_final = '2099-01-01' WHERE nombre_dominio = 'PERMISO_MODIFICA_DOC'");
        $this->work();

        $posting = FinancieroPosting::query()->where('type', 'electronic_payment_voucher')->sole();
        $this->assertSame([FinancieroPostingStatus::FAILED, 'data.period_closed'], [$posting->status, $posting->error_code]);
        $this->assertBooked([]);

        $this->financiero->books->exec("UPDATE dominios SET valor_final = '2020-01-01' WHERE nombre_dominio = 'PERMISO_MODIFICA_DOC'");
        $this->post(route('office.treasury.financiero_postings.retry', $posting))->assertRedirect();
        $this->work();

        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertEverythingIsTold();
    }

    /** Whatever the cents of the assessments, both sides say the same pesos. */
    public function test_many_made_up_documents_are_booked_to_the_peso(): void
    {
        $amounts = [];

        foreach (range(1, 25) as $consecutive) {
            $invoice = $consecutive % 2 === 0
                ? $this->invoice($consecutive, $this->randomCharge())
                : $this->authorizedInvoice($consecutive, $this->randomCharge());
            $this->payOnline($invoice);
            $amounts[] = $this->pesos($invoice->amount);
        }

        $this->work();

        $this->assertBooked($amounts);
        $this->assertEverythingIsTold();
    }
}
