<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\BridgeRecords;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Office\Support\Money\MoneyFactory;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Support\Collection;

/**
 * The invoices, regular and authorized, against the copies Financiero keeps.
 *
 * AMS repairs by itself only the copies it has sent since the posting log
 * exists. An older invoice, or one imported, waits for staff: its copy may be
 * the one Financiero had first.
 */
class InvoiceComparison extends Comparison
{
    public function __construct(BridgeRecords $records, private FinancieroPropertyTaxLiquidation $liquidation)
    {
        parent::__construct($records);
    }

    public function kinds(): array
    {
        return [
            FinancieroDifferenceKind::INVOICE_MISSING,
            FinancieroDifferenceKind::INVOICE_STATE,
            FinancieroDifferenceKind::INVOICE_AMOUNT,
            FinancieroDifferenceKind::INVOICE_ONLY_IN_FINANCIERO,
        ];
    }

    public function differences(?string $from = null): iterable
    {
        $withReceiptToSettle = $this->withReceiptToSettle();

        foreach ($this->records->pages('invoices') as ['items' => $items, 'after' => $after, 'upTo' => $upTo]) {
            $copies = array_column($items, null, 'consecutive');
            $invoices = $this->invoices($after, $upTo);
            $syncs = $this->latestSyncs($invoices->keys()->all());

            foreach ($invoices as $consecutive => $invoice) {
                $sync = $syncs->get($consecutive);

                if (isset($withReceiptToSettle[$consecutive])
                    || self::isBefore($from, $invoice->created_at)
                    || $this->leaves($invoice->getMorphClass(), (string) $consecutive, $invoice->updated_at, array_filter([$sync]))) {
                    continue;
                }

                $difference = $this->compare($invoice, $copies[$consecutive] ?? null, $sync);

                if ($difference !== null) {
                    yield $difference;
                }
            }

            foreach (array_diff_key($copies, $invoices->all()) as $consecutive => $copy) {
                if ($this->isOfNobody($copy) && ! self::isBefore($from, $copy['synced_at'])) {
                    yield new FoundDifference(FinancieroDifferenceKind::INVOICE_ONLY_IN_FINANCIERO, InvoiceSeries::KIND_INVOICE, (string) $consecutive, null, $copy);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>|null  $copy
     */
    private function compare(Invoice|AuthorizedInvoice $invoice, ?array $copy, ?FinancieroPosting $sync): ?FoundDifference
    {
        $ams = [
            'state' => $this->liquidation->stateFor($invoice),
            'total' => MoneyFactory::toWholeUnitDecimalString($invoice->amount),
        ];
        $isAnnulled = $ams['state'] === FinancieroPropertyTaxLiquidation::STATE_ANNULLED;

        $kind = match (true) {
            // One annulled before its copy was made has nothing to be told of.
            $copy === null => $isAnnulled ? null : FinancieroDifferenceKind::INVOICE_MISSING,
            $copy['state'] !== $ams['state'] => FinancieroDifferenceKind::INVOICE_STATE,
            // The copy of a closed one from before AMS sent it is only history.
            ! $isAnnulled && ($sync !== null || $ams['state'] === FinancieroPropertyTaxLiquidation::STATE_OPEN) && ! self::isSame($copy['total'], $ams['total']) => FinancieroDifferenceKind::INVOICE_AMOUNT,
            default => null,
        };

        return $kind === null ? null : new FoundDifference(
            $kind,
            $invoice->getMorphClass(),
            (string) $invoice->consecutive,
            $ams,
            $copy,
            // What Financiero refused is already in front of staff.
            repairsItself: $sync !== null && $sync->status !== FinancieroPostingStatus::FAILED,
        );
    }

    /**
     * Whether a copy of no invoice of AMS matters: the cash desk shows it as
     * owed, or AMS sent it.
     *
     * @param  array<string, mixed>  $copy
     */
    private function isOfNobody(array $copy): bool
    {
        return $copy['state'] === FinancieroPropertyTaxLiquidation::STATE_OPEN
            || ($copy['revision'] !== null && $copy['state'] !== FinancieroPropertyTaxLiquidation::STATE_ANNULLED);
    }

    /**
     * Both kinds, annulled ones too, by their number.
     *
     * @return Collection<int, Invoice|AuthorizedInvoice>
     */
    private function invoices(int $after, ?int $upTo): Collection
    {
        return collect(InvoiceSeries::MODELS)
            ->flatMap(fn (string $model) => $model::query()
                ->where('consecutive', '>', $after)
                ->when($upTo !== null, fn ($query) => $query->where('consecutive', '<=', $upTo))
                ->get(['id', 'consecutive', 'amount', 'paid_at', 'annulled_at', 'created_at', 'updated_at']))
            ->keyBy('consecutive');
    }

    /**
     * @param  list<int>  $consecutives
     * @return Collection<int, FinancieroPosting>
     */
    private function latestSyncs(array $consecutives): Collection
    {
        return collect(array_chunk($consecutives, 1000))->flatMap(fn (array $numbers) => FinancieroPosting::query()
            ->where('operation', FinancieroPostingOperation::SYNC)
            ->whereIn('document_number', array_map(strval(...), $numbers))
            ->orderBy('booking_cycle')
            ->get(['id', 'document_number', 'status', 'booking_cycle', 'posted_at']))
            ->keyBy('document_number');
    }

    /**
     * The invoices whose copy is not the problem: a receipt of theirs is, and
     * sending the copy again would hide it.
     *
     * @return array<int, mixed> by their number
     */
    private function withReceiptToSettle(): array
    {
        return FinancieroDifference::query()
            ->whereIn('kind', [FinancieroDifferenceKind::RECEIPT_UNKNOWN_TO_AMS, FinancieroDifferenceKind::PAYMENT_WITHOUT_RECEIPT])
            ->whereIn('status', [FinancieroDifferenceStatus::OPEN, FinancieroDifferenceStatus::DISMISSED])
            ->get(['financiero', 'ams'])
            ->keyBy(fn (FinancieroDifference $difference): int => (int) ($difference->ams['invoice'] ?? $difference->financiero['source_id'] ?? 0))
            ->all();
    }
}
