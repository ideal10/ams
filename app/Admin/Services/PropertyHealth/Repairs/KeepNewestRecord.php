<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use App\Admin\Services\PropertyHealth\ProposesRepair;
use App\Admin\Services\PropertyHealth\RowWriter;
use Illuminate\Support\Facades\DB;

/**
 * Keeps one live record for a property year and retires the others. Nothing is
 * lost: assessments of a retired record are moved to the kept one, a paid or
 * settled state is carried over, and the retired rows are only soft-deleted.
 * The kept record is the newest version (the one the application already uses)
 * unless the reviewer picks another.
 */
class KeepNewestRecord implements ProposesRepair
{
    public function key(): string
    {
        return 'records.keep-newest';
    }

    public function proposal(string $subjectType, string $subjectId): array
    {
        [$propertyId, $year] = Subject::propertyYear($subjectId);

        return [
            'label' => 'Keep one record and retire the others',
            'description' => 'The other versions are soft-deleted after their assessments and paid/settled state are moved to the record you keep.',
            'fields' => [[
                'name' => 'keep_record_id',
                'label' => 'Record to keep',
                'type' => 'select',
                'required' => false,
                'help' => 'Leave empty to keep the newest version, which the application already treats as the current one.',
                'options' => array_map(
                    fn (array $record) => ['value' => $record['id'], 'label' => "created {$record['created_at']} - {$record['address']} - appraisal {$record['appraisal_value']}"],
                    self::liveRecords($propertyId, $year),
                ),
            ]],
        ];
    }

    public function apply(array $params, RowWriter $writer): array
    {
        [$propertyId, $year] = Subject::propertyYear((string) ($params['subject_id'] ?? ''));
        $records = self::liveRecords($propertyId, $year);

        if (count($records) < 2) {
            throw Subject::invalid('subject_id', 'This property year has only one live record.');
        }

        $keepId = filled($params['keep_record_id'] ?? null) ? (string) $params['keep_record_id'] : $records[0]['id'];
        $keep = collect($records)->firstWhere('id', $keepId) ?? throw Subject::invalid('keep_record_id', 'That record does not belong to this property year.');
        $carry = [];

        foreach ($records as $record) {
            if ($record['id'] === $keepId) {
                continue;
            }

            foreach (DB::table('property_tax_assessments')->where('record_id', $record['id'])->pluck('id') as $assessmentId) {
                $writer->update('property_tax_assessments', $assessmentId, ['record_id' => $keepId]);
            }

            if ($keep['paid_at'] === null && ! isset($carry['paid_at']) && $record['paid_at'] !== null) {
                $carry['paid_at'] = $record['paid_at'];
            }

            if ($keep['settled_at'] === null && ! isset($carry['settled_at']) && $record['settled_at'] !== null) {
                $carry += ['settled_at' => $record['settled_at'], 'settled_by_type' => $record['settled_by_type'], 'settled_by_id' => $record['settled_by_id']];
            }

            $writer->update('property_records', $record['id'], ['deleted_at' => now()]);
        }

        if ($carry !== []) {
            $writer->update('property_records', $keepId, $carry);
        }

        return ['property_id' => $propertyId, 'fiscal_year' => $year, 'kept' => $keepId, 'retired' => count($records) - 1];
    }

    /**
     * Live records of a property year, newest version first (the application's own tie-break).
     *
     * @return list<array<string, mixed>>
     */
    private static function liveRecords(string $propertyId, int $year): array
    {
        return DB::table('property_records')
            ->where('property_id', $propertyId)
            ->where('fiscal_year', $year)
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')->orderByDesc('updated_at')->orderByDesc('id')
            ->get()
            ->map(fn (object $row) => (array) $row)
            ->all();
    }
}
