<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Models\Treasury\Ledger\TransactionLine;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Money\Money;

/**
 * The only writer of the treasury ledger.
 *
 * Every method is idempotent: a transaction is keyed by its source, its kind
 * and how many times that source's earlier transaction of the same kind was
 * reversed, so recording the same event twice returns the first transaction,
 * while recording it again after a reversal (a restored settlement, say)
 * writes a new one.
 */
class TreasuryLedger
{
    /** Tries at taking a free `consecutive` before giving up. */
    private const MAX_NUMBERING_ATTEMPTS = 5;

    public function __construct(private ImputationAllocator $allocator) {}

    /**
     * Records what the taxpayer owes (positive lines).
     *
     * @param  list<LedgerEntry>  $entries  positive amounts
     */
    public function charge(TaxpayerAccount $account, Model $source, array $entries, ?CarbonInterface $occurredOn = null, ?string $createdBy = null, ?string $notes = null): Transaction
    {
        return $this->record($account, TransactionKind::CHARGE, $source, $entries, ImputationAllocator::total($entries), $occurredOn, $createdBy, $notes);
    }

    /**
     * Records a payment, split over the open items in ET art. 804 order;
     * whatever exceeds them becomes a balance in favor.
     *
     * @param  list<LedgerEntry>  $openItems  what is owed, positive amounts
     */
    public function pay(TaxpayerAccount $account, Model $source, Money $amount, array $openItems, ?CarbonInterface $occurredOn = null, ?string $createdBy = null, ?string $notes = null): Transaction
    {
        $allocation = $this->allocator->allocate($amount, $openItems);

        return $this->record($account, TransactionKind::PAYMENT, $source, $this->negated($allocation), $amount, $occurredOn, $createdBy, $notes);
    }

    /**
     * Records a payment whose split was decided elsewhere (a Financiero cash
     * receipt that names it, for example).
     *
     * @param  list<LedgerEntry>  $allocation  positive amounts
     */
    public function payAllocated(TaxpayerAccount $account, Model $source, array $allocation, ?CarbonInterface $occurredOn = null, ?string $createdBy = null, ?string $notes = null): Transaction
    {
        return $this->record($account, TransactionKind::PAYMENT, $source, $this->negated($allocation), ImputationAllocator::total($allocation), $occurredOn, $createdBy, $notes);
    }

    /**
     * Records debt that ended without a payment (forgiveness, exemption).
     *
     * @param  list<LedgerEntry>  $entries  positive amounts
     */
    public function settle(TaxpayerAccount $account, Model $source, array $entries, ?CarbonInterface $occurredOn = null, ?string $createdBy = null, ?string $notes = null): Transaction
    {
        return $this->record($account, TransactionKind::SETTLEMENT, $source, $this->negated($entries), ImputationAllocator::total($entries), $occurredOn, $createdBy, $notes);
    }

    /**
     * Changes what the source charged without a payment or a settlement.
     *
     * @param  list<LedgerEntry>  $entries  signed amounts: positive is more debt
     */
    public function adjust(TaxpayerAccount $account, Model $source, array $entries, ?CarbonInterface $occurredOn = null, ?string $createdBy = null, ?string $notes = null): Transaction
    {
        return $this->record($account, TransactionKind::ADJUSTMENT, $source, $entries, ImputationAllocator::total($entries), $occurredOn, $createdBy, $notes);
    }

    /**
     * Undoes a transaction with a new one whose lines are its lines negated.
     * A transaction already reversed returns its existing reversal; a reversal
     * itself cannot be reversed.
     */
    public function reverse(Transaction $transaction, ?CarbonInterface $occurredOn = null, ?string $createdBy = null, ?string $notes = null): Transaction
    {
        if ($transaction->kind === TransactionKind::REVERSAL) {
            throw new InvalidArgumentException('A reversal cannot be reversed.');
        }

        return DB::transaction(function () use ($transaction, $occurredOn, $createdBy, $notes): Transaction {
            $existing = Transaction::query()->where('reverses_transaction_id', $transaction->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            $entries = $transaction->lines->map(fn (TransactionLine $line): LedgerEntry => new LedgerEntry(
                $line->concept,
                $line->amount->negative(),
                $line->fiscal_year,
                $line->property_id,
                $line->property_record_id,
                $line->concept_code,
                $line->period,
            ))->all();

            $this->lockReferencedRows($entries);

            return $this->persist(
                $transaction->account,
                TransactionKind::REVERSAL,
                $transaction->source_type,
                $transaction->source_id,
                $transaction->idempotency_key.':reversal',
                $entries,
                $transaction->amount,
                $occurredOn,
                $createdBy,
                $notes,
                $transaction->id,
            );
        });
    }

    /**
     * Reverses the source's latest standing transaction of the given kind, if
     * there is one.
     */
    public function reverseLatest(Model $source, TransactionKind $kind, ?CarbonInterface $occurredOn = null, ?string $createdBy = null): ?Transaction
    {
        $transaction = $this->latestStanding($source, $kind);

        return $transaction === null ? null : $this->reverse($transaction, $occurredOn, $createdBy);
    }

    /**
     * The source's latest transaction of the given kind that has not been reversed.
     */
    public function latestStanding(Model $source, TransactionKind $kind): ?Transaction
    {
        return $this->ofSource($source)
            ->where('kind', $kind)
            ->whereDoesntHave('reversal')
            ->latest('consecutive')
            ->first();
    }

    /**
     * What is still owed per item, from the lines of the given transactions:
     * charges minus payments, settlements and reversals. Amounts with a
     * different concept code or period are different items. Balances in favor
     * are left out.
     *
     * @param  Builder<Transaction>  $transactions
     * @return list<LedgerEntry> positive amounts
     */
    public function outstanding(Builder $transactions): array
    {
        $rows = TransactionLine::query()
            ->whereIn('transaction_id', $transactions->select('id'))
            ->where('concept', '!=', LedgerConcept::CREDIT_BALANCE)
            ->groupBy('fiscal_year', 'concept', 'property_id', 'property_record_id', 'period', 'concept_code')
            ->selectRaw('fiscal_year, concept, property_id, property_record_id, period, concept_code, SUM(amount) as balance')
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $balance = MoneyFactory::fromDecimalString((string) $row->getAttributes()['balance']);

            if ($balance->isPositive()) {
                $entries[] = new LedgerEntry(
                    $row->concept,
                    $balance,
                    $row->fiscal_year,
                    $row->property_id,
                    $row->property_record_id,
                    $row->concept_code,
                    $row->period,
                );
            }
        }

        return $this->allocator->inImputationOrder($entries);
    }

