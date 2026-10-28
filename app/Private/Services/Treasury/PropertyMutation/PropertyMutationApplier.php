<?php

namespace App\Private\Services\Treasury\PropertyMutation;

use App\Models\Concerns\AuditContext;
use App\Private\Enums\Treasury\PropertyMutationEffectAction;
use App\Private\Enums\Treasury\PropertyMutationIssueSeverity;
use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Exceptions\Treasury\PropertyMutationException;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies a validated property mutation in one transaction. Cancela lines
 * soft-delete their fiscal year's live records and owners first; Inscribe
 * lines then create the new ones, carrying the paired cancelled record's
 * paid/settled status over and moving its assessments to the new record, so
 * invoices and agreements issued before the change still settle the right year.
 *
 * Every row touched is written to `property_mutation_effects` (what annulling
 * replays) and every activity logged carries the mutation id.
 */
class PropertyMutationApplier
{
    private ?string $currentLineId = null;

    public function __construct(
        protected PropertyMutationValidator $validator,
    ) {}

    /**
     * @throws PropertyMutationException
     */
    public function apply(
        PropertyMutation $mutation,
        PrivateUser $user,
        bool $warningsAcknowledged,
        ?CarbonInterface $now = null,
    ): PropertyMutation {
        $now ??= Carbon::now();
        $this->currentLineId = null;

        try {
            return AuditContext::scope(
                ['property_mutation_id' => $mutation->id, 'property_mutation_consecutive' => $mutation->consecutive],
                fn (): PropertyMutation => DB::transaction(
                    fn (): PropertyMutation => $this->applyLocked($mutation, $user, $warningsAcknowledged, $now),
                ),
            );
        } catch (PropertyMutationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Applying a property mutation failed; nothing was changed.', [
                'property_mutation_id' => $mutation->id,
                'property_mutation_consecutive' => $mutation->consecutive,
                'property_mutation_line_id' => $this->currentLineId,
                'exception' => $e,
            ]);

