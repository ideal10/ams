<?php

namespace App\Office\Services\Treasury\Financiero\Comparison;

use App\Office\Enums\Treasury\FinancieroDifferenceKind;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\Treasury\FinancieroPropertyTaxLiquidation;
use App\Office\Support\LocalDate;

/**
 * What went wrong between AMS and Financiero before the bridge told of its
 * failures, by what has to be decided of it: staff approve its repairs in
 * batches. It writes nothing, and names documents by number or id only.
 *
 * What AMS still has to send is read from the posting log, so
 * `treasury:backfill-financiero-postings` goes first.
 */
class PastDataReport
{
    public const string INVOICES_MISSING = 'Facturas que faltan en Financiero';

    public const string INVOICES_REOPENED = 'Facturas abiertas en un lado y cerradas en el otro';

    public const string UNBOOKED = 'Pagos y actos sin contabilizar';

    public const string REVERSED = 'Marcados como contabilizados, con el comprobante reversado';

    public const string NOT_REVERSED = 'Contabilizados que en AMS ya no están vigentes';

    public const string PAID_TWICE = 'Recibos y pagos dobles';

    public const string PESOS = 'Diferencias de pesos';

    public const string OTHERS = 'Otras diferencias';

    /** In the order they are read. */
    public const array SECTIONS = [self::INVOICES_MISSING, self::INVOICES_REOPENED, self::UNBOOKED, self::REVERSED, self::NOT_REVERSED, self::PAID_TWICE, self::PESOS, self::OTHERS];

    public function __construct(private FinancieroComparison $comparison) {}

    /**
     * @param  string|null  $from  leaves out the documents from before this day, `Y-m-d`
     * @return iterable<array{section: string, kind: string, document_type: string, document: string}>
     */
    public function rows(?string $from = null): iterable
    {
        foreach ($this->comparison->find($from) as $difference) {
            yield [
                'section' => $this->sectionOf($difference),
                'kind' => $difference->kind->label(),
                'document_type' => $difference->documentType,
                'document' => $difference->documentNumber,
            ];
        }

        foreach ($this->owed($from) as $posting) {
            yield [
                'section' => $posting->operation === FinancieroPostingOperation::VOUCHER ? self::UNBOOKED : self::NOT_REVERSED,
                'kind' => $posting->status->label(),
                'document_type' => (string) $posting->postable_type,
                'document' => $this->numberOf($posting),
            ];
        }
    }

    private function sectionOf(FoundDifference $difference): string
    {
        return match ($difference->kind) {
            FinancieroDifferenceKind::INVOICE_MISSING => self::INVOICES_MISSING,
            FinancieroDifferenceKind::INVOICE_STATE => in_array(FinancieroPropertyTaxLiquidation::STATE_OPEN, [$difference->ams['state'], $difference->financiero['state']], true) ? self::INVOICES_REOPENED : self::OTHERS,
            // Owed in AMS with its receipt standing in Financiero.
            FinancieroDifferenceKind::RECEIPT_UNKNOWN_TO_AMS => self::INVOICES_REOPENED,
            FinancieroDifferenceKind::BOOKING_MISSING, FinancieroDifferenceKind::PAYMENT_WITHOUT_RECEIPT => self::UNBOOKED,
            FinancieroDifferenceKind::BOOKING_REVERSED_ONLY_THERE => self::REVERSED,
            FinancieroDifferenceKind::BOOKING_ACTIVE_AFTER_REVERSAL => self::NOT_REVERSED,
            FinancieroDifferenceKind::DOUBLE_RECEIPT, FinancieroDifferenceKind::DOUBLE_PAYMENT => self::PAID_TWICE,
            FinancieroDifferenceKind::INVOICE_AMOUNT, FinancieroDifferenceKind::BOOKING_AMOUNT, FinancieroDifferenceKind::DEBIT_NOT_RECEIPT, FinancieroDifferenceKind::AGREEMENT_BRIDGE_NOT_ZERO => self::PESOS,
            FinancieroDifferenceKind::INVOICE_ONLY_IN_FINANCIERO => self::OTHERS,
        };
    }

    /**
     * The vouchers and reversals that did not go out, which the comparison
     * leaves to staff.
     *
     * @return iterable<FinancieroPosting>
     */
    private function owed(?string $from): iterable
    {
        return FinancieroPosting::query()
            ->with('postable')
            ->whereIn('operation', [FinancieroPostingOperation::VOUCHER, FinancieroPostingOperation::VOUCHER_REVERSAL])
            ->whereIn('status', [FinancieroPostingStatus::FAILED, FinancieroPostingStatus::MANUAL_REQUIRED, FinancieroPostingStatus::WAITING])
            ->lazyById(500)
            // The log of an older document is as new as its backfill.
            ->filter(fn (FinancieroPosting $posting): bool => $from === null || LocalDate::of($posting->postable?->getAttribute('created_at') ?? $posting->created_at) >= $from);
    }

    private function numberOf(FinancieroPosting $posting): string
    {
        $document = $posting->postable;

        return (string) ($document instanceof Forgiveness || $document instanceof Exemption ? $document->consecutive : $posting->postable_id);
    }
}
