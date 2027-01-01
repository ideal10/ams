<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;

/**
 * Compares what AMS and Financiero hold of the same documents, kind by kind.
 * `CompareWithFinanciero` runs it every night, and `financiero:compare` when
 * somebody asks.
 */
class FinancieroComparison
{
    /**
     * In this order: a receipt AMS does not know explains the state of its
     * invoice, which then is left as it is.
     *
     * @var list<class-string<Comparison>>
     */
    public const array PARTS = [BookingComparison::class, ReceiptComparison::class, InvoiceComparison::class];

    public function __construct(private FinancieroDifferences $differences) {}

    /**
     * Only looks.
     *
     * @param  string|null  $from  leaves out the documents from before this day, `Y-m-d`
     * @return iterable<FoundDifference>
     */
    public function find(?string $from = null): iterable
    {
        foreach (self::PARTS as $part) {
            // Not `yield from`, which repeats the keys of each part.
            foreach (app($part)->differences($from) as $difference) {
                yield $difference;
            }
        }
    }

    /**
     * Compares one part, writes what it finds and sends again the copies of
     * invoices that are wrong.
     *
     * @param  class-string<Comparison>  $part
     * @param  string|null  $from  leaves out the documents from before this day, `Y-m-d`
     * @return int how many differences there are
     */
    public function record(string $part, ?string $from = null): int
    {
        $comparison = app($part);
        $seenAt = now()->startOfSecond();
        $found = 0;

        foreach ($comparison->differences($from) as $difference) {
            $this->differences->record($difference, $seenAt);
            $found++;
        }

        // Part of the documents says nothing of the others.
        if ($from === null) {
            $this->differences->closeGone($comparison->kinds(), $comparison->left, $seenAt);

            if ($part === self::PARTS[array_key_last(self::PARTS)]) {
                FinancieroBridgeState::current()->update(['compared_at' => now()]);
            }
        }

        return $found;
    }
}
