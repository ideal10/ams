<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Calculators\Treasury\PropertyTax\LateInterestCalculator;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\Ledger\LedgerCategory;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaTax\Concept;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Money\Money;

/**
 * Numbered payment slips for filed ICA declarations, and their payment.
 *
 * A slip covers what the declaration still owes, or the next installment of
 * it, split in ET art. 804 order, plus the late interest that accrues on its
 * taxes up to the slip's expiry (`InterestMode::DAILY`). Only one slip of a
 * declaration is open at a time: issuing one voids the previous.
 *
 * Paying a slip charges its extra interest, records the payment in the
 * ledger with the slip's split, and queues the Financiero receipt posting.
 * Undoing the payment undoes all three, and the slip may be paid again.
 * The discount declared at filing stands; slips do not work it out again.
 */
class PaymentSlipService
{
    public function __construct(
        private TreasuryLedger $ledger,
        private ImputationAllocator $allocator,
        private IcaFilingService $filings,
        private FinancieroPostingRecorder $postings,
    ) {}

    /**
     * What the declaration, all its versions and their slips leave owed.
     *
     * @return list<LedgerEntry>
     */
    public function outstanding(Declaration $declaration): array
    {
        return $this->ledger->outstanding($this->transactionsOf($declaration));
    }

    public function issue(Declaration $declaration, CarbonInterface $expiresOn, ?string $userId = null): PaymentSlip
    {
        IcaFilingService::assertAvailable();
        $userId ??= auth('office')->id();

        return DB::transaction(function () use ($declaration, $expiresOn, $userId): PaymentSlip {
            $declaration = Declaration::query()->whereKey($declaration->id)->lockForUpdate()->firstOrFail();

            if ($declaration->status !== DeclarationStatus::FILED || $declaration->in_force_key === null) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.not_in_force');
            }

            $open = $this->outstanding($declaration);
            $owed = ImputationAllocator::total($open);

            if (! $owed->isPositive()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.nothing_to_pay');
            }

            $paid = $declaration->paymentSlips()->where('status', PaymentSlipStatus::PAID)->pluck('installment');
            $remainingInstallments = max(1, $declaration->installments - $paid->count());
            // The payment of an earlier installment may have been undone.
            $installment = array_find(range(1, max(1, $declaration->installments)), fn (int $number): bool => ! $paid->contains($number)) ?? $paid->count() + 1;
            $capital = $remainingInstallments === 1
                ? $owed
                : MoneyFactory::ceilToMajorUnit($owed->divide((string) $remainingInstallments, Money::ROUND_UP));

            $capitalEntries = array_values(array_filter(
                $this->allocator->allocate(Money::min($capital, $owed), $open),
                fn (LedgerEntry $entry): bool => $entry->concept !== LedgerConcept::CREDIT_BALANCE,
            ));
            $expiresOn = CarbonImmutable::parse($expiresOn->toDateString());
            $interestEntries = $this->interest($declaration, $capitalEntries, $expiresOn);

            $declaration->paymentSlips()->where('status', PaymentSlipStatus::OPEN)->update(['status' => PaymentSlipStatus::VOIDED, 'voided_at' => now()]);

            $interest = ImputationAllocator::total($interestEntries);

            return $declaration->paymentSlips()->create([
                'number' => $this->nextNumber(),
                'installment' => $declaration->installments > 1 ? $installment : null,
                'status' => PaymentSlipStatus::OPEN,
                'capital' => ImputationAllocator::total($capitalEntries),
                'interest' => $interest,
                'discount' => MoneyFactory::zero(),
                'total' => ImputationAllocator::total($capitalEntries)->add($interest),
                'breakdown' => [
                    ...array_map(fn (LedgerEntry $entry): array => $this->breakdownRow($entry, 'capital'), $capitalEntries),
                    ...array_map(fn (LedgerEntry $entry): array => $this->breakdownRow($entry, 'interest'), $interestEntries),
                ],
                'issued_on' => CarbonImmutable::parse(LocalDate::today()),
                'expires_on' => $expiresOn,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Records a slip's payment. Paying the same slip again with the same
     * reference returns it as it is; any other second payment is refused.
     */
    public function recordPayment(PaymentSlip $slip, Money $amount, CarbonInterface $paidOn, string $reference, ?string $userId = null): PaymentSlip
    {
        IcaFilingService::assertAvailable();

        return DB::transaction(function () use ($slip, $amount, $paidOn, $reference, $userId): PaymentSlip {
            // The declaration first, as whoever voids it or issues another slip does.
            $declaration = Declaration::query()->whereKey($slip->declaration_id)->lockForUpdate()->firstOrFail();
            $slip = PaymentSlip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();

            if ($slip->status === PaymentSlipStatus::PAID && $slip->payment_reference === $reference) {
                return $slip;
            }

            if ($slip->status !== PaymentSlipStatus::OPEN || $paidOn->toDateString() > $slip->expires_on->toDateString()) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.slip_not_open', ['number' => $slip->number]);
            }

            if (! MoneyFactory::ceilToMajorUnit($slip->total)->equals(MoneyFactory::ceilToMajorUnit($amount))) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.slip_amount_mismatch', [
                    'number' => $slip->number,
                    'paid' => MoneyFactory::toWholeUnitDecimalString($amount),
                    'expected' => MoneyFactory::toWholeUnitDecimalString($slip->total),
                ]);
            }

            $account = $this->filings->accountFor($declaration);
            $entries = array_map(fn (array $row): LedgerEntry => new LedgerEntry(
                LedgerConcept::from($row['concept']),
                MoneyFactory::fromDecimalString($row['amount']),
                $row['fiscal_year'],
                conceptCode: $row['concept_code'],
                period: $row['period'],
            ), $slip->breakdown);
            $interest = array_values(array_filter($entries, fn (LedgerEntry $entry, int $index): bool => $slip->breakdown[$index]['kind'] === 'interest', ARRAY_FILTER_USE_BOTH));

            if ($interest !== []) {
                $this->ledger->charge($account, $slip, $interest, $paidOn, $userId, 'Intereses del recibo de industria y comercio n.° '.$slip->number);
            }

            $transaction = $this->ledger->payAllocated($account, $slip, $entries, $paidOn, $userId, 'Pago del recibo de industria y comercio n.° '.$slip->number);

            $slip->update(['status' => PaymentSlipStatus::PAID, 'paid_at' => $paidOn, 'payment_reference' => $reference]);
            $this->postings->queue($slip, FinancieroPostingOperation::VOUCHER, $transaction);

            return $slip;
        });
    }

