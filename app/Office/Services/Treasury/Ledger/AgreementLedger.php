<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Money\Money;

/**
 * A payment agreement in the ledger: its frozen debt is charged when it is
 * made, and each abono is split over what is still owed in ET art. 804 order,
 * so AMS knows, per fiscal year and concept, what every abono paid even
 * though Contabilidad only learns the amount.
 *
 * Writes nothing Financiero sees: the abono vouchers keep their payload.
 */
class AgreementLedger
{
    public function __construct(
        private TreasuryLedger $ledger,
        private AssessmentLedgerEntries $assessmentEntries,
        private TaxpayerAccountResolver $accounts,
    ) {}

    /**
     * Charges the agreement's debt, once. Agreements made before the ledger
     * are charged the first time one of their payments is recorded.
     */
    public function charge(Agreement $agreement): Transaction
    {
        $standing = $this->ledger->latestStanding($agreement, TransactionKind::CHARGE);

        if ($standing !== null) {
            return $standing;
        }

        $assessments = $agreement->assessments()->with(['details', 'record'])->orderBy('fiscal_year')->get();

        return $this->ledger->charge(
            $this->accountFor($agreement),
            $agreement,
            $this->assessmentEntries->forAssessments($assessments, target: $agreement->total_amount),
            $agreement->agreed_at,
            notes: "Acuerdo de pago Nro. {$agreement->consecutive}",
        );
    }

    /**
     * Brings an agreement made before the ledger up to date: charges it if it
     * was never charged and replays, oldest first, the abonos the ledger has
     * not seen (a reversed one is reversed right away, which leaves the same
     * result, since only the latest standing abono can be reversed). An
     * annulled agreement ends with its charge reversed. What still waits in the
     * outbox (`LedgerOutbox`) is left to it, in its own order.
     */
    public function sync(Agreement $agreement, ?AgreementPayment $except = null): void
    {
        if (! $this->ledger->ofSource($agreement)->where('kind', TransactionKind::CHARGE)->exists()) {
            $this->charge($agreement);
        }

        $agreement->payments()
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except->getKey()))
            ->orderBy('consecutive')
            ->get()
            ->reject(fn (AgreementPayment $payment): bool => $this->ledger->ofSource($payment)->exists()
                || LedgerEvent::query()->unrecorded()->ofSource($payment)->exists())
            ->each(function (AgreementPayment $payment): void {
                $this->recordPayment($payment);

                if ($payment->reversed_at !== null) {
                    $this->reversePayment($payment);
                }
            });

        if ($agreement->annulled_at !== null && LedgerEvent::query()->unrecorded()->ofSource($agreement)->doesntExist()) {
            $this->annul($agreement);
        }
    }

    public function recordPayment(AgreementPayment $payment): Transaction
    {
        $agreement = $payment->agreement()->withTrashed()->firstOrFail();

        if (! $this->ledger->ofSource($agreement)->where('kind', TransactionKind::CHARGE)->exists()) {
            $this->sync($agreement, except: $payment);
        }

        $charge = $this->charge($agreement);

        return $this->ledger->pay(
            $charge->account,
            $payment,
            $payment->amount,
            $this->outstanding($agreement),
            $payment->paid_on ?? $payment->created_at,
            $payment->office_user_id,
            "Abono Nro. {$payment->consecutive} del acuerdo de pago Nro. {$agreement->consecutive}",
        );
    }

    public function reversePayment(AgreementPayment $payment, ?CarbonInterface $occurredOn = null, ?string $createdBy = null): ?Transaction
    {
        return $this->ledger->reverseLatest($payment, TransactionKind::PAYMENT, $occurredOn, $createdBy);
    }

    /**
     * An annulled agreement no longer holds the debt: its charge is reversed
     * (its payments are reversed one by one before).
     */
    public function annul(Agreement $agreement, ?CarbonInterface $occurredOn = null, ?string $createdBy = null): ?Transaction
    {
        return $this->ledger->reverseLatest($agreement, TransactionKind::CHARGE, $occurredOn, $createdBy);
    }

    /**
     * What the agreement still owes, per fiscal year and concept.
     *
     * @return list<LedgerEntry>
     */
    public function outstanding(Agreement $agreement): array
    {
        return $this->ledger->outstanding($this->transactions($agreement));
    }

    /**
     * Charged, paid and outstanding per fiscal year and concept, in
     * imputation order, for the agreement screen.
     *
     * @return list<array{fiscal_year: int|null, concept: LedgerConcept, charged: Money, paid: Money, outstanding: Money}>
     */
    public function progress(Agreement $agreement): array
    {
        $rows = [];

        $lines = TransactionLine::query()
            ->whereIn('transaction_id', $this->transactions($agreement)->select('id'))
            ->with('transaction:id,kind,source_type')
            ->get();

        $agreementMorph = $agreement->getMorphClass();

        foreach ($lines as $line) {
            $key = ($line->fiscal_year ?? '').'|'.$line->concept->value;
            $rows[$key] ??= [
                'fiscal_year' => $line->fiscal_year,
                'concept' => $line->concept,
                'charged' => MoneyFactory::zero(),
                'paid' => MoneyFactory::zero(),
            ];

            // Lines of the agreement's own transactions (its charge and that charge's reversal) are the debt; the rest are its payments.
            $column = $line->transaction->source_type === $agreementMorph ? 'charged' : 'paid';
            $amount = $column === 'charged' ? $line->amount : $line->amount->negative();
            $rows[$key][$column] = $rows[$key][$column]->add($amount);
        }

        $rows = array_map(fn (array $row): array => [...$row, 'outstanding' => $row['charged']->subtract($row['paid'])], array_values($rows));

        usort($rows, fn (array $a, array $b): int => [$a['fiscal_year'] ?? PHP_INT_MIN, $a['concept']->category()->imputationOrder(), $a['concept']->imputationOrder()]
            <=> [$b['fiscal_year'] ?? PHP_INT_MIN, $b['concept']->category()->imputationOrder(), $b['concept']->imputationOrder()]);

        return $rows;
    }

    /**
     * The agreement's transactions: its own (charge) and its payments'.
     *
     * @return Builder<Transaction>
     */
    private function transactions(Agreement $agreement): Builder
    {
        return Transaction::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->where('source_type', $agreement->getMorphClass())
                ->where('source_id', $agreement->getKey()))
            ->orWhere(fn (Builder $query) => $query
                ->where('source_type', (new AgreementPayment)->getMorphClass())
                ->whereIn('source_id', $agreement->payments()->select('id'))));
    }

    private function accountFor(Agreement $agreement): TaxpayerAccount
    {
        $property = $agreement->property ?? Property::query()->withTrashed()->find($agreement->property_id);
        $year = max($agreement->years ?: [now()->year]);

        return $property === null
            ? $this->accounts->forIdentification(TaxpayerAccountResolver::UNKNOWN_OWNER_PREFIX."agreement-{$agreement->consecutive}", TaxType::PROPERTY_TAX)
            : $this->accounts->forProperty($property, (int) $year);
    }
}
