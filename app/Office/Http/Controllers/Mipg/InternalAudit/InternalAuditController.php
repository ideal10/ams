<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\ControlAttribute;
use App\Office\Enums\Mipg\InternalAudit\ReportResult;
use App\Office\Enums\Mipg\InternalAudit\Sampling;
use App\Office\Enums\Mipg\InternalAudit\TestKind;
use App\Office\Enums\Mipg\InternalAudit\TestResult;
use App\Office\Http\Controllers\Mipg\DocumentManagement\Neighbors;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\InternalAudit\AuditLetter;
use App\Office\Services\Mipg\InternalAudit\InternalAuditAccess;
use App\Office\Services\Mipg\InternalAudit\InternalAuditCatalog;
use App\Office\Services\Mipg\InternalAudit\InternalAuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * MECI > Auditorías: the audits, who does them and the steps of each one.
 */
class InternalAuditController extends Controller
{
    private const array DAY = ['required', 'date_format:Y-m-d'];

    private const array OPTIONAL_DAY = ['nullable', 'date_format:Y-m-d'];

    public function index(Request $request, InternalAuditCatalog $audits): Response
    {
        $filters = [];

        foreach (['search', 'status', 'year', 'mine'] as $filter) {
            $filters[$filter] = $request->string($filter)->trim()->limit(100, '')->toString();
        }

        return Inertia::render('mipg/internal-audit/audits/Index', [
            'audits' => $audits->search($filters, $request->integer('page', 1)),
            'filters' => $filters,
            'statuses' => AuditStatus::labels(),
            'years' => InternalAudit::query()->distinct()->orderByDesc('year')->pluck('year')->all(),
            'plannable' => $audits->plannable(),
            'auditors' => InternalAuditWriter::auditors(),
        ]);
    }

    public function store(Request $request, InternalAuditWriter $writer): JsonResponse
    {
        $data = $request->validate(['activity' => ['required', 'string', 'size:26'], ...self::teamRules()], attributes: ['activity' => 'auditoría del plan', 'team' => 'equipo']);
        $audit = $writer->open($data['activity'], array_values($data['team']));

        return response()->json(['message' => "Auditoría {$audit->number} abierta.", 'id' => $audit->number]);
    }

    public function show(InternalAudit $audit, InternalAuditCatalog $audits, InternalAuditAccess $access): Response
    {
        return Inertia::render('mipg/internal-audit/audits/Show', [
            'audit' => $audits->detail($audit),
            'neighbors' => Neighbors::of($audit),
            'canWork' => $access->worksOn($audit),
            'ownId' => $access->userId,
            'auditors' => $access->directs ? InternalAuditWriter::auditors() : [],
            'options' => ['controlAttributes' => ControlAttribute::form(), 'testKinds' => TestKind::labels(), 'samplings' => Sampling::labels(), 'results' => TestResult::labels(), 'reportResults' => ReportResult::labels(), 'maxUploads' => ArchiveStorage::maxUploads(), 'today' => ArchiveClock::today()],
        ]);
    }

    public function plan(Request $request, InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:300'],
            'auditee' => ['nullable', 'string', 'max:30'],
            'delegate' => ['nullable', 'string', 'max:30'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'scope' => ['nullable', 'string', 'max:5000'],
            'criteria' => ['nullable', 'string', 'max:10000'],
            'understanding' => ['nullable', 'string', 'max:20000'],
            'period_from' => self::OPTIONAL_DAY,
            'period_until' => self::OPTIONAL_DAY,
            'starts_on' => self::DAY,
            'ends_on' => self::DAY,
            'opening_on' => self::OPTIONAL_DAY,
            'control_threshold' => ['required', 'integer', 'between:1,100'],
        ], attributes: [
            'title' => 'nombre', 'auditee' => 'responsable', 'delegate' => 'delegado', 'objective' => 'objetivo', 'scope' => 'alcance', 'criteria' => 'criterios', 'understanding' => 'conocimiento de la unidad',
            'period_from' => 'periodo desde', 'period_until' => 'periodo hasta', 'starts_on' => 'inicio', 'ends_on' => 'fin', 'opening_on' => 'reunión de apertura', 'control_threshold' => 'calificación mínima del control',
        ]);
        $writer->plan($audit, [
            'title' => $data['title'], 'auditee' => (string) ($data['auditee'] ?? ''), 'delegate' => (string) ($data['delegate'] ?? ''), 'objective' => (string) ($data['objective'] ?? ''), 'scope' => (string) ($data['scope'] ?? ''),
            'criteria' => (string) ($data['criteria'] ?? ''), 'understanding' => (string) ($data['understanding'] ?? ''), 'period_from' => $data['period_from'] ?? null, 'period_until' => $data['period_until'] ?? null,
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'opening_on' => $data['opening_on'] ?? null, 'control_threshold' => (int) $data['control_threshold'],
        ]);

        return response()->json(['message' => 'Planeación guardada.']);
    }

    public function team(Request $request, InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $writer->setTeam($audit, array_values($request->validate(self::teamRules(), attributes: ['team' => 'equipo'])['team']));

        return response()->json(['message' => 'Equipo guardado.']);
    }

    public function declare(Request $request, InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $writer->declare($audit, trim((string) ($request->validate(['conflict' => ['nullable', 'string', 'max:1000']], attributes: ['conflict' => 'conflicto de interés'])['conflict'] ?? '')));

        return response()->json(['message' => 'Declaración guardada.']);
    }

    public function signCommitment(InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $writer->signCommitment($audit);

        return response()->json(['message' => 'Carta de compromiso firmada. El auditado ya ve la auditoría en Mis Auditorías.']);
    }

    public function limitScope(Request $request, InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $writer->limitScope($audit, trim((string) ($request->validate(['limitation' => ['nullable', 'string', 'max:5000']], attributes: ['limitation' => 'limitación al alcance'])['limitation'] ?? '')));

        return response()->json(['message' => 'Limitación al alcance guardada.']);
    }

    public function approveProgramme(InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $writer->approveProgramme($audit);

        return response()->json(['message' => 'Programa aprobado. La auditoría está en ejecución.']);
    }

    public function annul(Request $request, InternalAudit $audit, InternalAuditWriter $writer): JsonResponse
    {
        $writer->annul($audit, $request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'motivo'])['reason']);

        return response()->json(['message' => 'Auditoría anulada.']);
    }

    /** The notice, the commitment letter or the representation letter. */
    public function letter(InternalAudit $audit, string $letter): PdfBuilder
    {
        return AuditLetter::from($letter)->pdf($audit);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function teamRules(): array
    {
        return ['team' => ['required', 'array', 'min:1', 'max:20'], 'team.*' => ['string', 'size:26']];
    }
}
