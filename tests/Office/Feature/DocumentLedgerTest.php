<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PaymentReceipt;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class DocumentLedgerTest extends TenantTestCase
{
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
        PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '800200']);
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);
        $assessment = Assessment::forceCreate(['fiscal_year' => 2024, 'total_value' => 900, 'total' => 1000, 'record_id' => $record->id, 'statute_id' => $statute->id]);
        AssessmentDetail::forceCreate(['type' => 'property', 'value' => 900, 'net_value' => 900, 'interest' => 100, 'total' => 1000, 'assessment_id' => $assessment->id]);

        $this->invoice = Invoice::create(['property_id' => $property->id, 'consecutive' => 1, 'amount' => 1000, 'years' => [2024], 'due_date' => now()->addMonth()]);
        $this->invoice->assessments()->attach($assessment);
    }

    public function test_an_electronic_payment_charges_and_pays_the_invoice_and_posts_the_same_voucher(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $this->assertSame([TransactionKind::CHARGE, TransactionKind::PAYMENT], Transaction::orderBy('consecutive')->pluck('kind')->all());
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
        $this->assertSame('800200', TaxpayerAccount::sole()->taxpayer_identification);
        $this->assertSame(1, $this->voucherRequests());
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/electronic-payment-voucher')
            && $request['electronic_payment_id'] === $payment->id
            && $request['amount'] === '1000');
        $this->assertSame(FinancieroPostingStatus::POSTED, FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole()->status);
    }

    public function test_a_payment_leaving_succeeded_is_reversed_in_the_ledger_and_in_financiero(): void
    {
        $this->financieroSpeaks();
        Http::fake(fn (Request $request) => Http::response(['ok' => true, 'outcome' => str_ends_with($request->url(), '-reversal') ? 'reversed' : 'booked']));
        $payment = $this->payment();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $payment->updateStatus(TransactionStatus::CANCELLED);

        $this->assertSame(2, Transaction::where('kind', TransactionKind::REVERSAL)->count());
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
        $reversal = FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->sole();
        $this->assertSame(FinancieroPostingStatus::POSTED, $reversal->status);
        $this->assertSame(TransactionKind::REVERSAL, $reversal->transaction->kind);
        $this->assertSame(2, $this->voucherRequests());
    }

    public function test_a_cash_desk_receipt_is_recorded_as_booked_by_financiero(): void
    {
        Http::fake();

        $receipt = PaymentReceipt::record($this->invoice, 1000, financieroReceiptNumber: 5512);

        $this->assertSame(0, $this->voucherRequests());
        $posting = FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole();
        $this->assertSame(FinancieroPostingStatus::EXTERNAL, $posting->status);
        $this->assertSame(5512, $posting->financiero_reference['financiero_receipt_number']);
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));

        $receipt->reverse();

        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
        $this->assertSame(2, Transaction::where('kind', TransactionKind::REVERSAL)->count());
    }

    public function test_an_ica_installment_goes_to_the_taxpayers_ica_account(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => 48136])]);
        $ica = IcaPayment::factory()->create(['taxpayer_identification' => '800200', 'financiero_liquidation_id' => 700001, 'amount' => 400000]);
        $payment = ElectronicPayment::create(['status' => 'created', 'provider' => 'ecollect', 'amount' => 400000, 'currency' => 'COP', 'payable_id' => $ica->id, 'payable_type' => (new IcaPayment)->getMorphClass()]);

        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        $account = TaxpayerAccount::where('tax_type', TaxType::ICA)->sole();
        $this->assertSame('800200', $account->taxpayer_identification);
        $this->assertSame('ica', $account->transactions()->where('kind', TransactionKind::CHARGE)->sole()->lines->sole()->concept->value);
        $this->assertSame('0.00', MoneyFactory::toDecimalString($account->balance()));
        $this->assertSame(['ok' => true, 'id_recibos' => 48136], FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER)->sole()->financiero_reference);
    }

    /**
     * Requests to Financiero's voucher endpoints; marking an invoice paid also
     * refreshes its liquidation mirror, which is not a voucher.
     */
    private function voucherRequests(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), 'voucher'))->count();
    }

    private function payment(): ElectronicPayment
    {
        return ElectronicPayment::create(['status' => 'created', 'provider' => 'wompi', 'amount' => 1000, 'currency' => 'COP', 'payable_id' => $this->invoice->id, 'payable_type' => (new Invoice)->getMorphClass()]);
    }
}
