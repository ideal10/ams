<?php

namespace App\Office\Services\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\RetentionScheduleStatus;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Services\Financiero\FinancieroOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes the versions of the retention table, each change in one transaction
 * with its audit entry.
 */
class RetentionScheduleWriter
{
    /** The series an audit entry lists; a long table says how many are left. */
    private const int AUDITED_SERIES = 100;

    public function __construct(private FinancieroOrganization $organization) {}

    /**
     * @param  array<string, mixed>  $header  RetentionSchedule::HEADER
     * @param  list<RetentionSeriesRow>  $rows
     *
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    public function create(array $header, array $rows): RetentionSchedule
    {
        $names = $this->dependencyNames($rows);

        return DB::transaction(function () use ($header, $rows, $names): RetentionSchedule {
            $schedule = new RetentionSchedule([...$header, 'number' => $this->nextNumber()]);
            $schedule->addAuditChanges(['series' => ['old' => null, 'new' => $this->fitting($this->summary(array_map(fn (RetentionSeriesRow $row): array => $row->toArray(), $rows)))]]);
            $schedule->save();
            $this->writeSeries($schedule, $rows, $names);

            return $schedule;
        });
    }

    /**
     * @param  int  $revision  the one the form was opened with
     * @param  array<string, mixed>  $header
     * @param  list<RetentionSeriesRow>  $rows
     *
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    public function update(RetentionSchedule $schedule, int $revision, array $header, array $rows): void
    {
        $names = $this->dependencyNames($rows);

        DB::transaction(function () use ($schedule, $revision, $header, $rows, $names): void {
            $locked = $this->draft($schedule);

            if ($locked->revision !== $revision) {
                throw new DocumentManagementException('schedule.changed_by_another');
            }

            $before = $this->summary($locked->series->load('documentTypes')->map->toRow()->all());
            $after = $this->summary(array_map(fn (RetentionSeriesRow $row): array => $row->toArray(), $rows));
            $locked->addAuditChanges($before === $after ? [] : ['series' => ['old' => $this->fitting(array_diff($before, $after)), 'new' => $this->fitting(array_diff($after, $before))]]);
            $locked->fill([...$header, 'revision' => $locked->revision + 1])->save();
            $locked->flushAuditChanges();
            $locked->series()->reorder()->delete();
            $this->writeSeries($locked, $rows, $names);
        });
    }

    /**
     * Puts a draft in force from a day on, and closes the version it replaces
     * the day before. It cannot be applied without its validation (Acuerdo
     * AGN 001 de 2024, art. 5.1.2.4).
     *
     * @param  string  $from  Y-m-d
     *
     * @throws DocumentManagementException
     */
    public function activate(RetentionSchedule $schedule, string $from): void
    {
        DB::transaction(function () use ($schedule, $from): void {
            // Locks every version, so two drafts cannot be put in force at once.
            $versions = RetentionSchedule::query()->orderBy('number')->lockForUpdate()->get();
            $draft = $this->draft($schedule);

            if (blank($draft->approval_act) || blank($draft->validation_act) || $draft->validation_date === null) {
                throw new DocumentManagementException('schedule.not_validated');
            }

            if (! $draft->series()->exists()) {
                throw new DocumentManagementException('schedule.without_series');
            }

            if ($from > ArchiveClock::today()) {
                throw new DocumentManagementException('schedule.starts_in_the_future');
            }

            foreach ($versions->where('status', RetentionScheduleStatus::Current) as $current) {
                if ($from <= $current->effective_from->toDateString()) {
                    throw new DocumentManagementException('schedule.starts_before_current', ['date' => $current->effective_from->format('d/m/Y')]);
                }

                $current->update(['status' => RetentionScheduleStatus::Historical, 'effective_until' => CarbonImmutable::parse($from)->subDay()->toDateString()]);
            }

            $draft->update(['status' => RetentionScheduleStatus::Current, 'effective_from' => $from, 'revision' => $draft->revision + 1]);
        });
    }

    /**
     * The registration in the RUSD, which arrives after the version is in
     * force: the only thing an approved version takes.
     */
    public function register(RetentionSchedule $schedule, string $number, string $date): void
    {
        DB::transaction(function () use ($schedule, $number, $date): void {
            $locked = $this->locked($schedule);
            $locked->update(['registry_number' => $number, 'registry_date' => $date, 'revision' => $locked->revision + 1]);
        });
    }

