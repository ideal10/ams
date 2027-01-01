<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class DocumentAnnulmentTest extends TenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    /**
     * @return array<string, array{class-string<Invoice|AuthorizedInvoice>}>
     */
    public static function payableInvoices(): array
    {
        return [
            'invoice' => [Invoice::class],
            'authorized invoice' => [AuthorizedInvoice::class],
        ];
    }

    /**
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    #[DataProvider('payableInvoices')]
    public function test_an_annulled_document_stays_on_record(string $class): void
    {
        $invoice = $this->makeInvoice($class);
        $payment = $this->makePayment($invoice);
        $payment->updateStatus(TransactionStatus::DECLINED);

        $this->assertTrue($invoice->annul());
        $this->assertFalse($invoice->annul(), 'Annulling again changes nothing.');

        $this->assertTrue($class::findOrFail($invoice->id)->isAnnulled());
        $this->assertTrue($payment->fresh()->payable->is($invoice));
        $this->assertNull(InvoiceSeries::findByConsecutive($invoice->consecutive));
        $this->assertTrue(InvoiceSeries::findByConsecutive($invoice->consecutive, withAnnulled: true)->is($invoice));
    }

    /**
     * The screen was opened before the payment arrived: what counts is the
     * row, not the copy in memory.
     *
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    #[DataProvider('payableInvoices')]
    public function test_an_invoice_paid_meanwhile_is_not_annulled(string $class): void
    {
        $invoice = $this->makeInvoice($class);
        $stale = $class::findOrFail($invoice->id);
        PaymentReceipt::record($invoice, 1000);

        try {
            $stale->annul();
            $this->fail('A paid invoice was annulled.');
        } catch (DocumentAnnulmentException $e) {
            $this->assertSame(__('exceptions.office.treasury.property_tax.cannot_annul_paid_invoice'), $e->getMessage());
        }

        $this->assertFalse($invoice->fresh()->isAnnulled());
        $this->assertNotNull($invoice->fresh()->paid_at);
    }

    public function test_a_paid_persuasive_invoice_is_not_annulled(): void
    {
        $invoice = $this->makeInvoice(PersuasiveInvoice::class, ['paid_at' => now()]);

        $this->expectException(DocumentAnnulmentException::class);

        $invoice->annul();
    }

    /**
     * The payer was still at the gateway when the invoice was annulled: the
     * money moved, so the payment is recorded and the annulment undone.
     *
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    #[DataProvider('payableInvoices')]
    public function test_a_payment_confirmed_after_the_annulment_stands(string $class): void
    {
        $invoice = $this->makeInvoice($class);
        $payment = $this->makePayment($invoice);
        DB::table($invoice->getTable())->where('id', $invoice->id)->update(['annulled_at' => now()]);

        ElectronicPayment::findOrFail($payment->id)->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertSame(TransactionStatus::SUCCEEDED, $payment->fresh()->status);
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertFalse($invoice->fresh()->isAnnulled());
    }

    /**
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    #[DataProvider('payableInvoices')]
    public function test_an_online_payment_undone_leaves_annulled_what_was_annulled(string $class): void
    {
        $invoice = $this->makeInvoice($class);
        $payment = $this->makePayment($invoice);
        $annulledAt = now()->subDays(3)->startOfSecond();
        DB::table($invoice->getTable())->where('id', $invoice->id)->update(['annulled_at' => $annulledAt]);

        $payment->updateStatus(TransactionStatus::SUCCEEDED);
        $this->assertEquals([null, $annulledAt], [$invoice->fresh()->annulled_at, $invoice->fresh()->suspended_annulled_at]);
        $payment->updateStatus(TransactionStatus::CANCELLED);

        $invoice->refresh();
        $this->assertNull($invoice->paid_at);
        $this->assertEquals([$annulledAt, null], [$invoice->annulled_at, $invoice->suspended_annulled_at]);
    }

    /**
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    #[DataProvider('payableInvoices')]
    public function test_it_is_annulled_again_only_when_no_payment_of_it_stands(string $class): void
    {
        $invoice = $this->makeInvoice($class);
        $payment = $this->makePayment($invoice);
        DB::table($invoice->getTable())->where('id', $invoice->id)->update(['annulled_at' => now()]);
        $receipt = PaymentReceipt::record($invoice, 100000);
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $receipt->reverse();
        $this->assertNotNull($invoice->fresh()->paid_at);
        $this->assertFalse($invoice->fresh()->isAnnulled());

        $payment->updateStatus(TransactionStatus::CANCELLED);
        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertTrue($invoice->fresh()->isAnnulled());
    }

    public function test_an_invoice_that_was_in_force_when_paid_is_owed_again(): void
    {
        $invoice = $this->makeInvoice(Invoice::class);
        $invoice->annul();
        $invoice->reinstate();

        PaymentReceipt::record($invoice, 100000)->reverse();

        $this->assertNull($invoice->fresh()->paid_at);
        $this->assertFalse($invoice->fresh()->isAnnulled());
    }

    public function test_the_migration_keeps_the_annulment_dates_both_ways(): void
    {
        $invoice = $this->makeInvoice(Invoice::class);
        $invoice->annul();
        $annulledAt = DB::table('property_tax_invoices')->value('annulled_at');
        $migration = require database_path('migrations/tenant/2026_12_31_100000_rename_deleted_at_to_annulled_at_in_property_tax_documents.php');

        try {
            $migration->down();
            $this->assertSame($annulledAt, DB::table('property_tax_invoices')->value('deleted_at'));
        } finally {
            $migration->up();
        }

        $this->assertSame($annulledAt, DB::table('property_tax_invoices')->value('annulled_at'));

        foreach ([Invoice::class, AuthorizedInvoice::class, PersuasiveInvoice::class, ClearanceCertificate::class, Forgiveness::class, Exemption::class] as $class) {
            $columns = Schema::getColumnListing((new $class)->getTable());
            $this->assertContains('annulled_at', $columns);
            $this->assertNotContains('deleted_at', $columns);
        }
    }

    /**
     * @param  class-string<Model>  $class
     * @param  array<string, mixed>  $attributes
     */
    private function makeInvoice(string $class, array $attributes = []): Model
    {
        return $class::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'consecutive' => 1,
            'amount' => Money::COP(100000),
            'years' => [2026],
            'due_date' => now()->addMonth(),
            ...$attributes,
        ]);
    }

    private function makePayment(Model $invoice): ElectronicPayment
    {
        $payment = ElectronicPayment::fromPayable($invoice, [
            'currency' => 'COP',
            'provider' => 'ecollect',
            'status' => TransactionStatus::PROCESSING,
        ]);
        $payment->save();

        return $payment;
    }
}
