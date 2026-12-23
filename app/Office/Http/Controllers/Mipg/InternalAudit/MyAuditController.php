<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Services\Mipg\InternalAudit\AuditLetter;
use App\Office\Services\Mipg\InternalAudit\AuditReportContent;
use App\Office\Services\Mipg\InternalAudit\FindingWriter;
use App\Office\Services\Mipg\InternalAudit\ImprovementPlanCatalog;
use App\Office\Services\Mipg\InternalAudit\ImprovementPlanWriter;
use App\Office\Services\Mipg\InternalAudit\InformationRequestWriter;
use App\Office\Services\Mipg\InternalAudit\InternalAuditAccess;
use App\Office\Services\Mipg\InternalAudit\InternalAuditFiles;
use App\Office\Services\Mipg\InternalAudit\InternalAuditWriter;
use App\Office\Services\Mipg\InternalAudit\MyAuditCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MECI > Mis Auditorías: what the person signed in answers for. Anything else
 * answers 404.
 */
class MyAuditController extends Controller
{
    public function index(MyAuditCatalog $audits, ImprovementPlanCatalog $plans, InternalAuditAccess $access): Response
    {
        return Inertia::render('mipg/internal-audit/my-audits/Index', ['audits' => $audits->all(), 'plans' => $plans->mine(), 'notice' => $access->notice()]);
    }

    public function show(string $audit, MyAuditCatalog $audits): Response
    {
        return Inertia::render('mipg/internal-audit/my-audits/Show', ['audit' => $audits->detail($audits->find($audit))]);
    }

    public function signRepresentation(string $audit, MyAuditCatalog $audits, InternalAuditWriter $writer): JsonResponse
    {
        $writer->signRepresentation($audits->find($audit));

        return response()->json(['message' => 'Carta de representación firmada.']);
    }

    public function answerRequest(Request $request, string $audit, string $information, MyAuditCatalog $audits, InformationRequestWriter $writer): JsonResponse
    {
        $data = $request->validate(['answer' => ['nullable', 'string', 'max:5000'], ...InternalAuditFiles::rules()], attributes: ['answer' => 'respuesta', 'files' => 'archivos']);
        $writer->answer($audits->find($audit), $information, trim((string) ($data['answer'] ?? '')), $data['files'] ?? []);

        return response()->json(['message' => 'Información entregada.']);
    }

    public function respond(Request $request, string $audit, string $finding, MyAuditCatalog $audits, FindingWriter $writer): JsonResponse
    {
        $data = $request->validate(['is_accepted' => ['required', 'boolean'], 'response' => ['nullable', 'string', 'max:10000'], ...InternalAuditFiles::rules()], attributes: ['is_accepted' => 'si acepta el hallazgo', 'response' => 'respuesta', 'files' => 'archivos']);
        $writer->respond($audits->find($audit), $finding, (bool) $data['is_accepted'], trim((string) ($data['response'] ?? '')), $data['files'] ?? []);

        return response()->json(['message' => 'Respuesta enviada.']);
    }

    /** Begins the improvement plan of the audit. */
    public function openPlan(string $audit, MyAuditCatalog $audits, ImprovementPlanWriter $writer): JsonResponse
    {
        $plan = $writer->openForAudit($audits->find($audit));

        return response()->json(['message' => "Plan {$plan->number} creado. Escriba una acción por cada hallazgo.", 'id' => $plan->number]);
    }

    public function document(Request $request, string $audit, string $document, MyAuditCatalog $audits, InternalAuditFiles $files): StreamedResponse
    {
        return $files->serve($audits->document($audits->find($audit), $document), $request->boolean('download'));
    }

    /** A report already issued. */
    public function report(string $audit, int $version, string $kind, MyAuditCatalog $audits): PdfBuilder
    {
        return AuditReportContent::pdf($audits->find($audit)->reports()->whereNotNull('issued_at')->where('version', $version)->firstOrFail(), $kind === 'detailed');
    }

    public function letter(string $audit, string $letter, MyAuditCatalog $audits): PdfBuilder
    {
        return AuditLetter::from($letter)->pdf($audits->find($audit));
    }
}
