<?php

namespace App\Private\Services\Treasury;

use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Property Record Settlement Service
 *
 * Ends (and reopens) a fiscal year's debt without a payment: a forgiveness
 * (prescripción), an exoneración or an exento. The settling document is linked
 * on every version of the year's `PropertyRecord` through `settled_by`, so
 * `PropertyTaxCalculationService` stops returning the year, and annulling the
 * document reopens exactly the years it settled and nothing else.
 */
class PropertyRecordSettlementService
{
    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    /**
     * @param  array<int>  $years
     *
     * @throws PropertyTaxCalculationException
     */
    public function assertYearsSettleable(Property $property, array $years): void
    {
        $outstandingYears = $property->records()->outstanding()->years($years)
            ->distinct()->pluck('fiscal_year')->map(fn ($year): int => (int) $year);

        $notOutstanding = collect($years)->map(fn ($year): int => (int) $year)
            ->diff($outstandingYears)->unique()->sort()->values();

        if ($notOutstanding->isNotEmpty()) {
            throw new PropertyTaxCalculationException(
                'exceptions.private.treasury.property_tax.years_not_outstanding',
                ['years' => $notOutstanding->implode(', ')],
            );
        }

        $pending = $this->documentService->findPendingInvoiceOverlappingYears($property, $years);

        if ($pending !== null) {
            throw new PropertyTaxCalculationException(
                'exceptions.private.treasury.property_tax.pending_invoice_overlap',
                ['consecutive' => $pending->consecutive],
            );
        }

        $this->documentService->guardAgainstActiveAgreementOverlap($property->id, $years);
    }

    /**
     * @param  array<int>  $years
     */
    public function settle(Model $settler, Property $property, array $years, ?CarbonInterface $settledAt = null): void
    {
        $settledAt ??= now();

        DB::transaction(function () use ($settler, $property, $years, $settledAt): void {
            // Per model (not a bulk query) so each record's change reaches the audit trail.
            $property->records()->outstanding()->years($years)->get()
                ->each(function (PropertyRecord $record) use ($settler, $settledAt): void {
                    $record->settled_by()->associate($settler);
                    $record->settled_at = $settledAt;
                    $record->save();
                });
        });
    }

    public function unsettle(Model $settler): void
    {
        DB::transaction(function () use ($settler): void {
            PropertyRecord::query()
                ->where('settled_by_type', $settler->getMorphClass())
                ->where('settled_by_id', $settler->getKey())
                ->get()
                ->each(function (PropertyRecord $record): void {
                    $record->settled_by()->dissociate();
                    $record->settled_at = null;
                    $record->save();
                });
        });
    }

    /**
     * @return array<int>
     */
    public function settledYears(Model $settler): array
    {
        return PropertyRecord::query()
            ->where('settled_by_type', $settler->getMorphClass())
            ->where('settled_by_id', $settler->getKey())
            ->distinct()
            ->orderBy('fiscal_year')
            ->pluck('fiscal_year')
            ->map(fn ($year): int => (int) $year)
            ->all();
    }
}
