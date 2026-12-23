<?php

namespace Tests\Office\Feature\DocumentManagement\Concerns;

use App\Office\Models\DocumentManagement\RetentionSchedule;
use App\Office\Services\DocumentManagement\RetentionScheduleWriter;
use App\Office\Services\DocumentManagement\RetentionSeriesRow;
use Closure;
use Illuminate\Support\Collection;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

/**
 * What the archive tests start from. Today is 2026-12-22 in Colombia.
 */
trait BuildsArchive
{
    protected const string TODAY = '2026-12-22';

    protected function startOfArchive(): void
    {
        $this->enableDocumentManagement();
        $this->travelTo('2026-12-22 15:00:00');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function seriesRow(array $changes = []): array
    {
        return [
            'dependency_code' => 2, 'office_code' => '110', 'series_code' => '05', 'series_name' => 'CONTRATOS', 'subseries_code' => '01', 'subseries_name' => 'Contratos de obra',
            'document_types' => ['Estudios previos', 'Contrato'], 'support' => 'hybrid', 'management_years' => 2, 'central_years' => 3, 'disposition' => 'S', 'procedure' => 'Muestra del 10%',
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function scheduleHeader(array $changes = []): array
    {
        return [
            'name' => 'TRD 2026', 'approval_act' => 'Acta 1', 'approval_date' => '2026-01-10', 'validation_act' => 'Acta 2', 'validation_date' => '2026-02-10',
            'registry_number' => null, 'registry_date' => null, 'notes' => null, ...$changes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     * @param  array<string, mixed>  $header
     */
    protected function draftSchedule(?array $rows = null, array $header = []): RetentionSchedule
    {
        return app(RetentionScheduleWriter::class)->create(self::scheduleHeader($header), RetentionSeriesRow::list($rows ?? [self::seriesRow()]))->refresh();
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     */
    protected function currentSchedule(?array $rows = null, string $from = '2026-04-01'): RetentionSchedule
    {
        $schedule = $this->draftSchedule($rows);
        app(RetentionScheduleWriter::class)->activate($schedule, $from);

        return $schedule->refresh();
    }

    protected function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail("Expected: {$message}");
    }

    /**
     * What the last entry of the audit trail says changed.
     *
     * @return Collection<string, mixed>
     */
    protected function lastAudit(): Collection
    {
        return Activity::query()->latest('id')->firstOrFail()->attribute_changes;
    }
}
