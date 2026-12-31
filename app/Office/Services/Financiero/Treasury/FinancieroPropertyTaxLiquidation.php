<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\Bridge\Messages\InvoiceSync;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;

/**
 * Builds the copy Financiero keeps of an invoice, regular or authorized (they
 * share the consecutive series), in its legacy `tesoliquidapredial*` tables.
 *
 * TRANSITIONAL: AMS is the system of record for invoices. The copy exists only
 * because Financiero's cash desk (`teso-recibocaja.php`), its recibo de caja
 * reflejar pages and `ReconocimientoLiquidacionModel` still read those tables,
 * keyed by the invoice's `consecutive` (Financiero's `idpredial` is defined to
 * match it). Once those readers fetch the invoice from AMS, delete this class,
 * its messages and the two `api/property-tax-liquidation*.php` endpoints. See
 * `docs/gaps.md`, "Retire the tesoliquidapredial mirror".
 */
class FinancieroPropertyTaxLiquidation
{
    public const STATE_OPEN = 'S';

    public const STATE_PAID = 'P';

    public const STATE_ANNULLED = 'N';

    public function __construct(private YearAmounts $yearAmounts) {}

    /**
     * The invoice as it is now. One whose property has no main owner, or one
     * without an identification, goes out too, without a payer, so that what is
     * missing reaches staff.
     *
     * @param  int  $revision  counts the changes of the invoice Financiero is told about, so an old copy cannot replace a newer one
     */
    public function message(Invoice|AuthorizedInvoice $invoice, int $revision): InvoiceSync
    {
        $property = $invoice->property()->withTrashed()->first();
        $assessments = $invoice->assessments->sortBy('fiscal_year')->values();
        $years = $invoice->years ?: $assessments->pluck('fiscal_year')->all();
        $mainOwner = $years === [] ? null : $property?->owners()->mainAsOf((int) max($years))->first();

        return new InvoiceSync(
            documentType: $invoice->getMorphClass(),
            documentId: $invoice->getKey(),
            consecutive: (int) $invoice->consecutive,
            revision: $revision,
            state: $this->stateFor($invoice),
            cadastralCode: $property?->cadastral_code,
            payerIdentification: blank($mainOwner?->identification_number) ? null : $mainOwner->identification_number,
            ownerOrder: $mainOwner === null ? null : (int) $mainOwner->order,
            ownerTotal: $mainOwner === null
                ? 0
                : $property->owners()->where('fiscal_year', $mainOwner->fiscal_year)->count(),
            issuedAt: LocalDate::of($invoice->created_at ?? now()),
            dueDate: $invoice->due_date === null ? null : LocalDate::of($invoice->due_date),
            concept: 'Años Liquidados: '.implode(' ', $assessments->pluck('fiscal_year')->all()),
            propertyTaxRate: $this->rate($assessments->last()),
            total: MoneyFactory::toWholeUnitDecimalString($invoice->amount),
            user: 'AMS',
            years: array_map(
                fn (array $year): array => [...YearAmounts::toWholeUnits($year), 'rate_per_mille' => (string) $year['rate_per_mille']],
                $this->yearAmounts->forDocument($invoice),
            ),
        );
    }

    /**
     * The state the copy should be in for the invoice as it is now.
     *
     * @return self::STATE_*
     */
    public function stateFor(Invoice|AuthorizedInvoice $invoice): string
    {
        if ($invoice->isAnnulled()) {
            return self::STATE_ANNULLED;
        }

        return $invoice->paid_at !== null ? self::STATE_PAID : self::STATE_OPEN;
    }

    private function rate(?Assessment $assessment): string
    {
        return (string) (float) ($assessment?->record->rate_per_mille ?? 0);
    }
}
