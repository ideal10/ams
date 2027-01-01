<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Services\Financiero\BridgeRecords;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonInterface;

/**
 * Compares one kind of record of both applications, in both directions. What
 * changed a moment ago, or has a message on its way, may differ for good
 * reason: it is left for the next day, and told in `$left`.
 */
abstract class Comparison
{
    private const int SETTLES_IN_MINUTES = 15;

    /** @var list<array{string, string}> The documents that were not judged, by type and number. */
    public array $left = [];

    public function __construct(protected BridgeRecords $records) {}

    /**
     * @param  string|null  $from  leaves out the documents from before this day, `Y-m-d`
     * @return iterable<FoundDifference>
     */
    abstract public function differences(?string $from = null): iterable;

    /**
     * The differences it may find, which are gone when it no longer does.
     *
     * @return list<FinancieroDifferenceKind>
     */
    abstract public function kinds(): array;

    /**
     * Whether it is too soon to judge the document, and then notes it.
     *
     * @param  iterable<FinancieroPosting>  $postings  its messages
     */
    protected function leaves(string $type, string $number, ?CarbonInterface $changedAt, iterable $postings = []): bool
    {
        $isBusy = $changedAt !== null && $changedAt->gt($this->settledBefore());

        foreach ($postings as $posting) {
            $isBusy = $isBusy || in_array($posting->status, [FinancieroPostingStatus::PENDING, FinancieroPostingStatus::PROCESSING, FinancieroPostingStatus::WAITING], true);
        }

        if ($isBusy) {
            $this->left[] = [$type, $number];
        }

        return $isBusy;
    }

    protected function settledBefore(): CarbonInterface
    {
        return now()->subMinutes(self::SETTLES_IN_MINUTES);
    }

    /**
     * Whether something dated before the first day asked for is out. What has
     * no date is always in.
     */
    protected static function isBefore(?string $from, CarbonInterface|string|null $date): bool
    {
        $day = $date instanceof CarbonInterface ? LocalDate::of($date) : ($date === null ? null : substr($date, 0, 10));

        return $from !== null && $day !== null && $day < $from;
    }

    /**
     * Whether an amount Financiero lists is the same money.
     */
    protected static function isSame(?string $amount, string $other): bool
    {
        return $amount !== null && MoneyFactory::fromDecimalString($amount)->equals(MoneyFactory::fromDecimalString($other));
    }
}
