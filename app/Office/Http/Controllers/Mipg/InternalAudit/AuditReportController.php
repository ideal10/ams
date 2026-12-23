<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\ReportResult;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\InternalAudit\AuditReportContent;
use App\Office\Services\Mipg\InternalAudit\AuditReportWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * MECI > Auditorías: the report of one, executive and detailed.
 */
class AuditReportController extends Controller
{
    public function save(Request $request, InternalAudit $audit, AuditReportWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'strengths' => ['nullable', 'string', 'max:10000'], 'result' => ['nullable', Rule::enum(ReportResult::class)], 'conclusion' => ['nullable', 'string', 'max:10000'], 'benefit' => ['nullable', 'string', 'max:10000'],
            'summaries' => ['nullable', 'array'], 'summaries.*' => ['nullable', 'string', 'max:3000'], 'without_plan_reason' => ['nullable', 'string', 'max:1000'], 'recipients' => ['nullable', 'string', 'max:1000'],
        ], attributes: [
            'strengths' => 'fortalezas', 'result' => 'resultado', 'conclusion' => 'conclusión', 'benefit' => 'beneficio de la auditoría', 'summaries.*' => 'resumen del hallazgo', 'without_plan_reason' => 'por qué no hay plan', 'recipients' => 'destinatarios',
        ]);
        $texts = array_map(fn (string $key): string => trim((string) ($data[$key] ?? '')), array_combine($keys = ['strengths', 'result', 'conclusion', 'benefit', 'without_plan_reason', 'recipients'], $keys));
        $writer->save($audit, [...$texts, 'summaries' => array_map(fn (?string $summary): string => trim((string) $summary), $data['summaries'] ?? [])]);

        return response()->json(['message' => 'Informe guardado.']);
    }

    public function issue(InternalAudit $audit, AuditReportWriter $writer): JsonResponse
    {
        $writer->issue($audit);

        return response()->json(['message' => 'Informe emitido. El auditado lo ve en Mis Auditorías.']);
    }

    public function correct(Request $request, InternalAudit $audit, AuditReportWriter $writer): JsonResponse
    {
        $writer->correct($audit, $request->validate(['reason' => ['required', 'string', 'max:1000']], attributes: ['reason' => 'motivo'])['reason']);

        return response()->json(['message' => 'Corrija la nueva versión y emítala.']);
    }

    public function pdf(InternalAudit $audit, int $version, string $kind): PdfBuilder
    {
        return AuditReportContent::pdf($audit->reports()->where('version', $version)->firstOrFail(), $kind === 'detailed');
    }
}
