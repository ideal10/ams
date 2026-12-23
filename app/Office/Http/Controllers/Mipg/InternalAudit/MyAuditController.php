<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Services\Mipg\InternalAudit\AuditLetter;
use App\Office\Services\Mipg\InternalAudit\InternalAuditAccess;
use App\Office\Services\Mipg\InternalAudit\InternalAuditWriter;
use App\Office\Services\Mipg\InternalAudit\MyAuditCatalog;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * MECI > Mis Auditorías: what the person signed in answers for. Anything else
 * answers 404.
 */
class MyAuditController extends Controller
{
    public function index(MyAuditCatalog $audits, InternalAuditAccess $access): Response
    {
        return Inertia::render('mipg/internal-audit/my-audits/Index', ['audits' => $audits->all(), 'notice' => $access->notice()]);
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

    public function letter(string $audit, string $letter, MyAuditCatalog $audits): PdfBuilder
    {
        return AuditLetter::from($letter)->pdf($audits->find($audit));
    }
}
