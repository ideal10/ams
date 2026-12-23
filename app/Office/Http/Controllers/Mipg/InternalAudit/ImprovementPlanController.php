<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\ActionKind;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementSource;
use App\Office\Models\Mipg\InternalAudit\ImprovementPlan;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\InternalAudit\ImprovementActionWriter;
use App\Office\Services\Mipg\InternalAudit\ImprovementPlanCatalog;
use App\Office\Services\Mipg\InternalAudit\ImprovementPlanWriter;
use App\Office\Services\Mipg\InternalAudit\ImprovementSpreadsheet;
use App\Office\Services\Mipg\InternalAudit\InternalAuditFiles;
use App\Office\Services\Mipg\MipgPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MECI > Planes de Mejoramiento, and the same plans in Mis Auditorías, whose
 * routes are named `my_plans`: there only the person's own answer.
 */
class ImprovementPlanController extends Controller
{
    private const array DAY = ['required', 'date_format:Y-m-d'];

    public function index(Request $request): Response
    {
        return Inertia::render('mipg/internal-audit/improvement-plans/Index', [
            'plans' => $this->plans()->search($filters = self::filters($request)), 'filters' => $filters, 'alerts' => $this->plans()->alerts(), 'alertLabels' => ImprovementPlanCatalog::ALERTS,
            'sources' => ImprovementSource::labels(), 'statuses' => ImprovementPlanStatus::labels(), 'today' => ArchiveClock::today(),
        ]);
    }

    public function excel(Request $request): StreamedResponse
    {
        $numbers = array_column($this->plans()->search(self::filters($request)), 'number');
        $plans = array_map(fn (string $number): array => $this->plans()->detail($this->plans()->find($number, false)), $numbers);

        return ArchiveSpreadsheet::download(ImprovementSpreadsheet::build($plans), 'planes_de_mejoramiento.xlsx');
    }

    public function show(Request $request, string $plan): Response
    {
        return Inertia::render('mipg/internal-audit/improvement-plans/Show', [
            'plan' => $this->plans()->detail($this->plan($request, $plan)), 'isMine' => self::isMine($request), 'sources' => ImprovementSource::labels(), 'kinds' => ActionKind::labels(), 'today' => ArchiveClock::today(), 'maxUploads' => ArchiveStorage::maxUploads(),
        ]);
    }

    public function store(Request $request, ImprovementPlanWriter $writer): JsonResponse
    {
        $plan = $writer->save(null, self::header($request));

        return response()->json(['message' => "Plan {$plan->number} creado.", 'id' => $plan->number]);
    }

    public function update(Request $request, string $plan, ImprovementPlanWriter $writer): JsonResponse
    {
        $writer->save($this->plan($request, $plan), self::header($request));

        return response()->json(['message' => 'Plan guardado.']);
    }

    /** Creates the action, or changes the one of the address. */
    public function saveAction(Request $request, string $plan, ImprovementPlanWriter $writer, ?string $action = null): JsonResponse
    {
        $data = $request->validate([
            'finding' => ['nullable', 'string', 'size:26'], 'finding_code' => ['nullable', 'string', 'max:30'], 'finding_description' => ['nullable', 'string', 'max:5000'], 'risk' => ['nullable', 'string', 'max:1000'],
            'cause' => ['required', 'string', 'max:5000'], 'kind' => ['required', Rule::enum(ActionKind::class)], 'action' => ['required', 'string', 'max:5000'], 'goal' => ['required', 'string', 'max:1000'], 'indicator' => ['required', 'string', 'max:1000'],
            'responsible' => ['required', 'string', 'max:30'], 'starts_on' => self::DAY, 'ends_on' => self::DAY, 'long_term_reason' => ['nullable', 'string', 'max:1000'],
        ], attributes: [
            'finding' => 'hallazgo', 'finding_code' => 'código del hallazgo', 'finding_description' => 'hallazgo', 'risk' => 'riesgo', 'cause' => 'causa raíz', 'kind' => 'tipo', 'action' => 'acción', 'goal' => 'meta', 'indicator' => 'indicador',
            'responsible' => 'responsable', 'starts_on' => 'inicio', 'ends_on' => 'fin', 'long_term_reason' => 'justificación del plazo',
        ]);
        $texts = array_map(fn (string $key): string => trim((string) ($data[$key] ?? '')), array_combine($keys = ['finding_code', 'finding_description', 'risk', 'long_term_reason'], $keys));
        $writer->saveAction($this->plan($request, $plan), $action, [...$data, ...$texts, 'finding' => $data['finding'] ?? null]);

        return response()->json(['message' => 'Acción guardada.']);
    }

    public function deleteAction(Request $request, string $plan, string $action, ImprovementPlanWriter $writer): JsonResponse
    {
        $writer->deleteAction($this->plan($request, $plan), $action);

        return response()->json(['message' => 'Acción eliminada.']);
    }

    public function submit(Request $request, string $plan, ImprovementPlanWriter $writer): JsonResponse
    {
        $writer->submit($this->plan($request, $plan));

        return response()->json(['message' => 'Plan enviado. Control Interno da su concepto y el Comité lo aprueba.']);
    }

    public function opinion(Request $request, string $plan, ImprovementPlanWriter $writer): JsonResponse
    {
        $writer->giveOpinion($this->plan($request, $plan), $request->validate(['opinion' => ['required', 'string', 'max:5000']], attributes: ['opinion' => 'concepto'])['opinion']);

        return response()->json(['message' => 'Concepto guardado.']);
    }

    public function sendBack(Request $request, string $plan, ImprovementPlanWriter $writer): JsonResponse
    {
        $writer->sendBack($this->plan($request, $plan), $request->validate(['reason' => ['required', 'string', 'max:2000']], attributes: ['reason' => 'motivo'])['reason']);

        return response()->json(['message' => 'Plan devuelto a la unidad.']);
    }