            throw $e;
        }
    }

    protected function applyLocked(
        PropertyMutation $mutation,
        PrivateUser $user,
        bool $warningsAcknowledged,
        CarbonInterface $now,
    ): PropertyMutation {
        $mutation = PropertyMutation::query()->whereKey($mutation->id)->lockForUpdate()->firstOrFail();

        if (! $mutation->isDraft()) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.not_draft');
        }

        $mutation->load(['lines.owners', 'issues']);

        // Serialize with other mutations, settlements and imports touching the same properties.
        Property::withTrashed()
            ->whereIn('cadastral_code', $mutation->lines->pluck('cadastral_code'))
            ->lockForUpdate()
            ->get();

        $this->assertApplicable($mutation, $warningsAcknowledged, $now);

        $effectCount = 0;
        $cancelledByYear = [];

        // Cancellations first, so an Inscribe line finds its year cleared and can take over what its paired Cancela removed.
        $orderedLines = $mutation->lines->sortBy(fn (PropertyMutationLine $line): array => [
            $line->operation === PropertyMutationOperation::CANCEL ? 0 : 1,
            $line->position,
        ]);

        foreach ($orderedLines as $line) {
            $this->currentLineId = $line->id;
            $yearKey = $this->validator->yearKey($line);

            if ($line->operation === PropertyMutationOperation::CANCEL) {
                [$cancelledByYear[$yearKey], $effects] = $this->cancelLine($line);
            } else {
                $effects = $this->inscribeLine($line, $cancelledByYear[$yearKey] ?? collect());
            }

            $effectCount += $effects;
        }

        $this->currentLineId = null;

        $mutation->issues()
            ->where('severity', PropertyMutationIssueSeverity::WARNING)
            ->update(['acknowledged_at' => $now]);

        $mutation->status = PropertyMutationStatus::APPLIED;
        $mutation->applied_by = $user->id;
        $mutation->applied_at = $now;
        $mutation->save();

        activity('treasury')
            ->performedOn($mutation)
            ->causedBy($user)
            ->event('applied')
            ->withProperties([
                'property_mutation_id' => $mutation->id,
                'property_mutation_consecutive' => $mutation->consecutive,
                'lines' => $mutation->lines->count(),
                'effects' => $effectCount,
                'acknowledged_warnings' => $mutation->issues->where('severity', PropertyMutationIssueSeverity::WARNING)->count(),
            ])
            ->log("Mutación predial #{$mutation->consecutive} aplicada");

        return $mutation;
    }

    /**
     * Re-validates under the lock and refuses unless the result is exactly what
     * the user reviewed: no errors, the same issues as the stored validation,
     * no line's record changed since then, and the warnings acknowledged.
     *
     * @throws PropertyMutationException
     */
    protected function assertApplicable(PropertyMutation $mutation, bool $warningsAcknowledged, CarbonInterface $now): void
    {
        if ($mutation->validated_at === null) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.not_validated');
        }

        $validation = $this->validator->validate($mutation, $now);

        if ($validation->hasErrors()) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.has_errors', [
                'count' => count($validation->errors()),
            ]);
        }

        $storedKeys = $mutation->issues
            ->map(fn (PropertyMutationIssue $issue): string => implode('|', [
                $issue->severity->value, $issue->line_id ?? '-', $issue->code, $issue->message,
            ]))
            ->sort()
            ->values()
            ->all();

        if ($storedKeys !== $validation->keys()) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.issues_changed');
        }

        foreach ($mutation->lines as $line) {
            $fingerprint = $validation->fingerprints[$line->id];

            if ($fingerprint['record_id'] !== $line->expected_record_id
                || $fingerprint['updated_at'] !== $line->expected_record_updated_at?->toIso8601String()) {
                throw new PropertyMutationException('exceptions.private.treasury.property_mutation.record_changed', [
                    'line' => $line->position,
                    'code' => $line->cadastral_code,
                    'year' => $line->fiscal_year,
                ]);
            }
        }

        if ($validation->warnings() !== [] && ! $warningsAcknowledged) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.warnings_not_acknowledged');
        }
    }

    /**
     * Soft-deletes the year's live records and owners.
     *
     * @return array{0: Collection<int, PropertyRecord>, 1: int} The cancelled records and the number of effects recorded
     */
    protected function cancelLine(PropertyMutationLine $line): array
    {
        $effects = 0;
        $property = Property::withTrashed()->firstWhere('cadastral_code', $line->cadastral_code);
        $cancelledRecords = $this->validator->liveRecords($property, $line->fiscal_year);

        // Per model (not a bulk query) so each change reaches the audit trail.
        foreach ($cancelledRecords as $record) {
            $record->delete();
            $effects += $this->recordEffect($line, PropertyMutationEffectAction::CANCELLED, $record);
        }

        foreach ($property->owners()->inYear($line->fiscal_year)->get() as $owner) {
            $owner->delete();
            $effects += $this->recordEffect($line, PropertyMutationEffectAction::CANCELLED, $owner);
        }

        $line->property_id = $property->id;
        $line->save();

        return [$cancelledRecords, $effects];
    }

    /**
     * Inscribes the line's record and owners, taking over the status and
     * assessments of the records its paired Cancela line removed.
     *
     * @param  Collection<int, PropertyRecord>  $cancelledRecords
     * @return int The number of effects recorded
     */
    protected function inscribeLine(PropertyMutationLine $line, Collection $cancelledRecords): int
    {
        $effects = 0;
        $property = Property::withTrashed()->firstWhere('cadastral_code', $line->cadastral_code);

        if ($property === null) {
            $property = new Property;
            $property->cadastral_code = $line->cadastral_code;
            $property->save();
            $effects += $this->recordEffect($line, PropertyMutationEffectAction::PROPERTY_CREATED, $property);
        } elseif ($property->trashed()) {
            $property->restore();
            $effects += $this->recordEffect($line, PropertyMutationEffectAction::PROPERTY_RESTORED, $property);
        }

        $record = $this->inscribeRecord($property, $line, $cancelledRecords->first());
        $effects += $this->recordEffect($line, PropertyMutationEffectAction::INSCRIBED, $record);

        foreach ($line->owners as $lineOwner) {
            $owner = $this->inscribeOwner($property, $line, $lineOwner);
            $effects += $this->recordEffect($line, PropertyMutationEffectAction::INSCRIBED, $owner);
        }

        $effects += $this->repointAssessments($line, $cancelledRecords, $record);

        $line->property_id = $property->id;
        $line->save();

        return $effects;
    }

    protected function inscribeRecord(Property $property, PropertyMutationLine $line, ?PropertyRecord $cancelled): PropertyRecord
    {
        $record = new PropertyRecord([
            'fiscal_year' => $line->fiscal_year,
            'address' => $line->address,
            'appraisal_value' => $line->appraisal_value,
            'stratum' => $line->stratum,
            'hectares' => $line->hectares,
            'square_meters' => $line->square_meters,
            'built_area' => $line->built_area,
            'property_type_id' => $line->property_type_id,
            'economic_destination_code' => $line->economic_destination_code,
            'economic_destination_id' => $line->economic_destination_id,
        ]);

        if ($cancelled !== null) {
            $record->paid_at = $cancelled->paid_at;
            $record->settled_at = $cancelled->settled_at;
            $record->settled_by_type = $cancelled->settled_by_type;
            $record->settled_by_id = $cancelled->settled_by_id;

            if ($this->validator->carriesRatePerMille($cancelled, $line)) {
                $record->rate_per_mille = $cancelled->rate_per_mille;
            }
        }

        $record->property()->associate($property);
        $record->save();

        return $record;
    }

    protected function inscribeOwner(Property $property, PropertyMutationLine $line, PropertyMutationLineOwner $lineOwner): PropertyOwner
    {
        $owner = new PropertyOwner;
        $owner->forceFill([
            'fiscal_year' => $line->fiscal_year,
            'order' => $lineOwner->order,
            'total' => $line->owners->count(),
            'name' => $lineOwner->name,
            'identification_type' => $lineOwner->identification_type,
            'identification_number' => $lineOwner->identification_number,
            'is_main' => $lineOwner->is_main,
        ]);
        $owner->property()->associate($property);
        $owner->save();

        return $owner;
    }

    /**
     * Payments resolve the records to mark paid through their assessments'
     * `record_id` (see PaymentReconciliationService), which skips soft-deleted
     * records; without this an invoice issued before the change would mark the
     * cancelled record paid and leave the new one outstanding.
     *
     * @param  Collection<int, PropertyRecord>  $cancelledRecords
     * @return int The number of effects recorded
     */
    protected function repointAssessments(PropertyMutationLine $line, Collection $cancelledRecords, PropertyRecord $record): int
    {
        $effects = 0;

        $assessments = Assessment::query()
            ->whereIn('record_id', $cancelledRecords->pluck('id'))
            ->get();

        foreach ($assessments as $assessment) {
            $fromRecordId = $assessment->record_id;
            $assessment->record_id = $record->id;
            $assessment->save();
            $effects += $this->recordEffect($line, PropertyMutationEffectAction::ASSESSMENT_REPOINTED, $assessment, $fromRecordId);
        }

        return $effects;
    }

    protected function recordEffect(
        PropertyMutationLine $line,
        PropertyMutationEffectAction $action,
        Model $subject,
        ?string $fromRecordId = null,
    ): int {
        $line->effects()->create([
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'from_record_id' => $fromRecordId,
        ]);

        return 1;
    }
}
