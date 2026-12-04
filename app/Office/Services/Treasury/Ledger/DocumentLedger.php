<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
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
     * @return Transaction|null the payment, or null when the payable is not a document the ledger knows
     */
    public function recordPayment(Model $source, mixed $payable, Money $amount, ?CarbonInterface $paidOn = null, ?string $createdBy = null): ?Transaction
    {
        if ($payable instanceof IcaPayment) {
            return $this->recordIcaPayment($source, $payable, $amount, $paidOn, $createdBy);
        }

        if (! ($payable instanceof Invoice || $payable instanceof AuthorizedInvoice)) {
            return null;
        }

        $property = $payable->property ?? Property::query()->withTrashed()->find($payable->property_id);
        $years = array_map('intval', $payable->years ?: [now()->year]);
        $account = $property === null
            ? $this->accounts->forIdentification(TaxpayerAccountResolver::UNKNOWN_OWNER_PREFIX.class_basename($payable).'-'.$payable->consecutive, TaxType::PROPERTY_TAX)
            : $this->accounts->forProperty($property, max($years));

        $entries = $this->assessmentEntries->forAssessments(
            $payable->assessments()->with(['details', 'record'])->get(),
            $payable->administrative_charge,
            $payable->amount,
        );
        $label = class_basename($payable)." Nro. {$payable->consecutive}";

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
     */
    public function reversePayment(Model $source): void
    {
        $this->ledger->reverseLatest($source, TransactionKind::PAYMENT);
        $this->ledger->reverseLatest($source, TransactionKind::CHARGE);
    }

    /**
     * @param  iterable<Assessment>  $assessments  the years the document settles
     */
    public function recordSettlement(Forgiveness|Exemption $document, Property $property, iterable $assessments): Transaction
    {
        $assessments = collect($assessments)->each->loadMissing(['details', 'record']);
        $account = $this->accounts->forProperty($property, (int) ($assessments->max('fiscal_year') ?? now()->year));
        $entries = $this->assessmentEntries->forAssessments($assessments, target: $document->amount);
        $label = ($document instanceof Forgiveness ? 'Prescripción' : 'Exoneración/Exento')." Nro. {$document->consecutive}";

        $this->ledger->charge($account, $document, $entries, createdBy: $document->created_by, notes: $label);

        return $this->ledger->settle($account, $document, $entries, createdBy: $document->created_by, notes: $label);
    }

    public function reverseSettlement(Forgiveness|Exemption $document): void
    {
        $this->ledger->reverseLatest($document, TransactionKind::SETTLEMENT);
        $this->ledger->reverseLatest($document, TransactionKind::CHARGE);
    }
}