    /**
     * Undoes a payment staff recorded by mistake: its ledger movements are
     * reversed and its receipt annulled in Financiero. The slip is open again,
     * unless its declaration was replaced or has another slip open, when it is
     * voided. An imported payment or an online one is not undone here: AMS did
     * not book the first, and the gateway has the money of the second.
     */
    public function undoPayment(PaymentSlip $slip, ?string $userId = null): PaymentSlip
    {
        IcaFilingService::assertAvailable();
        $userId ??= auth('office')->id();

        return DB::transaction(function () use ($slip, $userId): PaymentSlip {
            $declaration = Declaration::query()->whereKey($slip->declaration_id)->lockForUpdate()->firstOrFail();
            $slip = PaymentSlip::query()->whereKey($slip->id)->lockForUpdate()->firstOrFail();

            if (! $this->canUndoPayment($slip)) {
                throw new IcaTaxRefused('exceptions.office.ica_tax.slip_payment_not_undoable', ['number' => $slip->number ?? '—']);
            }

            foreach ([TransactionKind::PAYMENT, TransactionKind::CHARGE] as $kind) {
                $this->ledger->reverseLatest($slip, $kind, createdBy: $userId);
            }

            $isOpen = $declaration->in_force_key !== null && $declaration->paymentSlips()->where('status', PaymentSlipStatus::OPEN)->doesntExist();
            $slip->update([
                'status' => $isOpen ? PaymentSlipStatus::OPEN : PaymentSlipStatus::VOIDED,
                'voided_at' => $isOpen ? null : now(),
                'paid_at' => null,
                'payment_reference' => null,
            ]);
            $this->postings->withdraw($slip);

            return $slip;
        });
    }

