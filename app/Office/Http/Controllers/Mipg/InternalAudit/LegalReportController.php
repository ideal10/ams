<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\ReportFrequency;
use App\Office\Models\Mipg\InternalAudit\LegalReport;
use App\Office\Models\Mipg\InternalAudit\LegalReportKind;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\InternalAudit\InternalAuditFiles;
use App\Office\Services\Mipg\InternalAudit\LegalReportCalendar;
use App\Office\Services\Mipg\InternalAudit\LegalReportCatalog;
use App\Office\Services\Mipg\InternalAudit\LegalReportWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MECI > Informes de Ley.
 */
class LegalReportController extends Controller
{
    public function index(Request $request, LegalReportCatalog $reports): Response
    {
        $year = self::year($request);

        return Inertia::render('mipg/internal-audit/legal-reports/Index', [
            'year' => $year,
            'reports' => $reports->year($year),
            'kinds' => $reports->kinds(),
            'frequencies' => ReportFrequency::labels(),
            'today' => ArchiveClock::today(),
            'maxUploads' => ArchiveStorage::maxUploads(),
        ]);
    }

    public function excel(Request $request, LegalReportCatalog $reports): StreamedResponse
    {
        $year = self::year($request);

        return ArchiveSpreadsheet::download($reports->spreadsheet($year), "informes_de_ley_{$year}.xlsx");
    }

    public function plan(Request $request, LegalReportWriter $writer): JsonResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2020,2100']], attributes: ['year' => 'año'])['year'];
        $added = $writer->plan($year);

        return response()->json(['message' => $added === 0 ? "El calendario de {$year} ya está completo." : "Informes agregados a {$year}: {$added}. Revise las fechas."]);
    }

    public function store(Request $request, LegalReportWriter $writer): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', 'integer'], 'period' => ['required', 'string', 'max:100'], 'due_on' => ['required', 'date_format:Y-m-d']], attributes: ['kind' => 'informe', 'period' => 'periodo', 'due_on' => 'fecha límite']);
        $writer->add((int) $data['kind'], trim($data['period']), $data['due_on']);

        return response()->json(['message' => 'Informe agregado.']);
    }

    public function update(Request $request, LegalReport $report, LegalReportWriter $writer): JsonResponse
    {
        $data = $request->validate(['due_on' => ['nullable', 'date_format:Y-m-d'], 'not_applicable_reason' => ['nullable', 'string', 'max:500']], attributes: ['due_on' => 'fecha límite', 'not_applicable_reason' => 'por qué no aplica']);
        $writer->change($report, $data['due_on'] ?? null, trim((string) ($data['not_applicable_reason'] ?? '')));

        return response()->json(['message' => 'Informe guardado.']);
    }

    public function destroy(LegalReport $report, LegalReportWriter $writer): JsonResponse
    {
        $writer->delete($report);

        return response()->json(['message' => 'Informe quitado del calendario.']);
    }

    public function deliver(Request $request, LegalReport $report, LegalReportWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'done_on' => ['required', 'date_format:Y-m-d'], 'url' => ['nullable', 'url:http,https', 'max:500'], 'notes' => ['nullable', 'string', 'max:1000'], ...InternalAuditFiles::rules(),
        ], attributes: ['done_on' => 'fecha', 'url' => 'dirección', 'notes' => 'observaciones']);
        $writer->deliver($report, $data['done_on'], (string) ($data['url'] ?? ''), trim((string) ($data['notes'] ?? '')), $request->file('files', []));

        return response()->json(['message' => 'Informe presentado.']);
    }

    public function reopen(LegalReport $report, LegalReportWriter $writer): JsonResponse
    {
        $writer->reopen($report);

        return response()->json(['message' => 'El informe quedó pendiente otra vez.']);
    }

    public function document(Request $request, LegalReport $report, string $document, InternalAuditFiles $files): StreamedResponse
    {
        return $files->serve($report->documents()->findOrFail($document), $request->boolean('download'));
    }

    public function storeKind(Request $request, LegalReportWriter $writer): JsonResponse
    {
        $kind = $writer->saveKind(null, $this->kind($request));

        return response()->json(['message' => "Informe {$kind->number} agregado al catálogo."]);
    }

    public function updateKind(Request $request, LegalReportKind $kind, LegalReportWriter $writer): JsonResponse
    {
        $writer->saveKind($kind, $this->kind($request));

        return response()->json(['message' => 'Catálogo guardado. Los informes que ya están en un calendario no cambian de fecha.']);
    }

    /**
     * @return array{name: string, legal_basis: string, addressee: string, frequency: string, due_days: list<string>, is_published: bool, notes: string, is_active: bool}
     */
    private function kind(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'], 'legal_basis' => ['nullable', 'string', 'max:300'], 'addressee' => ['nullable', 'string', 'max:200'], 'frequency' => ['required', Rule::enum(ReportFrequency::class)],
            'due_days' => ['present', 'array', 'list', 'max:4'], 'due_days.*' => ['nullable', 'regex:'.LegalReportCalendar::DAY], 'is_published' => ['required', 'boolean'], 'notes' => ['nullable', 'string', 'max:500'], 'is_active' => ['required', 'boolean'],
        ], ['due_days.*.regex' => 'Escriba el día como mes-día, por ejemplo 02-28, o 03-V3 para el tercer viernes de marzo.'], [
            'name' => 'nombre', 'legal_basis' => 'norma', 'addressee' => 'destinatario', 'frequency' => 'frecuencia', 'is_published' => 'se publica', 'notes' => 'observaciones', 'is_active' => 'estado',
        ]);

        return [
            'name' => trim($data['name']), 'legal_basis' => trim((string) ($data['legal_basis'] ?? '')), 'addressee' => trim((string) ($data['addressee'] ?? '')), 'frequency' => $data['frequency'],
            'due_days' => array_map(fn (?string $day): string => (string) $day, $data['due_days']), 'is_published' => (bool) $data['is_published'], 'notes' => trim((string) ($data['notes'] ?? '')), 'is_active' => (bool) $data['is_active'],
        ];
    }

    private static function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 2020 && $year <= 2100 ? $year : ArchiveClock::now()->year;
    }
}
