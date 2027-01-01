<?php

namespace Tests\Bridge;

use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Support\LocalDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Bridge\Support\MakesDocuments;

/**
 * What the cash desk of Financiero collects and annuls, as AMS ends with it.
 */
#[Group('bridge')]
class CashDeskFlowsTest extends BridgeTestCase
{
    use MakesDocuments;

    /**
     * @param  callable(self): (Invoice|AuthorizedInvoice)  $issue
     */
    #[DataProvider('invoices')]
    public function test_an_invoice_is_collected_annulled_and_collected_again(callable $issue): void
    {
        $invoice = $issue($this);
        $this->work();

        $first = $this->collect($invoice);
        $this->assertSame('aviso a AMS enviado', $first['notice']);
        $this->assertPaid($invoice, [$first['receipt']]);

        $this->assertSame('aviso a AMS enviado', $this->financiero->annul($first['receipt']));
        $this->assertPaid($invoice, []);

        $second = $this->collect($invoice);
        $this->assertArrayNotHasKey('refused', $second, $second['refused'] ?? '');
        $this->assertPaid($invoice, [$second['receipt']]);
        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{callable(self): (Invoice|AuthorizedInvoice)}>
     */
    public static function invoices(): array
    {
        return [
            'invoice' => [fn (self $test): Invoice => $test->invoice()],
            'authorized invoice' => [fn (self $test): AuthorizedInvoice => $test->authorizedInvoice()],
        ];
    }

    /** The desk asks AMS, so it needs no copy, and an old one decides nothing. */
    public function test_what_was_paid_online_or_annulled_is_not_collected(): void
    {
        $paid = $this->invoice(7);
        $annulled = $this->invoice(8);
        $this->work();
        $this->payOnline($paid);
        $annulled->annul();

        $this->assertSame(['refused' => 'El documento 7 ya está pagado en AMS.'], $this->collect($paid));
        $this->assertSame(['refused' => 'El documento 8 está anulado en AMS.'], $this->collect($annulled));

        $this->work();
        $this->assertBooked([$this->pesos($paid->amount)]);
        $this->assertSame(['P', 'N'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    #[DataProvider('cuts')]
    public function test_a_receipt_whose_notice_is_lost_reaches_ams_later_and_once(string $cut): void
    {
        $invoice = $this->invoice();
        $this->work();
        $this->toAms->{$cut}('/payment-receipts');

        $receipt = $this->collect($invoice);
        $this->assertSame('aviso a AMS pendiente', $receipt['notice']);
        $this->assertPaid($invoice, $cut === 'loseNextAnswerFrom' ? [$receipt['receipt']] : []);

        $this->deliverWhatIsOwed();
        $this->assertPaid($invoice, [$receipt['receipt']]);
        $this->assertSame(['P'], array_column($this->copies(), 'estado'));
        $this->assertEverythingIsTold();
    }

    #[DataProvider('cuts')]
    public function test_an_annulment_whose_notice_is_lost_reaches_ams_later_and_once(string $cut): void
    {
        $invoice = $this->invoice();
        $this->work();
        $receipt = $this->collect($invoice)['receipt'];
        $this->toAms->{$cut}('/payment-receipt-reversals');

        $this->assertSame('aviso a AMS pendiente', $this->financiero->annul($receipt));
        $this->deliverWhatIsOwed();

        $this->assertPaid($invoice, []);
        $this->assertSame(['S'], array_column($this->copies(), 'estado'));
        $this->assertBooked([]);
        $this->assertEverythingIsTold();
    }

    /** Annulled in AMS while its receipt was on its way: the receipt is taken, and once it is annulled nothing is owed. */
    public function test_annulling_the_receipt_of_an_annulled_invoice_leaves_it_annulled(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $this->toAms->loseNextCallTo('/payment-receipts');
        $receipt = $this->collect($invoice)['receipt'];
        $invoice->refresh()->annul();
        $annulledAt = $invoice->annulled_at->toDateTimeString();
        $this->work();
        $this->assertSame(['P'], array_column($this->copies(), 'estado'), 'The desk did collect it.');

        $this->deliverWhatIsOwed();
        $this->assertPaid($invoice, [$receipt]);
        $this->assertFalse($invoice->fresh()->isAnnulled());

        $this->financiero->annul($receipt);
        $this->deliverWhatIsOwed();

        $this->assertPaid($invoice, []);
        $this->assertSame($annulledAt, $invoice->fresh()->annulled_at?->toDateTimeString());
        $this->assertSame(['N'], array_column($this->copies(), 'estado'));
        $this->assertBooked([]);
        $this->assertEverythingIsTold();
    }

    /** Both notices are late, and the document is collected again meanwhile. */
    public function test_late_notices_leave_the_last_receipt_standing(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $this->toAms->loseNextCallTo('/payment-receipts');
        $first = $this->collect($invoice)['receipt'];
        $this->toAms->loseNextCallTo('/payment-receipts');
        $this->financiero->annul($first);

        $second = $this->collect($invoice);
        $this->assertArrayNotHasKey('refused', $second, $second['refused'] ?? '');
        $this->deliverWhatIsOwed();

        $this->assertPaid($invoice, [$second['receipt']]);
        $this->assertBooked([$this->pesos($invoice->amount)]);
        $this->assertEverythingIsTold();
    }

    /** AMS cannot be asked what is owed, so nothing is collected. */
    public function test_nothing_is_collected_when_ams_does_not_answer(): void
    {
        $invoice = $this->invoice();
        $this->work();
        $this->toAms->loseNextCallTo('/documents/');

        $this->assertSame(['refused' => 'AMS no responde. No se puede confirmar la deuda; intente de nuevo.'], $this->collect($invoice));
        $this->assertPaid($invoice, []);
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cuts(): array
    {
        return ['the call' => ['loseNextCallTo'], 'the answer' => ['loseNextAnswerFrom']];
    }

    /**
     * @return array{receipt: int, notice: string}|array{refused: string}
     */
    private function collect(Invoice|AuthorizedInvoice $invoice): array
    {
        return $this->financiero->collect($invoice->consecutive, LocalDate::today());
    }

    /**
     * That these are the receipts of the invoice that stand in AMS, by their
     * number in Financiero.
     *
     * @param  list<int>  $receipts
     */
    private function assertPaid(Invoice|AuthorizedInvoice $invoice, array $receipts): void
    {
        $this->assertSame($receipts, PaymentReceipt::query()->whereMorphedTo('payable', $invoice)->whereNull('reversed_at')->pluck('financiero_receipt_number')->all());
        $this->assertSame($receipts !== [], $invoice->refresh()->paid_at !== null);
        $this->work();
    }
}
