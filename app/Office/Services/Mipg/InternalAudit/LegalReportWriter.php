<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ReportFrequency;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\LegalReport;
use App\Office\Models\Mipg\InternalAudit\LegalReportKind;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Writes the catalog and the calendar of the reports of the law. The head of
 * internal control plans them, and any auditor delivers them.
 *
 * @phpstan-type Kind array{name: string, legal_basis: string, addressee: string, frequency: string, due_days: list<string>, is_published: bool, notes: string, is_active: bool}
 */
class LegalReportWriter
{
    public function __construct(private InternalAuditAccess $access, private InternalAuditFiles $files) {}

    /**
     * Adds the reports of a year that are not there. The first time it also
     * writes the catalog.
     *
     * @return int how many were added
     *
     * @throws InternalAuditException
     */
    public function plan(int $year): int
    {
        $this->access->assertDirects();

        return DB::transaction(function () use ($year): int {
            $kinds = LegalReportKind::query()->orderBy('number')->lockForUpdate()->get();

            if ($kinds->isEmpty()) {
                foreach (LegalReportCalendar::defaults() as $index => $kind) {
                    $kinds->push(LegalReportKind::create(['number' => $index + 1, ...$kind]));
                }
            }

            $added = 0;

            foreach ($kinds->where('is_active', true) as $kind) {
                foreach ($kind->frequency->periods($year) as $index => $period) {
                    $added += (int) LegalReport::query()->firstOrCreate(
                        ['legal_report_kind_id' => $kind->id, 'year' => $year, 'period' => $period],
                        ['due_on' => LegalReportCalendar::day($year, $kind->due_days[$index] ?? '')],
                    )->wasRecentlyCreated;
                }
            }

            return $added;
        });
    }

    /**
     * @param  Kind  $data
     *
     * @throws InternalAuditException
     */
    public function saveKind(?LegalReportKind $kind, array $data): LegalReportKind
    {
        $this->access->assertDirects();

        return DB::transaction(function () use ($kind, $data): LegalReportKind {
            $kind = $kind === null ? new LegalReportKind(['number' => (int) LegalReportKind::query()->lockForUpdate()->max('number') + 1]) : LegalReportKind::query()->lockForUpdate()->findOrFail($kind->id);
            $periods = count(ReportFrequency::from($data['frequency'])->periods(2000));
            $kind->fill([...$data, 'due_days' => array_slice(array_pad($data['due_days'], $periods, ''), 0, $periods)])->save();

            return $kind;
        });
    }

    /**
     * Adds one by hand, such as those asked for only sometimes.
     *
     * @throws InternalAuditException
     */
    public function add(int $kindNumber, string $period, string $dueOn): LegalReport
    {
        $this->access->assertDirects();

        return DB::transaction(function () use ($kindNumber, $period, $dueOn): LegalReport {
            $report = LegalReport::query()->firstOrCreate(
                ['legal_report_kind_id' => LegalReportKind::query()->where('number', $kindNumber)->lockForUpdate()->firstOrFail()->id, 'year' => (int) substr($dueOn, 0, 4), 'period' => $period],
                ['due_on' => $dueOn],
            );

            return $report->wasRecentlyCreated ? $report : throw new InternalAuditException('legal_report.repeated');
        });
    }

    /**
     * Changes the day it is due, or says that it does not apply.
     *
     * @throws InternalAuditException
     */
    public function change(LegalReport $report, ?string $dueOn, string $notApplicableReason): void
    {
        $this->access->assertDirects();
        $this->pending($report, fn (LegalReport $report) => $report->update(['due_on' => $dueOn, 'not_applicable_reason' => $notApplicableReason]));
    }

    /**
     * @throws InternalAuditException
     */
    public function delete(LegalReport $report): void
    {
        $this->access->assertDirects();
        $this->pending($report, fn (LegalReport $report) => $report->delete());
    }

    /**
     * @param  list<UploadedFile>  $uploads
     *
     * @throws InternalAuditException
     */
    public function deliver(LegalReport $report, string $doneOn, string $url, string $notes, array $uploads): void
    {
        $this->assertAudits();

        if ($doneOn > ArchiveClock::today()) {
            throw new InternalAuditException('future_day');
        }

        $this->files->storing($uploads, fn (array $stored) => $this->pending($report, function (LegalReport $report) use ($doneOn, $url, $notes, $stored): void {
            if ($report->not_applicable_reason !== '') {
                throw new InternalAuditException('legal_report.not_applicable');
            }

            if ($url === '' && ($stored === [] || $report->kind->is_published)) {
                throw new InternalAuditException($report->kind->is_published ? 'legal_report.without_address' : 'legal_report.without_evidence');
            }

            $report->update(['done_on' => $doneOn, 'url' => $url, 'notes' => $notes, 'delivered_by' => $this->access->userId]);
            $this->files->keep($report, $stored);
        }));
    }

    /**
     * Opens a delivered one again, to correct it. Its files go.
     *
     * @throws InternalAuditException
     */
    public function reopen(LegalReport $report): void
    {
        $this->access->assertDirects();

        DB::transaction(function () use ($report): void {
            $report = LegalReport::query()->lockForUpdate()->findOrFail($report->id);

            if ($report->done_on === null) {
                throw new InternalAuditException('legal_report.not_delivered');
            }

            $report->documents->each($this->files->remove(...));
            $report->update(['done_on' => null, 'delivered_by' => null]);
        });
    }

    /**
     * @param  Closure(LegalReport): mixed  $write
     *
     * @throws InternalAuditException
     */
    private function pending(LegalReport $report, Closure $write): void
    {
        DB::transaction(function () use ($report, $write): void {
            $report = LegalReport::query()->with('kind')->lockForUpdate()->findOrFail($report->id);

            if ($report->done_on !== null) {
                throw new InternalAuditException('legal_report.delivered');
            }

            $write($report);
        });
    }

    /**
     * @throws InternalAuditException
     */
    private function assertAudits(): void
    {
        if (! $this->access->audits && ! $this->access->directs) {
            throw new InternalAuditException('only_internal_control');
        }
    }
}
