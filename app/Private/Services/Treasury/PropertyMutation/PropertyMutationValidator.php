<?php

namespace App\Private\Services\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Checks a property mutation against the current property data without
 * changing it. Errors block applying; warnings describe side effects the user
 * must acknowledge (carried-over paid/settled status, invoices and agreements
 * on the year, new properties, ...). Every issue is a translation key under
 * `exceptions.private.treasury.property_mutation.issues`.
 */
class PropertyMutationValidator
{
    public const MIN_FISCAL_YEAR = 1990;

    /**
     * IGAC cadastral codes: 15 digits (old) up to the 30-digit national code.
     */
    public const CADASTRAL_CODE_PATTERN = '/^\d{15,30}$/';

    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
    ) {}

    public function validate(PropertyMutation $mutation, ?CarbonInterface $now = null): PropertyMutationValidation
    {
        $now ??= Carbon::now();
        $mutation->loadMissing('lines.owners');

        $issues = [];
        $fingerprints = [];

        if ($mutation->document_path === null) {
            $issues[] = PropertyMutationIssueData::error('missing_document');
        }

        if ($mutation->lines->isEmpty()) {
            $issues[] = PropertyMutationIssueData::error('no_lines');
        }

        $positionsByKey = [];
        $operationsByYear = $mutation->lines
            ->groupBy(fn (PropertyMutationLine $line): string => $this->yearKey($line))
            ->map(fn ($lines) => $lines->pluck('operation'));

        foreach ($mutation->lines as $line) {
            $key = $this->yearKey($line).'|'.$line->operation->value;

            if (isset($positionsByKey[$key])) {
                $issues[] = PropertyMutationIssueData::error('duplicate_line', $line->id, [
                    'line' => $line->position,
                    'other' => $positionsByKey[$key],
                ]);
            }

            $positionsByKey[$key] ??= $line->position;

            $paired = $operationsByYear[$this->yearKey($line)]->contains(
                $line->operation === PropertyMutationOperation::CANCEL ? PropertyMutationOperation::INSCRIBE : PropertyMutationOperation::CANCEL,
            );

            [$lineIssues, $currentRecord] = $this->validateLine($mutation, $line, $paired, $now);

            array_push($issues, ...$lineIssues);
            $fingerprints[$line->id] = [
                'record_id' => $currentRecord?->id,
                'updated_at' => $currentRecord?->updated_at?->toIso8601String(),
            ];
        }

        return new PropertyMutationValidation($issues, $fingerprints);
    }

    /**
     * Validates the mutation and stores the result: its issues (replacing the
     * previous ones) and each line's fingerprint, which apply checks against.
     */
    public function validateAndStore(PropertyMutation $mutation, ?CarbonInterface $now = null): PropertyMutationValidation
    {
        $now ??= Carbon::now();
        $validation = $this->validate($mutation, $now);

        DB::transaction(function () use ($mutation, $validation, $now): void {
            $mutation->issues()->delete();

            foreach ($validation->issues as $issue) {
                $mutation->issues()->create([
                    'line_id' => $issue->lineId,
                    'severity' => $issue->severity,
                    'code' => $issue->code,
                    'message' => $issue->message(),
                ]);
            }

            foreach ($mutation->lines as $line) {
                $fingerprint = $validation->fingerprints[$line->id];
                $line->expected_record_id = $fingerprint['record_id'];
                $line->expected_record_updated_at = $fingerprint['updated_at'];
                $line->save();
            }

            $mutation->validated_at = $now;
            $mutation->save();
        });

        return $validation;
    }

    /**
     * Lines with the same key touch the same property fiscal year: a Cancela and
     * an Inscribe with the same key replace that year's data.
     */
    public function yearKey(PropertyMutationLine $line): string
    {
        return $line->cadastral_code.'|'.$line->fiscal_year;
    }

    /**
     * The live records a line would cancel, newest version first.
     *
     * @return Collection<int, PropertyRecord>
     */
    public function liveRecords(?Property $property, int $fiscalYear): Collection
    {
        if ($property === null) {
            return collect();
        }

        return $property->records()->inYear($fiscalYear)->newestVersionFirst()->get();
    }

    /**
     * @param  bool  $paired  Whether the mutation has the other operation for the same property fiscal year
     * @return array{0: list<PropertyMutationIssueData>, 1: PropertyRecord|null}
     */
    protected function validateLine(PropertyMutation $mutation, PropertyMutationLine $line, bool $paired, CarbonInterface $now): array
    {
        $issues = [];
        $params = ['line' => $line->position, 'code' => $line->cadastral_code, 'year' => $line->fiscal_year];
        $error = fn (string $code, array $extra = []) => PropertyMutationIssueData::error($code, $line->id, [...$params, ...$extra]);
        $warning = fn (string $code, array $extra = []) => PropertyMutationIssueData::warning($code, $line->id, [...$params, ...$extra]);

        if (! preg_match(self::CADASTRAL_CODE_PATTERN, $line->cadastral_code)) {
            $issues[] = $error('invalid_cadastral_code');
        }

        if ($line->fiscal_year < self::MIN_FISCAL_YEAR || $line->fiscal_year > $now->year) {
            $issues[] = $error('fiscal_year_out_of_range', ['min' => self::MIN_FISCAL_YEAR, 'max' => $now->year]);
        }

        $property = Property::withTrashed()->firstWhere('cadastral_code', $line->cadastral_code);
        $liveRecords = $this->liveRecords($property, $line->fiscal_year);
        $currentRecord = $liveRecords->first();

        if ($line->operation === PropertyMutationOperation::CANCEL) {
            if ($property?->trashed()) {
                $issues[] = $error('property_trashed');
            } elseif ($currentRecord === null) {
                $issues[] = $error('record_not_found');
            } else {
                array_push($issues, ...$this->cancellationWarnings($property, $liveRecords, $line, $now, $warning));
            }

            if (! $paired) {
                $issues[] = $warning('cancel_without_inscribe');
            }
        } else {
            if ($currentRecord !== null && ! $paired) {
                $issues[] = $error('record_already_exists');
            }

            if ($property === null) {
                $issues[] = $warning('property_will_be_created');
            } elseif ($property->trashed() && ! $paired) {
                $issues[] = $warning('property_will_be_restored');
            }

            array_push($issues, ...$this->inscriptionIssues($property, $paired ? $currentRecord : null, $line, $error, $warning));
        }

        $otherDraft = PropertyMutationLine::query()
            ->where('cadastral_code', $line->cadastral_code)
            ->where('fiscal_year', $line->fiscal_year)
            ->where('mutation_id', '!=', $mutation->id)
            ->whereHas('mutation', fn ($query) => $query->where('status', PropertyMutationStatus::DRAFT))
            ->with('mutation:id,consecutive')
            ->first();

        if ($otherDraft !== null) {
            $issues[] = $warning('line_in_other_draft', ['consecutive' => $otherDraft->mutation->consecutive]);
        }

        return [$issues, $currentRecord];
    }

    /**
     * @param  Collection<int, PropertyRecord>  $liveRecords
     * @param  callable(string, array<string, mixed>=): PropertyMutationIssueData  $warning
     * @return list<PropertyMutationIssueData>
     */
    protected function cancellationWarnings(
        Property $property,
        Collection $liveRecords,
        PropertyMutationLine $line,
        CarbonInterface $now,
        callable $warning,
    ): array {
        $issues = [];
        $currentRecord = $liveRecords->first();

        if ($liveRecords->count() > 1) {
            $issues[] = $warning('multiple_live_records', ['count' => $liveRecords->count()]);
        }

        if ($currentRecord->paid_at !== null) {
            $issues[] = $warning('record_paid', ['date' => $currentRecord->paid_at->toDateString()]);
        }

        if ($currentRecord->settled_at !== null) {
            $issues[] = $warning('record_settled', ['date' => $currentRecord->settled_at->toDateString()]);
        }

        $pendingInvoice = $this->documentService->findPendingInvoiceOverlappingYears($property, [$line->fiscal_year], $now);

        if ($pendingInvoice !== null) {
            $issues[] = $warning('pending_invoice', ['consecutive' => $pendingInvoice->consecutive]);
        }

        if ($this->documentService->activeAgreementYearsOverlapping($property->id, [$line->fiscal_year])->isNotEmpty()) {
            $issues[] = $warning('active_agreement');
        }

        return $issues;
    }

    /**
     * @param  callable(string, array<string, mixed>=): PropertyMutationIssueData  $error
     * @param  callable(string, array<string, mixed>=): PropertyMutationIssueData  $warning
     * @return list<PropertyMutationIssueData>
     */
    protected function inscriptionIssues(
        ?Property $property,
        ?PropertyRecord $currentRecord,
        PropertyMutationLine $line,
        callable $error,
        callable $warning,
    ): array {
        $issues = [];

        if (blank($line->address) || $line->appraisal_value === null
            || $line->hectares === null || $line->square_meters === null || $line->built_area === null) {
            $issues[] = $error('missing_inscribe_values');
        }

        if ($line->appraisal_value !== null && ! $line->appraisal_value->isPositive()) {
            $issues[] = $error('invalid_appraisal_value');
        }

        if (min((float) $line->hectares, (float) $line->square_meters, (float) $line->built_area) < 0) {
            $issues[] = $error('negative_area');
        }

        array_push($issues, ...$this->ownerIssues($line, $error));

        if ($currentRecord?->rate_per_mille !== null && ! $this->carriesRatePerMille($currentRecord, $line)) {
            $issues[] = $warning('rate_per_mille_reset', ['rate' => $currentRecord->rate_per_mille]);
        }

        if ($property !== null) {
            $currentMain = $property->owners()->inYear($line->fiscal_year)->where('is_main', true)->first();
            $newMain = $line->owners->firstWhere('is_main', true);

            if ($currentMain !== null && $newMain !== null
                && $currentMain->identification_number !== $newMain->identification_number) {
                $issues[] = $warning('main_owner_changes');
            }
        }

        return $issues;
    }

    /**
     * @param  callable(string, array<string, mixed>=): PropertyMutationIssueData  $error
     * @return list<PropertyMutationIssueData>
     */
    protected function ownerIssues(PropertyMutationLine $line, callable $error): array
    {
        $owners = $line->owners;

        if ($owners->isEmpty()) {
            return [$error('owners_missing')];
        }

        $issues = [];

        if ($owners->pluck('order')->duplicates()->isNotEmpty()) {
            $issues[] = $error('owners_duplicate_order');
        }

        if ($owners->where('is_main', true)->count() !== 1) {
            $issues[] = $error('owners_main_count');
        }

        $owners
            ->filter(fn (PropertyMutationLineOwner $owner): bool => blank($owner->name) || blank($owner->identification_number))
            ->each(function (PropertyMutationLineOwner $owner) use (&$issues, $error): void {
                $issues[] = $error('owner_incomplete', ['order' => $owner->order]);
            });

        return $issues;
    }

    /**
     * A record's per-mille rate is a legacy/cached value tied to its
     * classification; it is carried to the inscribed record only when the line
     * keeps that classification, otherwise the calculation resolves it again.
     */
    public function carriesRatePerMille(PropertyRecord $cancelled, PropertyMutationLine $line): bool
    {
        return collect(['economic_destination_code', 'economic_destination_id', 'property_type_id', 'stratum'])
            ->every(fn (string $attribute): bool => (string) $cancelled->getAttribute($attribute) === (string) $line->getAttribute($attribute));
    }
}