    /**
     * A draft with the series of another version and none of its acts.
     */
    public function duplicate(RetentionSchedule $schedule): RetentionSchedule
    {
        return DB::transaction(function () use ($schedule): RetentionSchedule {
            $source = $this->locked($schedule)->load('series.documentTypes');
            $copy = new RetentionSchedule(['number' => $this->nextNumber(), 'name' => 'Copia de '.mb_substr($source->name, 0, 140)]);
            $copy->addAuditChanges([
                'copied_from' => ['old' => null, 'new' => "{$source->number} - {$source->name}"],
                'series' => ['old' => null, 'new' => $source->series->count()],
            ]);
            $copy->save();

            foreach ($source->series as $series) {
                $twin = $copy->series()->create($series->only($series->getFillable()));
                $twin->documentTypes()->createMany($series->documentTypes->map->only(['position', 'name'])->all());
            }

            return $copy;
        });
    }

    /**
     * @throws DocumentManagementException when it is not a draft
     */
    public function delete(RetentionSchedule $schedule): void
    {
        DB::transaction(function () use ($schedule): void {
            $draft = $this->draft($schedule);
            $draft->addAuditChanges(['series' => ['old' => $this->fitting($this->summary($draft->series->load('documentTypes')->map->toRow()->all())), 'new' => null]]);
            $draft->flushAuditChanges();
            $draft->series()->reorder()->delete();
            $draft->delete();
        });
    }

    private function nextNumber(): int
    {
        return (int) RetentionSchedule::query()->lockForUpdate()->max('number') + 1;
    }

    /**
     * Asked before the transaction, so no row waits for Financiero.
     *
     * @param  list<RetentionSeriesRow>  $rows
     * @return array<int, string>
     *
     * @throws DocumentManagementException|OrganizationUnavailable
     */
    private function dependencyNames(array $rows): array
    {
        $names = array_column($this->organization->dependencies(), 'name', 'code');

        foreach ($rows as $row) {
            if (! isset($names[$row->dependencyCode])) {
                throw new DocumentManagementException('series.dependency_of_code_unknown', ['dependency' => $row->dependencyCode, 'code' => $row->fullCode()]);
            }
        }

        return $names;
    }

    /**
     * @param  list<RetentionSeriesRow>  $rows
     * @param  array<int, string>  $names
     */
    private function writeSeries(RetentionSchedule $schedule, array $rows, array $names): void
    {
        foreach ($rows as $row) {
            $series = $schedule->series()->create([
                'dependency_code' => $row->dependencyCode, 'dependency_name' => $names[$row->dependencyCode], 'office_code' => $row->officeCode,
                'series_code' => $row->seriesCode, 'series_name' => $row->seriesName, 'subseries_code' => $row->subseriesCode, 'subseries_name' => $row->subseriesName,
                'support' => $row->support, 'management_years' => $row->managementYears, 'central_years' => $row->centralYears,
                'disposition' => $row->disposition, 'procedure' => $row->procedure,
            ]);
            $series->documentTypes()->createMany(array_map(fn (string $name, int $index): array => ['position' => $index + 1, 'name' => $name], $row->documentTypes, array_keys($row->documentTypes)));
        }
    }

    /**
     * The series as an audit entry tells them, one line each.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function summary(array $rows): array
    {
        $lines = array_map(fn (array $row): string => implode(' · ', array_filter([
            $row['code'],
            $row['subseries_name'] === '' ? $row['series_name'] : "{$row['series_name']} / {$row['subseries_name']}",
            "{$row['support']}, {$row['management_years']} + {$row['central_years']} años, {$row['disposition']}",
            mb_strimwidth(implode('; ', $row['document_types']), 0, 120, '…'),
            mb_strimwidth($row['procedure'], 0, 120, '…'),
        ])), $rows);
        sort($lines);

        return $lines;
    }

    /**
     * @param  array<string>  $lines
     * @return list<string>
     */
    private function fitting(array $lines): array
    {
        $left = count($lines) - self::AUDITED_SERIES;

        return $left > 0 ? [...array_slice($lines, 0, self::AUDITED_SERIES), "… y {$left} series más"] : array_values($lines);
    }

    /**
     * @throws DocumentManagementException
     */
    private function draft(RetentionSchedule $schedule): RetentionSchedule
    {
        $locked = $this->locked($schedule);

        return $locked->isDraft() ? $locked : throw new DocumentManagementException('schedule.approved');
    }

    private function locked(RetentionSchedule $schedule): RetentionSchedule
    {
        return RetentionSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
    }
}