    /**
     * @return Builder<Transaction>
     */
    public function ofSource(Model $source): Builder
    {
        return Transaction::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey());
    }

    /**
     * @param  list<LedgerEntry>  $entries  signed amounts, as they will be stored
     */
    private function record(
        TaxpayerAccount $account,
        TransactionKind $kind,
        Model $source,
        array $entries,
        Money $amount,
        ?CarbonInterface $occurredOn,
        ?string $createdBy,
        ?string $notes,
    ): Transaction {
        return DB::transaction(function () use ($account, $kind, $source, $entries, $amount, $occurredOn, $createdBy, $notes): Transaction {
            $reversed = $this->ofSource($source)->where('kind', $kind)->whereHas('reversal')->count();
            $key = sprintf('%s:%s:%s:%d', $source->getMorphClass(), $source->getKey(), $kind->value, $reversed);

            $existing = Transaction::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                return $existing;
            }

            $this->lockReferencedRows($entries);

            return $this->persist($account, $kind, $source->getMorphClass(), (string) $source->getKey(), $key, $entries, $amount, $occurredOn, $createdBy, $notes);
        });
    }

    /**
     * The lines' foreign keys lock their property and record rows. Taking those
     * locks first, in the order payments and settlements update the rows
     * (property, then records by id), makes the ledger wait for them instead of
     * deadlocking with them.
     *
     * @param  list<LedgerEntry>  $entries
     */
    private function lockReferencedRows(array $entries): void
    {
        foreach (['properties' => 'propertyId', 'property_records' => 'propertyRecordId'] as $table => $attribute) {
            $ids = array_values(array_unique(array_filter(array_map(fn (LedgerEntry $entry): ?string => $entry->{$attribute}, $entries))));

            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->orderBy('id')->sharedLock()->pluck('id');
            }
        }
    }

    /**
     * @param  list<LedgerEntry>  $entries  signed amounts
     */
    private function persist(
        TaxpayerAccount $account,
        TransactionKind $kind,
        ?string $sourceType,
        ?string $sourceId,
        string $key,
        array $entries,
        Money $amount,
        ?CarbonInterface $occurredOn,
        ?string $createdBy,
        ?string $notes,
        ?string $reverses = null,
    ): Transaction {
        $transaction = null;

        for ($attempt = 1; $transaction === null; $attempt++) {
            try {
                $transaction = Transaction::query()->create([
                    'consecutive' => Transaction::nextConsecutive(),
                    'taxpayer_account_id' => $account->id,
                    'kind' => $kind,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'idempotency_key' => $key,
                    'amount' => $amount,
                    'occurred_on' => ($occurredOn ?? LocalDate::at())->toDateString(),
                    'reverses_transaction_id' => $reverses,
                    'created_by' => $createdBy ?? auth('office')->id(),
                    'notes' => $notes,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // A locking read: the winner's row may be newer than this transaction's snapshot.
                $existing = Transaction::query()->where('idempotency_key', $key)->lockForUpdate()->first();

                if ($existing !== null) {
                    return $existing;
                }

                // Not the same event, so another one took the number: take the next.
                if ($attempt >= self::MAX_NUMBERING_ATTEMPTS) {
                    throw $e;
                }
            }
        }

        foreach ($entries as $entry) {
            if ($entry->amount->isZero()) {
                continue;
            }

            $transaction->lines()->create([
                'category' => $entry->concept->category(),
                'concept' => $entry->concept,
                'concept_code' => $entry->conceptCode,
                'amount' => $entry->amount,
                'fiscal_year' => $entry->fiscalYear,
                'period' => $entry->period,
                'property_id' => $entry->propertyId,
                'property_record_id' => $entry->propertyRecordId,
            ]);
        }

        return $transaction->load('lines');
    }

    /**
     * @param  list<LedgerEntry>  $entries
     * @return list<LedgerEntry>
     */
    private function negated(array $entries): array
    {
        return array_map(fn (LedgerEntry $entry): LedgerEntry => $entry->withAmount($entry->amount->negative()), $entries);
    }
}
