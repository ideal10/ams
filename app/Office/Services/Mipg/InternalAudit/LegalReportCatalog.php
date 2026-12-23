<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Models\Mipg\InternalAudit\LegalReport;
use App\Office\Models\Mipg\InternalAudit\LegalReportKind;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * The calendar of a year and the catalog it comes from.
 */
class LegalReportCatalog
{
    /** Days before the due one in which it warns. */
    private const int WARNS = 15;

    private const array STATES = [
        'overdue' => 'Vencido', 'soon' => 'Por vencer', 'pending' => 'Pendiente', 'undated' => 'Sin fecha', 'delivered' => 'Presentado', 'late' => 'Presentado tarde', 'not_applicable' => 'No aplica',
    ];

    /**
     * @return list<array<string, mixed>> the ones without a day at the end
     */
    public function year(int $year): array
    {
        return LegalReport::query()->with(['kind', 'deliverer', 'documents.uploader'])->where('year', $year)->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get()->map(self::row(...))->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function kinds(): array
    {
        return LegalReportKind::query()->orderBy('number')->get()->map(fn (LegalReportKind $kind): array => [
            ...$kind->only(['number', 'name', 'legal_basis', 'addressee', 'due_days', 'is_published', 'notes', 'is_active']), 'frequency' => $kind->frequency->value, 'frequency_label' => $kind->frequency->label(),
        ])->all();
    }

    public function spreadsheet(int $year): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        AuditSheet::fill($spreadsheet->getActiveSheet()->setTitle('Informes'), 'Informes de ley', (string) $year, [
            ['Informe', 45], ['Norma', 40], ['Destinatario', 35], ['Periodo', 28], ['Fecha límite', 12], ['Presentado', 12], ['Estado', 16], ['Publicado en', 45], ['Observaciones', 40],
        ], array_map(fn (array $row): array => [
            $row['name'], $row['legal_basis'], $row['addressee'], $row['period'], AuditSheet::day($row['due_on']), AuditSheet::day($row['done_on']), $row['state_label'], $row['url'], $row['not_applicable_reason'] ?: $row['notes'],
        ], $this->year($year)), [4, 5]);

        return $spreadsheet;
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(LegalReport $report): array
    {
        $state = self::state($report);

        return [
            ...$report->only(['id', 'period', 'url', 'notes', 'not_applicable_reason']), ...$report->kind->only(['name', 'legal_basis', 'addressee', 'is_published']), 'kind_notes' => $report->kind->notes,
            'due_on' => $report->due_on?->toDateString(), 'done_on' => $report->done_on?->toDateString(), 'state' => $state, 'state_label' => self::STATES[$state], 'delivered_by' => $report->deliverer->name ?? '',
            'documents' => $report->documents->map(InternalAuditFiles::row(...))->all(),
        ];
    }

    private static function state(LegalReport $report): string
    {
        $due = $report->due_on?->toDateString();
        $today = ArchiveClock::today();

        return match (true) {
            $report->not_applicable_reason !== '' => 'not_applicable',
            $report->done_on !== null => $due !== null && $report->done_on->toDateString() > $due ? 'late' : 'delivered',
            $due === null => 'undated',
            $due < $today => 'overdue',
            $due <= CarbonImmutable::parse($today)->addDays(self::WARNS)->toDateString() => 'soon',
            default => 'pending',
        };
    }
}
