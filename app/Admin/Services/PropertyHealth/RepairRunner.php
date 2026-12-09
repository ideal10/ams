<?php

namespace App\Admin\Services\PropertyHealth;

use App\Admin\Models\AdminUser;
use App\Admin\Models\PropertyRepairRun;
use App\Models\Concerns\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Previews and applies repair actions on the current tenant's database.
 *
 * Tenancy must already be initialized. Nothing is written unless the reviewer
 * gives a reason and types the token of the exact changes they previewed, and
 * the whole run (data, snapshots, run row) commits or rolls back together.
 */
class RepairRunner
{
    public const MIN_REASON_LENGTH = 10;

    /**
     * Runs the action and rolls everything back, returning what it did.
     *
     * @param  array<string, mixed>  $params
     */
    public function preview(RepairAction $action, array $params): RepairPreview
    {
        DB::beginTransaction();

        try {
            $writer = new RowWriter;
            $summary = $action->apply($params, $writer);

            return new RepairPreview($writer->changes(), $summary);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @param  array<string, mixed>  $params
     *
     * @throws ValidationException
     */
    public function apply(RepairAction $action, array $params, AdminUser $admin, string $reason, string $confirmation): PropertyRepairRun
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages([
                'reason' => 'Explain why this correction is needed (at least '.self::MIN_REASON_LENGTH.' characters).',
            ]);
        }

        return DB::transaction(function () use ($action, $params, $admin, $reason, $confirmation) {
            $run = PropertyRepairRun::create([
                'admin_id' => $admin->getKey(),
                'admin_name' => $admin->name,
                'action_key' => $action->key(),
                'reason' => $reason,
                'status' => PropertyRepairRun::STATUS_APPLIED,
            ]);

            $writer = new RowWriter($run->id);

            $summary = AuditContext::scope(
                ['repair_run_id' => $run->id, 'admin_id' => $admin->getKey(), 'admin_name' => $admin->name, 'reason' => $reason],
                fn () => $action->apply($params, $writer),
            );

            $preview = new RepairPreview($writer->changes(), $summary);

            if ($preview->isEmpty()) {
                throw ValidationException::withMessages(['confirmation' => 'This correction would not change anything.']);
            }

            if (! hash_equals($preview->token(), strtoupper(trim($confirmation)))) {
                throw ValidationException::withMessages([
                    'confirmation' => 'The confirmation token does not match. The data may have changed since the preview: preview it again.',
                ]);
            }

            $run->update(['summary' => $summary + ['changes' => $preview->countsByTable()]]);

            activity('property_repair')
                ->causedBy($admin)
                ->performedOn($run)
                ->withProperties(['action' => $action->key(), 'reason' => $reason, 'changes' => $preview->countsByTable()])
                ->log('Property repair applied');

            return $run;
        });
    }
}
