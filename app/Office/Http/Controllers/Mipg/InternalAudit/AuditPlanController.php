<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\ActivityKind;
use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Office\Services\Mipg\InternalAudit\AuditPlanCatalog;
use App\Office\Services\Mipg\InternalAudit\AuditPlanWriter;
use App\Office\Services\Mipg\InternalAudit\PlanDefaults;
use App\Office\Services\Mipg\InternalAudit\PlanSpreadsheet;
use App\Office\Services\Mipg\MipgPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MECI > Plan Anual de Auditoría.
 */
class AuditPlanController extends Controller
{
    private const array DAY = ['required', 'date_format:Y-m-d'];

    public function index(AuditPlanCatalog $plans): Response
    {
        return Inertia::render('mipg/internal-audit/plans/Index', ['plans' => $plans->all(), 'year' => (int) substr(ArchiveClock::today(), 0, 4)]);
    }

    public function store(Request $request, AuditPlanWriter $writer): JsonResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']], attributes: ['year' => 'vigencia'])['year'];
        $writer->create($year);

        return response()->json(['message' => "Plan {$year} creado.", 'id' => $year]);
    }

    public function show(AuditPlan $plan, AuditPlanCatalog $plans): Response
    {
        return Inertia::render('mipg/internal-audit/plans/Show', [
            'plan' => $plans->detail($plan),
            'kinds' => ActivityKind::labels(),
            'deductionLabels' => array_map(fn (array $deduction): string => $deduction[0], PlanDefaults::DEDUCTIONS),
            'today' => ArchiveClock::today(),
        ]);
    }

    public function describe(Request $request, AuditPlan $plan, AuditPlanWriter $writer): JsonResponse
    {
        $data = $request->validate(['objective' => ['required', 'string', 'max:2000'], 'scope' => ['required', 'string', 'max:2000']], attributes: ['objective' => 'objetivo', 'scope' => 'alcance']);
        $writer->describe($plan, $data['objective'], $data['scope']);

        return response()->json(['message' => 'Objetivo y alcance guardados.']);
    }

    public function prioritize(Request $request, AuditPlan $plan, AuditPlanWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'criteria' => ['required', 'array', 'min:1', 'max:15'],
            'criteria.*.key' => ['required', 'string', 'regex:/^[a-z0-9]{1,20}$/'],
            'criteria.*.name' => ['required', 'string', 'max:150'],
            'criteria.*.weight' => ['required', 'integer', 'between:1,100'],
            'scores' => ['present', 'array'],
            'scores.*' => ['array'],
            'scores.*.*' => ['nullable', 'integer', 'between:1,5'],
        ], attributes: ['criteria' => 'criterios', 'criteria.*.name' => 'nombre del criterio', 'criteria.*.weight' => 'peso', 'scores.*.*' => 'calificación']);
        $writer->prioritize($plan, array_values(array_map(fn (array $criterion): array => ['key' => $criterion['key'], 'name' => $criterion['name'], 'weight' => (int) $criterion['weight']], $data['criteria'])), $data['scores']);

        return response()->json(['message' => 'Priorización guardada.']);
    }

    public function capacity(Request $request, AuditPlan $plan, AuditPlanWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'auditors' => ['required', 'integer', 'between:1,200'],
            'business_days' => ['required', 'integer', 'between:1,366'],
            'deductions' => ['required', 'array'],
            'deductions.*' => ['required', 'integer', 'between:0,366'],
            'deficit_note' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['auditors' => 'auditores', 'business_days' => 'días hábiles', 'deductions.*' => 'días', 'deficit_note' => 'lo que no se alcanza a cubrir']);
        $writer->setCapacity($plan, (int) $data['auditors'], (int) $data['business_days'], array_map(intval(...), $data['deductions']), (string) ($data['deficit_note'] ?? ''));

        return response()->json(['message' => 'Capacidad guardada.']);
    }

    public function storeActivity(Request $request, AuditPlan $plan, AuditPlanWriter $writer): JsonResponse
    {
        $writer->saveActivity($plan, null, $this->activityData($request));

        return response()->json(['message' => 'Actividad agregada.']);
    }

    public function updateActivity(Request $request, AuditPlan $plan, AuditPlanActivity $activity, AuditPlanWriter $writer): JsonResponse
    {
        $writer->saveActivity($plan, $activity, $this->activityData($request));

        return response()->json(['message' => 'Actividad modificada.']);
    }

    public function removeActivity(Request $request, AuditPlan $plan, AuditPlanActivity $activity, AuditPlanWriter $writer): JsonResponse
    {
        $writer->removeActivity($plan, $activity, (string) ($request->validate(['reason' => ['nullable', 'string', 'max:500']], attributes: ['reason' => 'motivo'])['reason'] ?? ''));

        return response()->json(['message' => $plan->isApproved() ? 'Actividad cancelada.' : 'Actividad eliminada.']);
    }

    public function finishActivity(Request $request, AuditPlan $plan, AuditPlanActivity $activity, AuditPlanWriter $writer): JsonResponse
    {
        $data = $request->validate(['date' => self::DAY, 'result' => ['required', 'string', 'max:500']], attributes: ['date' => 'fecha', 'result' => 'resultado']);
        $writer->finishActivity($plan, $activity, $data['date'], $data['result']);

        return response()->json(['message' => 'Actividad cumplida.']);
    }

    public function approve(Request $request, AuditPlan $plan, AuditPlanWriter $writer): JsonResponse
    {
        [$record, $day] = $this->record($request);
        $writer->approve($plan, $record, $day);

        return response()->json(['message' => 'Plan aprobado.']);
    }

    public function approveChanges(Request $request, AuditPlan $plan, AuditPlanWriter $writer): JsonResponse
    {
        [$record, $day] = $this->record($request);
        $writer->approveChanges($plan, $record, $day);

        return response()->json(['message' => 'Cambios aprobados.']);
    }

    public function pdf(AuditPlan $plan, AuditPlanCatalog $plans): PdfBuilder
    {
        return MipgPdf::make('internal-audit.plan', ['plan' => $plans->detail($plan)], "plan_auditoria_{$plan->year}.pdf", isLandscape: true);
    }

    public function excel(AuditPlan $plan, AuditPlanCatalog $plans): StreamedResponse
    {
        return ArchiveSpreadsheet::download(PlanSpreadsheet::build($plans->detail($plan)), "plan_auditoria_{$plan->year}.xlsx");
    }

    /**
     * @return array{0: string, 1: string} number and day of the record of the committee
     */
    private function record(Request $request): array
    {
        $data = $request->validate(['record' => ['required', 'string', 'max:50'], 'date' => self::DAY], attributes: ['record' => 'número del acta', 'date' => 'fecha']);

        return [$data['record'], $data['date']];
    }

    /**
     * @return array{kind: string, unit: int|null, name: string, responsible: string, starts_on: string, ends_on: string, auditor_days: int, reason: string}
     */
    private function activityData(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(ActivityKind::class)],
            'unit' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:300', Rule::requiredIf(blank($request->input('unit')))],
            'responsible' => ['nullable', 'string', 'max:200'],
            'starts_on' => self::DAY,
            'ends_on' => self::DAY,
            'auditor_days' => ['required', 'integer', 'between:0,5000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], attributes: ['kind' => 'tipo', 'unit' => 'unidad auditable', 'name' => 'nombre', 'responsible' => 'responsable', 'starts_on' => 'inicio', 'ends_on' => 'fin', 'auditor_days' => 'días de auditor', 'reason' => 'motivo']);

        return [
            'kind' => $data['kind'], 'unit' => isset($data['unit']) ? (int) $data['unit'] : null, 'name' => trim((string) ($data['name'] ?? '')), 'responsible' => (string) ($data['responsible'] ?? ''),
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'auditor_days' => (int) $data['auditor_days'], 'reason' => (string) ($data['reason'] ?? ''),
        ];
    }
}
