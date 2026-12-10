<?php

namespace App\Admin\Services\PropertyHealth;

use App\Admin\Models\AdminUser;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Findings a reviewer decided to leave alone. A dismissal hides a finding from
 * the counts and lists without touching any property data; it keeps who
 * dismissed it, why, and a fingerprint of the evidence at that moment so the
 * dismissed list can show when the row has changed since.
 */
class DismissalStore
{
    /**
     * @return list<string> Subject ids dismissed for a check.
     */
    public static function subjectIds(string $checkKey): array
    {
        return DB::table('property_repair_dismissals')->where('check_key', $checkKey)->pluck('subject_id')->all();
    }

    /**
     * @param  array<string, mixed>  $evidence
     */
    public static function fingerprint(array $evidence): string
    {
        return hash('sha256', json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $evidence
     *
     * @throws ValidationException
     */
    public function dismiss(string $checkKey, string $subjectType, string $subjectId, string $reason, AdminUser $admin, array $evidence): void
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < RepairRunner::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages([
                'reason' => 'Say why this is fine to leave (at least '.RepairRunner::MIN_REASON_LENGTH.' characters).',
            ]);
        }

        DB::table('property_repair_dismissals')->updateOrInsert(
            ['check_key' => $checkKey, 'subject_type' => $subjectType, 'subject_id' => $subjectId],
            [
                'fingerprint' => self::fingerprint($evidence),
                'reason' => $reason,
                'admin_id' => $admin->getKey(),
                'admin_name' => $admin->name,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    public function restore(string $checkKey, string $subjectId): void
    {
        DB::table('property_repair_dismissals')->where('check_key', $checkKey)->where('subject_id', $subjectId)->delete();
    }

    /**
     * Adds a `dismissal` entry (who, why, when, and whether the evidence has
     * changed since) to each finding of a page of dismissed findings.
     */
    public function annotate(string $checkKey, LengthAwarePaginator $findings): LengthAwarePaginator
    {
        $rows = DB::table('property_repair_dismissals')
            ->where('check_key', $checkKey)
            ->whereIn('subject_id', collect($findings->items())->pluck('subject_id')->all())
            ->get()
            ->keyBy('subject_id');

        return $findings->through(function (array $finding) use ($rows) {
            $row = $rows->get($finding['subject_id']);

            return $finding + ['dismissal' => $row === null ? null : [
                'reason' => $row->reason,
                'admin_name' => $row->admin_name,
                'created_at' => $row->created_at,
                'changed_since' => $row->fingerprint !== self::fingerprint($finding['evidence']),
            ]];
        });
    }
}