    public function approve(Request $request, string $plan, ImprovementPlanWriter $writer): JsonResponse
    {
        $data = $request->validate(['record' => ['required', 'string', 'max:50'], 'date' => self::DAY], attributes: ['record' => 'acta', 'date' => 'fecha']);
        $writer->approve($this->plan($request, $plan), $data['record'], $data['date']);

        return response()->json(['message' => 'Aprobación del Comité registrada.']);
    }

    public function report(Request $request, string $plan, string $action, ImprovementActionWriter $writer): JsonResponse
    {
        $data = $request->validate(
            ['date' => self::DAY, 'percent' => ['required', 'integer', 'between:0,100'], 'description' => ['required', 'string', 'max:5000'], ...InternalAuditFiles::rules()],
            attributes: ['date' => 'fecha', 'percent' => 'avance', 'description' => 'descripción', 'files' => 'archivos'],
        );
        $writer->report($this->plan($request, $plan), $action, $data['date'], (int) $data['percent'], $data['description'], $data['files'] ?? []);

        return response()->json(['message' => (int) $data['percent'] === 100 ? 'Acción reportada como cumplida. Control Interno la verifica.' : 'Avance guardado.']);
    }

    public function verify(Request $request, string $plan, string $action, ImprovementActionWriter $writer): JsonResponse
    {
        $data = $request->validate(
            ['done_on' => self::DAY, 'goal_percent' => ['required', 'integer', 'between:0,100'], 'is_recurrent' => ['required', 'boolean'], 'verification' => ['required', 'string', 'max:5000']],
            attributes: ['done_on' => 'fecha de cumplimiento', 'goal_percent' => 'cumplimiento de la meta', 'is_recurrent' => 'si el hallazgo se repitió', 'verification' => 'verificación'],
        );
        $writer->verify($this->plan($request, $plan), $action, $data['done_on'], (int) $data['goal_percent'], (bool) $data['is_recurrent'], $data['verification']);

        return response()->json(['message' => 'Acción verificada y cerrada.']);
    }

    public function returnAction(Request $request, string $plan, string $action, ImprovementActionWriter $writer): JsonResponse
    {
        $writer->sendBack($this->plan($request, $plan), $action, $request->validate(['reason' => ['required', 'string', 'max:5000']], attributes: ['reason' => 'motivo'])['reason']);

        return response()->json(['message' => 'Acción devuelta: queda abierta.']);
    }

    public function requestChange(Request $request, string $plan, string $action, ImprovementActionWriter $writer): JsonResponse
    {
        $data = $request->validate(['ends_on' => self::DAY, 'action' => ['nullable', 'string', 'max:5000'], 'reason' => ['required', 'string', 'max:1000']], attributes: ['ends_on' => 'nueva fecha', 'action' => 'acción', 'reason' => 'justificación']);
        $writer->requestChange($this->plan($request, $plan), $action, $data['ends_on'], trim((string) ($data['action'] ?? '')), $data['reason']);

        return response()->json(['message' => 'Modificación solicitada al Comité.']);
    }

    public function decideChange(Request $request, string $plan, string $action, ImprovementActionWriter $writer): JsonResponse
    {
        $data = $request->validate(['is_approved' => ['required', 'boolean'], 'record' => ['required', 'string', 'max:50']], attributes: ['is_approved' => 'decisión', 'record' => 'acta']);
        $writer->decideChange($this->plan($request, $plan), $action, (bool) $data['is_approved'], $data['record']);

        return response()->json(['message' => 'Decisión del Comité registrada.']);
    }

    public function document(Request $request, string $plan, string $document, InternalAuditFiles $files): StreamedResponse
    {
        return $files->serve($this->plans()->document($this->plan($request, $plan), $document), $request->boolean('download'));
    }

    public function pdf(Request $request, string $plan): PdfBuilder
    {
        return MipgPdf::make('internal-audit.improvement-plan', ['plan' => $this->plans()->detail($this->plan($request, $plan))], "{$plan}.pdf", true);
    }

    /** Not in the constructor: it needs who is signed in, and the routes are read without anybody. */
    private function plans(): ImprovementPlanCatalog
    {
        return app(ImprovementPlanCatalog::class);
    }

    private function plan(Request $request, string $number): ImprovementPlan
    {
        return $this->plans()->find($number, self::isMine($request));
    }

    private static function isMine(Request $request): bool
    {
        return $request->routeIs('office.mipg.internal_audit.my_plans.*');
    }

    /**
     * @return array{search: string, source: string, status: string, alert: string}
     */
    private static function filters(Request $request): array
    {
        return array_map(fn (string $filter): string => $request->string($filter)->trim()->limit(100, '')->toString(), array_combine($keys = ['search', 'source', 'status', 'alert'], $keys));
    }

    /**
     * @return array{source: string, source_reference: string, unit_name: string, responsible: string, delegate: string, formulated_on: string}
     */
    private static function header(Request $request): array
    {
        $data = $request->validate([
            'source' => ['required', Rule::enum(ImprovementSource::class)], 'source_reference' => ['required', 'string', 'max:200'], 'unit_name' => ['required', 'string', 'max:200'], 'responsible' => ['required', 'string', 'max:30'],
            'delegate' => ['nullable', 'string', 'max:30'], 'formulated_on' => self::DAY,
        ], attributes: ['source' => 'fuente', 'source_reference' => 'informe', 'unit_name' => 'unidad', 'responsible' => 'responsable', 'delegate' => 'delegado', 'formulated_on' => 'fecha de formulación']);

        return [...$data, 'delegate' => (string) ($data['delegate'] ?? '')];
    }
}
