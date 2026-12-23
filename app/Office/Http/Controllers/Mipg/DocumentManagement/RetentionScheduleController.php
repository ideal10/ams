<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Enums\Mipg\DocumentManagement\FinalDisposition;
use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Http\Requests\Mipg\DocumentManagement\RetentionScheduleRequest;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Models\Mipg\DocumentManagement\RetentionSeries;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Office\Services\Mipg\DocumentManagement\RetentionScheduleTemplate;
use App\Office\Services\Mipg\DocumentManagement\RetentionScheduleWriter;
use App\Office\Services\Mipg\DocumentManagement\RetentionSeriesRow;
use App\Office\Services\Financiero\FinancieroOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Gestión documental > Tabla de Retención Documental.
 */
class RetentionScheduleController extends Controller
{
    public function __construct(private FinancieroOrganization $organization) {}

    public function index(): Response
    {
        return Inertia::render('mipg/document-management/retention-schedules/Index', [
            'schedules' => RetentionSchedule::query()->withCount('series')->orderByDesc('number')->get()
                ->map(fn (RetentionSchedule $schedule): array => [...$this->present($schedule), 'series_count' => $schedule->series_count]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('mipg/document-management/retention-schedules/Form', ['schedule' => null, 'series' => [], 'options' => $this->options()]);
    }

    /**
     * A version: its form while it is a draft, read-only once approved.
     */
    public function show(RetentionSchedule $retentionSchedule): Response
    {
        return Inertia::render('mipg/document-management/retention-schedules/Form', [
            'schedule' => $this->present($retentionSchedule),
            'series' => $this->rows($retentionSchedule),
            'options' => $this->options(),
        ]);
    }

    public function store(RetentionScheduleRequest $request, RetentionScheduleWriter $writer): JsonResponse
    {
        $schedule = $writer->create($request->details(), $request->series());

        return response()->json(['message' => "Guardada la versión {$schedule->number}.", 'id' => $schedule->number]);
    }

    public function update(RetentionScheduleRequest $request, RetentionSchedule $retentionSchedule, RetentionScheduleWriter $writer): JsonResponse
    {
        $writer->update($retentionSchedule, (int) $request->validated('revision'), $request->details(), $request->series());

        return response()->json(['message' => "Guardada la versión {$retentionSchedule->number}.", 'id' => $retentionSchedule->number]);
    }

    public function destroy(RetentionSchedule $retentionSchedule, RetentionScheduleWriter $writer): JsonResponse
    {
        $writer->delete($retentionSchedule);

        return response()->json(['message' => 'Borrador eliminado.']);
    }

    public function activate(Request $request, RetentionSchedule $retentionSchedule, RetentionScheduleWriter $writer): JsonResponse
    {
        $writer->activate($retentionSchedule, $request->validate(['date' => ['required', 'date_format:Y-m-d']], attributes: ['date' => 'fecha desde la que rige'])['date']);

        return response()->json(['message' => 'La versión quedó vigente.']);
    }

    public function register(Request $request, RetentionSchedule $retentionSchedule, RetentionScheduleWriter $writer): JsonResponse
    {
        $data = $request->validate(
            ['number' => ['required', 'string', 'max:100'], 'date' => ['required', 'date_format:Y-m-d']],
            attributes: ['number' => 'número del registro', 'date' => 'fecha del registro'],
        );
        $writer->register($retentionSchedule, $data['number'], $data['date']);

        return response()->json(['message' => 'Guardado el registro en el RUSD.']);
    }

    public function duplicate(RetentionSchedule $retentionSchedule, RetentionScheduleWriter $writer): JsonResponse
    {
        $copy = $writer->duplicate($retentionSchedule);

        return response()->json(['message' => "Creada la versión {$copy->number} en borrador.", 'id' => $copy->number]);
    }

    /**
     * The filled template: its series, for the form. It saves nothing.
     */
    public function readTemplate(Request $request): JsonResponse
    {
        $file = $request->validate(['file' => ['required', 'file', 'max:5120']], attributes: ['file' => 'archivo'])['file'];
        $names = array_column($this->organization->dependencies(), 'name', 'code');

        try {
            $spreadsheet = IOFactory::createReader('Xlsx')->load($file->getRealPath());
        } catch (Throwable) {
            throw new DocumentManagementException('schedule.file_unreadable');
        }

        $result = RetentionScheduleTemplate::read($spreadsheet, array_keys($names));

        if ($result['errors'] !== []) {
            return response()->json(['error' => 'No se cargó ninguna fila.', 'lines' => $result['errors']], 422);
        }

        return response()->json(['series' => array_map(fn (RetentionSeriesRow $row): array => $row->toArray($names[$row->dependencyCode]), $result['series'])]);
    }

    public function template(): StreamedResponse
    {
        return ArchiveSpreadsheet::download(RetentionScheduleTemplate::build($this->organization->activeDependencies()), 'plantilla_trd.xlsx');
    }

    public function excel(RetentionSchedule $retentionSchedule): StreamedResponse
    {
        return ArchiveSpreadsheet::download(
            RetentionScheduleTemplate::build($this->options()['dependencies'], $this->rows($retentionSchedule)),
            "trd_version_{$retentionSchedule->number}.xlsx",
        );
    }

    public function pdf(RetentionSchedule $retentionSchedule): PdfBuilder
    {
        return $this->print($retentionSchedule, isChart: false);
    }

    /** The classification chart (CCD). */
    public function chart(RetentionSchedule $retentionSchedule): PdfBuilder
    {
        return $this->print($retentionSchedule, isChart: true);
    }

    private function print(RetentionSchedule $schedule, bool $isChart): PdfBuilder
    {
        return ArchivePdf::make('retention-schedule', [
            'schedule' => $schedule,
            'groups' => $schedule->series()->with('documentTypes')->get()->groupBy('dependency_code'),
            'isChart' => $isChart,
        ], ($isChart ? 'ccd' : 'trd')."_version_{$schedule->number}.pdf", isLandscape: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(RetentionSchedule $schedule): array
    {
        return [...$schedule->toArray(), 'status_label' => $schedule->status->label()];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(RetentionSchedule $schedule): array
    {
        return $schedule->series()->with('documentTypes')->get()->map(fn (RetentionSeries $series): array => $series->toRow())->all();
    }

    /**
     * Without Financiero there are no dependencies to pick, and the screen
     * says so.
     *
     * @return array{dependencies: list<array<string, mixed>>, is_available: bool, supports: array<string, string>, dispositions: array<string, string>}
     */
    private function options(): array
    {
        $isAvailable = $this->organization->isAvailable();

        return [
            'dependencies' => $isAvailable ? $this->organization->activeDependencies() : [],
            'is_available' => $isAvailable,
            'supports' => ArchiveSupport::labels(),
            'dispositions' => FinalDisposition::labels(),
        ];
    }
}
