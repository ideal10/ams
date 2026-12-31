<?php

namespace App\Office\Services\Treasury;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\Ledger\LedgerEventKind;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Office\Helpers\Treasury\AssessmentLiquidationTable;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Creates, annuls and restores the documents that end fiscal years' property tax
 * debt without a payment: forgivenesses (prescripción) and exemptions
 * (exoneración / exento).
 *
 * Each one is authorized by an uploaded proof document, links the assessments of
 * the years it covers (its amount is their total), settles those years' records
 * and posts its accounting voucher to Financiero once committed. Annulling it
 * reopens exactly those years and reverses the voucher.
 */
class PropertyTaxSettlementDocumentService
{
    public function __construct(
        protected PropertyTaxCalculationService $calculation_service,
        protected PropertyRecordSettlementService $settlement_service,
        protected PropertyTaxStatuteOfLimitations $statute_of_limitations,
        protected FinancieroPostingRecorder $postings,
        protected LedgerOutbox $ledger,
        protected YearAmounts $year_amounts,
    ) {}

    /**
     * The property's outstanding fiscal years, as the create pages list them,
     * in whole pesos: a document of the chosen ones has these same amounts.
     *
     * @param  array<int>  $chosen
     * @return list<array{fiscal_year: int, total_value: string, total_interest: string, total: string, prescribed: bool, chosen: bool}>
     *
     * @throws PropertyTaxCalculationException
     */
    public function outstandingYears(Property $property, ?CarbonInterface $now = null, array $chosen = []): array
    {
        $now ??= Carbon::now();

        $assessments = $this->calculation_service->calculate($property, now: $now);
        $statutes = collect($assessments)->pluck('statute', 'fiscal_year');
        $rows = AssessmentLiquidationTable::summaryRows($this->year_amounts->allocateChosen($assessments, $chosen));

        return array_map(fn (int $year, array $row): array => [
            'fiscal_year' => $year,
            'total_value' => (string) $row['total_value'],
            'total_interest' => (string) $row['total_interest'],
            'total' => (string) $row['total'],
            'prescribed' => $this->statute_of_limitations->isPrescribed($year, $statutes[$year], $now),
            'chosen' => in_array($year, $chosen, true),
        ], array_keys($rows), $rows);
    }

    /**
     * @param  array<int>  $years
     *
     * @throws PropertyTaxCalculationException
     */
    public function createForgiveness(
        Property $property,
        array $years,
        UploadedFile $document,
        ?CarbonInterface $now = null,
    ): Forgiveness {
        $now ??= Carbon::now();

        // Checked on a preview, before any assessment is persisted or the proof is stored.
        $notPrescribed = collect($this->outstandingYears($property, $now))
            ->filter(fn (array $year): bool => in_array($year['fiscal_year'], array_map('intval', $years), true) && ! $year['prescribed'])
            ->pluck('fiscal_year');

        if ($notPrescribed->isNotEmpty()) {
            throw new PropertyTaxCalculationException(
                'exceptions.office.treasury.property_tax.forgiveness_years_not_prescribed',
                ['years' => $notPrescribed->sort()->implode(', ')],
            );
        }

        return $this->settle($property, $years, $document, 'forgiveness-proofs', $now,
            fn (array $assessments, array $documentAttributes): Forgiveness => Forgiveness::create([
                'property_id' => $property->id,
                'years' => array_map(fn (Assessment $assessment): int => (int) $assessment->fiscal_year, $assessments),
                'consecutive' => Forgiveness::nextConsecutive(),
                ...$documentAttributes,
            ]));
    }

    /**
     * @param  array<int>  $years
     *
     * @throws PropertyTaxCalculationException
     */
    public function createExemption(
        Property $property,
        ExemptionKind $kind,
        array $years,
        UploadedFile $document,
        ?CarbonInterface $now = null,
    ): Exemption {
        $now ??= Carbon::now();

        return $this->settle($property, $years, $document, 'exemption-proofs', $now,
            fn (array $assessments, array $documentAttributes): Exemption => Exemption::create([
                'kind' => $kind,
                'property_id' => $property->id,
                'consecutive' => Exemption::nextConsecutiveFor($kind),
                ...$documentAttributes,
            ]));
    }

    public function annul(Forgiveness|Exemption $document): void
    {
        DB::transaction(function () use ($document): void {
            if (! $document->annul()) {
                return;
            }

            $this->settlement_service->unsettle($document);

            // A document from before the posting log is judged by its own sync columns.
            $posting = $this->postings->withdraw(
                $document,
                bookedBeforeLog: $document->financiero_synced_at !== null || $document->financiero_sync_error !== null,
            );

            $this->ledger->record(LedgerEventKind::SETTLEMENT_REVERSAL, $document, posting: $posting);
        });
    }

    /**
     * @throws PropertyTaxCalculationException
     */
    public function restore(Forgiveness|Exemption $document): void
    {
        $property = $document->property;
        $years = $document->assessments()->pluck('fiscal_year')->map(fn ($year): int => (int) $year)->unique()->values()->all();

        DB::transaction(function () use ($document, $property, $years): void {
            Property::query()->whereKey($property->id)->lockForUpdate()->first();

            $this->settlement_service->assertYearsSettleable($property, $years);

            $document->reinstate();
            $this->settlement_service->settle($document, $property, $years);

            $this->ledger->record(LedgerEventKind::SETTLEMENT, $document, posting: $this->postings->queue($document, FinancieroPostingOperation::VOUCHER));
        });
    }

    /**
     * @template T of Forgiveness|Exemption
     *
     * @param  array<int>  $years
     * @param  callable(array<Assessment>, array<string, mixed>): T  $createDocument
     * @return T
     *
     * @throws PropertyTaxCalculationException
     */
    private function settle(
        Property $property,
        array $years,
        UploadedFile $document,
        string $directory,
        CarbonInterface $now,
        callable $createDocument,
    ): Forgiveness|Exemption {
        $years = array_values(array_unique(array_map('intval', $years)));

        // Fail fast, before persisting assessments or storing the file; repeated under the lock below.
        $this->settlement_service->assertYearsSettleable($property, $years);

        $assessments = array_values(array_filter(
            $this->calculation_service->calculateAndPersist($property, now: $now),
            fn (Assessment $assessment): bool => in_array((int) $assessment->fiscal_year, $years, true),
        ));

        $yearAmounts = $this->year_amounts->allocate($assessments);

        $documentPath = $document->store($directory);

        try {
            $settled = DB::transaction(function () use ($property, $years, $assessments, $yearAmounts, $document, $documentPath, $now, $createDocument): Forgiveness|Exemption {
                // Serialize concurrent settlements of the same property so the check and the writes cannot interleave.
                Property::query()->whereKey($property->id)->lockForUpdate()->first();

                $this->settlement_service->assertYearsSettleable($property, $years);

                $settled = $createDocument($assessments, [
                    'amount' => YearAmounts::total($yearAmounts),
                    'year_amounts' => $yearAmounts,
                    'document_path' => $documentPath,
                    'document_filename' => $document->getClientOriginalName(),
                    'ip' => request()?->ip(),
                    'created_by' => request()?->user()?->id,
                ]);

                $settled->assessments()->attach($assessments);
                $this->settlement_service->settle($settled, $property, $years, $now);

                $this->ledger->record(LedgerEventKind::SETTLEMENT, $settled, posting: $this->postings->queue($settled, FinancieroPostingOperation::VOUCHER));

                return $settled;
            });
        } catch (Throwable $e) {
            Storage::delete($documentPath);

            throw $e;
        }

        return $settled;
    }
}