    /**
     * Whether staff recorded the payment of the slip, and may undo it.
     */
    public function canUndoPayment(PaymentSlip $slip): bool
    {
        return $slip->status === PaymentSlipStatus::PAID
            && $slip->number !== null
            && $slip->legacy_receipt_id === null
            && ElectronicPayment::query()->where('external_reference', EcollectIcaSlipLookup::externalReference($slip))->doesntExist();
    }

    /**
     * The ledger transactions of the declaration's versions and their slips.
     *
     * @return Builder<Transaction>
     */
    private function transactionsOf(Declaration $declaration): Builder
    {
        $versions = Declaration::query()
            ->where('taxpayer_id', $declaration->taxpayer_id)
            ->where('form_type', $declaration->form_type)
            ->where('fiscal_year', $declaration->fiscal_year)
            ->where('period', $declaration->period)
            ->pluck('id');
        $slips = PaymentSlip::query()->whereIn('declaration_id', $versions)->pluck('id');

        return Transaction::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('source_type', (new Declaration)->getMorphClass())->whereIn('source_id', $versions))
            ->orWhere(fn (Builder $query) => $query->where('source_type', (new PaymentSlip)->getMorphClass())->whereIn('source_id', $slips)));
    }

    /**
     * Late interest on the slip's taxes from the later of the due date and
     * the filing date (interest up to filing is already on line 37) to the
     * slip's expiry, under the concept's interest code.
     *
     * @param  list<LedgerEntry>  $capital
     * @return list<LedgerEntry>
     */
    private function interest(Declaration $declaration, array $capital, CarbonInterface $expiresOn): array
    {
        if ($declaration->interest_mode !== InterestMode::DAILY || $declaration->due_on === null) {
            return [];
        }

        $from = CarbonImmutable::parse(max($declaration->due_on->toDateString(), $declaration->filed_on?->toDateString() ?? ''));

        if (! $expiresOn->greaterThan($from)) {
            return [];
        }

        $calculator = LateInterestCalculator::fromDates(LocalDate::startOfDay($from->toDateString()), LocalDate::startOfDay($expiresOn->toDateString()));
        $interestCodes = Concept::query()->pluck('interest_financiero_code', 'financiero_code');
        $entries = [];

        foreach ($capital as $entry) {
            if ($entry->concept->category() !== LedgerCategory::TAX) {
                continue;
            }

            $amount = $calculator->calculate($entry->amount);

            if ($amount->isPositive()) {
                $entries[] = new LedgerEntry(LedgerConcept::ICA_INTEREST, $amount, $entry->fiscalYear, conceptCode: $interestCodes[$entry->conceptCode] ?? null, period: $entry->period);
            }
        }

        return $entries;
    }

    /**
     * @return array{concept: string, concept_code: string|null, fiscal_year: int|null, period: int|null, amount: string, kind: string}
     */
    private function breakdownRow(LedgerEntry $entry, string $kind): array
    {
        return [
            'concept' => $entry->concept->value,
            'concept_code' => $entry->conceptCode,
            'fiscal_year' => $entry->fiscalYear,
            'period' => $entry->period,
            'amount' => MoneyFactory::toDecimalString($entry->amount),
            'kind' => $kind,
        ];
    }

    /**
     * Slip numbers start above every imported declaration number (Financiero's
     * `id_industria`): old barcodes and slips share service code 02, so an
     * old barcode must never name a slip. Locked like the declaration number.
     */
    private function nextNumber(): int
    {
        $imported = (int) Declaration::query()->whereNotNull('legacy_id')->max('number');

        return max($imported, (int) PaymentSlip::query()->lockForUpdate()->max('number')) + 1;
    }
}
