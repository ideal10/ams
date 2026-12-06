<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationIssue;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationAnnuller;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationIssueData;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Read-only diagnostics for a property mutation: its lines, the stored
 * validation, the effects ledger of an applied one, a fresh re-validation and
 * what would block annulling it. Nothing is written.
 */
class InspectPropertyMutation extends Command
{
    protected $signature = 'treasury:inspect-property-mutation
        {consecutive : The mutation number shown in the UI}
        {--tenant= : Tenant ID the mutation belongs to}';

    protected $description = 'Show a property mutation\'s lines, issues, applied effects and current re-validation without changing anything';

    public function handle(PropertyMutationValidator $validator, PropertyMutationAnnuller $annuller): int
    {
        $tenant = Tenant::find($this->option('tenant'));

        if ($tenant === null) {
            $this->error('Pass an existing tenant with --tenant.');

            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        try {
            $mutation = PropertyMutation::withTrashed()
                ->with(['lines.owners', 'lines.effects', 'issues', 'creator', 'applier', 'annuller'])
                ->firstWhere('consecutive', $this->argument('consecutive'));

            if ($mutation === null) {
                $this->error("Property mutation #{$this->argument('consecutive')} not found.");

                return self::FAILURE;
            }

            $this->summary($mutation);

            $this->newLine();
            $this->info('Lines');
            $this->table(
                ['#', 'Id', 'Operation', 'Cadastral code', 'Year', 'Property', 'Appraisal', 'Owners', 'Expected record'],
                $mutation->lines->map(fn (PropertyMutationLine $line): array => [
                    $line->position, $line->id, $line->operation->value, $line->cadastral_code, $line->fiscal_year,
                    $line->property_id ?? '—', $line->appraisal_value === null ? '—' : MoneyFactory::toDecimalString($line->appraisal_value), $line->owners->count(),
                    $line->expected_record_id ? "{$line->expected_record_id} @ {$line->expected_record_updated_at}" : '—',
                ])->all(),
            );

            $this->newLine();
            $this->info('Stored issues'.($mutation->validated_at ? " (validated {$mutation->validated_at})" : ' (never validated)'));
            $this->table(
                ['Severity', 'Line', 'Code', 'Acknowledged', 'Message'],
                $mutation->issues->map(fn (PropertyMutationIssue $issue): array => [
                    $issue->severity->value, $this->position($mutation, $issue->line_id), $issue->code,
                    $issue->acknowledged_at ?? '—', $issue->message,
                ])->all(),
            );

            $effects = $mutation->lines->flatMap->effects;

            if ($effects->isNotEmpty()) {
                $this->newLine();
                $this->info('Effects ledger (annulling replays it bottom-up)');
                $this->table(
                    ['Id', 'Line', 'Action', 'Subject', 'From record'],
                    $effects->sortBy('id')->map(fn (PropertyMutationEffect $effect): array => [
                        $effect->id, $this->position($mutation, $effect->line_id), $effect->action->value,
                        class_basename(Relation::getMorphedModel($effect->subject_type) ?? $effect->subject_type).' '.$effect->subject_id, $effect->from_record_id ?? '—',
                    ])->values()->all(),
                );
            }

            $this->newLine();
            $this->info('Re-validation against current data');
            $validation = $validator->validate($mutation);
            $this->table(
                ['Severity', 'Line', 'Code', 'Message'],
                array_map(fn (PropertyMutationIssueData $issue): array => [
                    $issue->severity->value, $this->position($mutation, $issue->lineId), $issue->code, $issue->message(),
                ], $validation->issues),
            );

            if ($mutation->status === PropertyMutationStatus::APPLIED) {
                $blockers = $annuller->blockers($mutation);
                $this->newLine();
                $this->info($blockers === [] ? 'Can be annulled.' : 'Annulling is blocked:');
                foreach ($blockers as $blocker) {
                    $this->line(" - {$blocker}");
                }
            }

            return self::SUCCESS;
        } finally {
            tenancy()->end();
        }
    }

    private function summary(PropertyMutation $mutation): void
    {
        $this->table(['Field', 'Value'], [
            ['Id', $mutation->id],
            ['Consecutive', $mutation->consecutive],
            ['Status', $mutation->status->value.($mutation->trashed() ? ' (discarded draft)' : '')],
            ['Proof document', ($mutation->document_filename ?? '—').' → '.($mutation->document_path ?? '—')],
            ['Created', "{$mutation->created_at} by ".($mutation->creator?->name ?? '—')." from {$mutation->ip}"],
            ['Applied', $mutation->applied_at ? "{$mutation->applied_at} by ".($mutation->applier?->name ?? '—') : '—'],
            ['Annulled', $mutation->annulled_at ? "{$mutation->annulled_at} by ".($mutation->annuller?->name ?? '—') : '—'],
            ['Activity log filter', "properties->property_mutation_id = {$mutation->id}"],
        ]);
    }

    private function position(PropertyMutation $mutation, ?string $lineId): string
    {
        return $lineId === null ? '—' : (string) ($mutation->lines->firstWhere('id', $lineId)?->position ?? $lineId);
    }
}
