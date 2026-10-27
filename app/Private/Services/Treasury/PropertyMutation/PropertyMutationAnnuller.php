<?php

namespace App\Private\Services\Treasury\PropertyMutation;

use App\Models\Concerns\AuditContext;
use App\Private\Enums\Treasury\PropertyMutationEffectAction;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Exceptions\Treasury\PropertyMutationException;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reverses an applied property mutation by replaying its effects ledger
 * backwards: assessments go back to their original records, inscribed rows are
 * soft-deleted and cancelled rows restored. Refused when something happened
 * on top of the inscribed data since it was applied (a payment, a settlement,
 * a document issued, a later mutation or import), since undoing it would
 * silently orphan that work.
 */
class PropertyMutationAnnuller
{
    /**
     * @throws PropertyMutationException
     */
    public function annul(PropertyMutation $mutation, PrivateUser $user, ?CarbonInterface $now = null): PropertyMutation
    {
        $now ??= Carbon::now();

        try {
            return AuditContext::scope(
                ['property_mutation_id' => $mutation->id, 'property_mutation_consecutive' => $mutation->consecutive],
                fn (): PropertyMutation => DB::transaction(fn (): PropertyMutation => $this->annulLocked($mutation, $user, $now)),
            );
        } catch (PropertyMutationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Annulling a property mutation failed; nothing was changed.', [
                'property_mutation_id' => $mutation->id,
                'property_mutation_consecutive' => $mutation->consecutive,
                'exception' => $e,
            ]);

            throw $e;
        }
    }

    /**
     * Why the mutation cannot be annulled, one human-readable reason per
     * blocking row; empty when it can.
     *
     * @return list<string>
     */
    public function blockers(PropertyMutation $mutation): array
    {
        if ($mutation->status !== PropertyMutationStatus::APPLIED) {
            return [__('exceptions.private.treasury.property_mutation.not_applied')];
        }

        return $this->blockersFor($mutation, $this->effects($mutation));
    }

    protected function annulLocked(PropertyMutation $mutation, PrivateUser $user, CarbonInterface $now): PropertyMutation
    {
        $mutation = PropertyMutation::query()->whereKey($mutation->id)->lockForUpdate()->firstOrFail();

        if ($mutation->status !== PropertyMutationStatus::APPLIED) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.not_applied');
        }

        $mutation->load('lines');

        Property::withTrashed()
            ->whereIn('cadastral_code', $mutation->lines->pluck('cadastral_code'))
            ->lockForUpdate()
            ->get();

        $effects = $this->effects($mutation);
        $blockers = $this->blockersFor($mutation, $effects);

        if ($blockers !== []) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.annul_blocked', [
                'reasons' => implode(' ', $blockers),
            ]);
        }

        foreach ($effects as $effect) {
            $this->reverse($effect);
        }

        $mutation->status = PropertyMutationStatus::ANNULLED;
        $mutation->annulled_by = $user->id;
        $mutation->annulled_at = $now;
        $mutation->save();

        activity('treasury')
            ->performedOn($mutation)
            ->causedBy($user)
            ->event('annulled')
            ->withProperties([
                'property_mutation_id' => $mutation->id,
                'property_mutation_consecutive' => $mutation->consecutive,
                'effects' => $effects->count(),
            ])
            ->log("Mutación predial #{$mutation->consecutive} anulada");

        return $mutation;
    }

    /**
     * The mutation's effects, newest first: the order they must be reversed in.
     *
     * @return Collection<int, PropertyMutationEffect>
     */
    protected function effects(PropertyMutation $mutation): Collection
    {
        return $mutation->effects()
            ->with(['subject', 'line'])
            ->reorder()
            ->orderByDesc('property_mutation_effects.id')
            ->get();
    }

    /**
     * @param  Collection<int, PropertyMutationEffect>  $effects
     * @return list<string>
     */
    protected function blockersFor(PropertyMutation $mutation, Collection $effects): array
    {
        $blockers = [];
        $appliedAt = $mutation->applied_at;
        $inscribedRecordIds = [];

        foreach ($effects as $effect) {
            $subject = $effect->subject;
            $params = ['line' => $effect->line->position, 'code' => $effect->line->cadastral_code, 'year' => $effect->line->fiscal_year];
            $blocker = fn (string $reason) => __('exceptions.private.treasury.property_mutation.annul_blockers.'.$reason, $params);

            if ($subject === null) {
                $blockers[] = $blocker('missing_row');

                continue;
            }

            if ($effect->action !== PropertyMutationEffectAction::INSCRIBED) {
                continue;
            }

            if ($subject->trashed()) {
                $blockers[] = $blocker($subject instanceof PropertyOwner ? 'owner_superseded' : 'record_superseded');

                continue;
            }

            if ($subject instanceof PropertyRecord) {
                $inscribedRecordIds[] = $subject->id;

                if ($subject->paid_at !== null && $subject->paid_at->greaterThan($appliedAt)) {
                    $blockers[] = $blocker('record_paid');
                }

                if ($subject->settled_at !== null && $subject->settled_at->greaterThan($appliedAt)) {
                    $blockers[] = $blocker('record_settled');
                }
            }
        }

        $documentedAssessment = Assessment::query()
            ->whereIn('record_id', $inscribedRecordIds)
            ->where('created_at', '>', $appliedAt)
            ->where(fn ($query) => $query
                ->whereNotNull('assessable_id')
                ->orWhereExists(fn ($exists) => $exists
                    ->from('property_tax_assessments_documents')
                    ->whereColumn('property_tax_assessments_documents.assessment_id', 'property_tax_assessments.id')))
            ->first();

        if ($documentedAssessment !== null) {
            $blockers[] = __('exceptions.private.treasury.property_mutation.annul_blockers.documents_issued', [
                'year' => $documentedAssessment->fiscal_year,
            ]);
        }

        return array_values(array_unique($blockers));
    }

    protected function reverse(PropertyMutationEffect $effect): void
    {
        $subject = $effect->subject;

        match ($effect->action) {
            PropertyMutationEffectAction::ASSESSMENT_REPOINTED => $this->repointBack($subject, $effect->from_record_id),
            PropertyMutationEffectAction::INSCRIBED,
            PropertyMutationEffectAction::PROPERTY_CREATED,
            PropertyMutationEffectAction::PROPERTY_RESTORED => $subject->delete(),
            PropertyMutationEffectAction::CANCELLED => $subject->restore(),
        };
    }

    protected function repointBack(Assessment $assessment, string $recordId): void
    {
        $assessment->record_id = $recordId;
        $assessment->save();
    }
}
