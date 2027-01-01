<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Money\Money;

/**
 * Records in the ledger the payments that settle a whole document (an
 * electronic payment or a cash-desk receipt of an invoice, an ICA
 * installment) and the documents that end debt without a payment
 * (forgiveness, exemption).
 *
 * Each event is charged and paid (or settled) under its own source, so a
 * document paid, unpaid and paid again keeps one pair of transactions per
 * payment, and a reversal negates exactly that pair. What the payment does not
 * cover stays owed; what exceeds the document is a balance in favor.
 */
class DocumentLedger
{
    public function __construct(
        private TreasuryLedger $ledger,
        private AssessmentLedgerEntries $assessmentEntries,
        private TaxpayerAccountResolver $accounts,
    ) {}

    public static function supports(mixed $payable): bool
    {
        return $payable instanceof Invoice || $payable instanceof AuthorizedInvoice || $payable instanceof IcaPayment;
    }

    /**
     * @param  Model  $source  the electronic payment or cash-desk receipt
     * @param  list<array{fiscal_year: int, concept: string, amount: int|float|string}>|null  $allocation  how Financiero split a cash receipt, when it said so
     * @return Transaction|null the payment, or null when the payable is not a document the ledger knows
     */
    public function recordPayment(Model $source, mixed $payable, Money $amount, ?CarbonInterface $paidOn = null, ?string $createdBy = null, ?array $allocation = null): ?Transaction
    {
        if ($payable instanceof IcaPayment) {
            return $this->recordIcaPayment($source, $payable, $amount, $paidOn, $createdBy);
        }

        if (! ($payable instanceof Invoice || $payable instanceof AuthorizedInvoice)) {
            return null;
        }

        $property = $payable->property ?? Property::query()->withTrashed()->find($payable->property_id);
        $years = array_map('intval', $payable->years ?: [LocalDate::at()->year]);
        $account = $property === null
            ? $this->accounts->forIdentification(TaxpayerAccountResolver::UNKNOWN_OWNER_PREFIX.class_basename($payable).'-'.$payable->consecutive, TaxType::PROPERTY_TAX)
            : $this->accounts->forProperty($property, max($years));

        $assessments = $payable->assessments()->with(['details', 'record'])->get();
        $label = class_basename($payable)." Nro. {$payable->consecutive}";

        // The split Financiero booked settles every year of the document, so it is also what the document charged.
        if ($allocation !== null) {
            $entries = $this->assessmentEntries->forAllocation($allocation, $assessments);
            $this->ledger->charge($account, $source, $entries, $paidOn, $createdBy, $label);

            return $this->ledger->payAllocated($account, $source, $entries, $paidOn, $createdBy, $label);
        }

        // In whole pesos, as the document is charged and the payment collected and booked.
        $amount = MoneyFactory::ceilToMajorUnit($amount);
        $entries = $this->entries($payable->setRelation('assessments', $assessments), $payable->amount);
        $charge = $this->ledger->charge($account, $source, $entries, $paidOn, $createdBy, $label);

        return $this->ledger->pay($account, $source, $amount, $this->ledger->outstanding($this->ledger->ofSource($source)->whereKey($charge->id)), $paidOn, $createdBy, $label);
    }

    /**
     * ICA liquidations live in Financiero, which reports no breakdown AMS can
     * trust for one installment, so the installment is one ICA line.
     */
    public function recordIcaPayment(Model $source, IcaPayment $ica, Money $amount, ?CarbonInterface $paidOn = null, ?string $createdBy = null): Transaction
    {
        $account = $this->accounts->forIdentification($ica->taxpayer_identification, TaxType::ICA);
        $label = "Liquidación ICA Nro. {$ica->financiero_liquidation_id}, cuota {$ica->installment} de {$ica->installments}";

        $charge = $this->ledger->charge($account, $source, [new LedgerEntry(LedgerConcept::ICA, $ica->amount, (int) $ica->fiscal_year)], $paidOn, $createdBy, $label);

        return $this->ledger->pay($account, $source, $amount, $this->ledger->outstanding($this->ledger->ofSource($source)->whereKey($charge->id)), $paidOn, $createdBy, $label);
    }

    /**
     * Undoes the payment recorded for the source, and its charge.
     *
     * @return Transaction|null the payment's reversal, or null when the ledger never saw the payment
     */
    public function reversePayment(Model $source, ?CarbonInterface $occurredOn = null, ?string $createdBy = null): ?Transaction
    {
        $reversal = $this->ledger->reverseLatest($source, TransactionKind::PAYMENT, $occurredOn, $createdBy);
        $this->ledger->reverseLatest($source, TransactionKind::CHARGE, $occurredOn, $createdBy);

        return $reversal;
    }

    public function recordSettlement(Forgiveness|Exemption $document, ?CarbonInterface $occurredOn = null): Transaction
    {
        $property = Property::query()->withTrashed()->findOrFail($document->property_id);
        $assessments = $document->assessments()->with(['details', 'record'])->get();
        $account = $this->accounts->forProperty($property, (int) ($assessments->max('fiscal_year') ?? LocalDate::at()->year));
        $entries = $this->entries($document->setRelation('assessments', $assessments), $document->amount);
        $label = ($document instanceof Forgiveness ? 'Prescripción' : 'Exoneración/Exento')." Nro. {$document->consecutive}";

        $this->ledger->charge($account, $document, $entries, $occurredOn, createdBy: $document->created_by, notes: $label);

        return $this->ledger->settle($account, $document, $entries, $occurredOn, createdBy: $document->created_by, notes: $label);
    }

    public function reverseSettlement(Forgiveness|Exemption $document, ?CarbonInterface $occurredOn = null, ?string $createdBy = null): ?Transaction
    {
        $reversal = $this->ledger->reverseLatest($document, TransactionKind::SETTLEMENT, $occurredOn, $createdBy);
        $this->ledger->reverseLatest($document, TransactionKind::CHARGE, $occurredOn, $createdBy);

        return $reversal;
    }

    /**
     * @param  Invoice|AuthorizedInvoice|Forgiveness|Exemption  $document  with its assessments loaded
     * @return list<LedgerEntry> what it charges, positive amounts
     */
    private function entries(Invoice|AuthorizedInvoice|Forgiveness|Exemption $document, Money $total): array
    {
        return $this->assessmentEntries->forYears($document->printedYearAmounts(), $document->assessments, MoneyFactory::ceilToMajorUnit($total));
    }
}
