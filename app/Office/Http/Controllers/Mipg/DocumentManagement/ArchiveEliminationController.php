<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveEliminationStatus;
use App\Office\Services\Mipg\DocumentManagement\ArchiveAccess;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveEliminationCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveEliminationWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * Gestión documental > Disposición final: eliminates the files whose
 * retention is over, step by step. What is kept for good goes by a secondary
 * transfer.
 */
class ArchiveEliminationController extends Controller
{
    private const array DAY = ['required', 'date_format:Y-m-d'];

    public function index(Request $request, ArchiveAccess $access, ArchiveEliminationCatalog $eliminations, ArchiveSetup $setup): Response
    {
        $status = ArchiveEliminationStatus::tryFrom($request->string('status')->toString());

        return Inertia::render('mipg/document-management/eliminations/Index', [
            'eliminations' => $eliminations->search($status, $request->integer('page', 1)),
            'filters' => ['status' => $status->value ?? ''],
            'statuses' => ArchiveEliminationStatus::labels(),
            'isKeeper' => $access->isKeeper,
            'notices' => $setup->missing([ArchiveSetup::SCHEDULE], $request->user()),
        ]);
    }

    public function create(Request $request, ArchiveAccess $access, ArchiveEliminationCatalog $eliminations, ArchiveSetup $setup): Response
    {
        return Inertia::render('mipg/document-management/eliminations/Create', [
            'files' => $access->isKeeper ? $eliminations->candidateRows() : [],
            'isKeeper' => $access->isKeeper,
            'notices' => $setup->missing([ArchiveSetup::SCHEDULE], $request->user()),
        ]);
    }

    public function store(Request $request, ArchiveEliminationWriter $writer): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'files' => ['required', 'array'], 'files.*' => ['string', 'max:12']], attributes: ['reason' => 'motivo', 'files' => 'expedientes']);
        $elimination = $writer->propose(array_values($data['files']), $data['reason']);

        return response()->json(['message' => 'Eliminación propuesta.', 'id' => $elimination->number]);
    }

    public function show(string $elimination, ArchiveAccess $access, ArchiveEliminationCatalog $eliminations): Response
    {
        return Inertia::render('mipg/document-management/eliminations/Show', [
            'elimination' => $eliminations->detail($eliminations->find($elimination)),
            'isKeeper' => $access->isKeeper,
            'today' => ArchiveClock::today(),
        ]);
    }

    public function publish(Request $request, string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $data = $request->validate(['date' => self::DAY, 'place' => ['required', 'string', 'max:300']], attributes: ['date' => 'fecha', 'place' => 'dirección web']);
        $writer->publish($eliminations->find($elimination), $data['date'], $data['place']);

        return response()->json(['message' => 'Publicación registrada.']);
    }

    public function observe(Request $request, string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $data = $request->validate(['date' => self::DAY, 'person' => ['required', 'string', 'max:200'], 'text' => ['required', 'string', 'max:1000']], attributes: ['date' => 'fecha', 'person' => 'quién la hace', 'text' => 'observación']);
        $writer->observe($eliminations->find($elimination), $data['date'], $data['person'], $data['text']);

        return response()->json(['message' => 'Observación registrada.']);
    }

    public function answer(Request $request, string $elimination, string $observation, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $writer->answer($eliminations->find($elimination), $observation, $request->validate(['text' => ['required', 'string', 'max:1000']], attributes: ['text' => 'respuesta'])['text']);

        return response()->json(['message' => 'Respuesta registrada.']);
    }

    public function exclude(Request $request, string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'string', 'max:12'], 'reason' => ['required', 'string', 'max:300']], attributes: ['file' => 'expediente', 'reason' => 'motivo']);
        $writer->exclude($eliminations->find($elimination), $data['file'], $data['reason']);

        return response()->json(['message' => 'Expediente excluido.']);
    }

    public function approve(Request $request, string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $data = $request->validate(['date' => self::DAY, 'record' => ['required', 'string', 'max:50']], attributes: ['date' => 'fecha', 'record' => 'número del acta']);
        $writer->approve($eliminations->find($elimination), $data['record'], $data['date']);

        return response()->json(['message' => 'Acta registrada.']);
    }

    public function execute(Request $request, string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $method = $request->validate(['method' => ['required', 'string', 'max:300']], attributes: ['method' => 'cómo se eliminó'])['method'];

        return self::purged($writer->execute($eliminations->find($elimination), $method));
    }

    /** Deletes what could not be deleted when it was executed. */
    public function purge(string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        return self::purged($writer->purge($eliminations->find($elimination)));
    }

    public function annul(Request $request, string $elimination, ArchiveEliminationCatalog $eliminations, ArchiveEliminationWriter $writer): JsonResponse
    {
        $writer->annul($eliminations->find($elimination), $request->validate(['reason' => ['required', 'string', 'max:300']], attributes: ['reason' => 'motivo'])['reason']);

        return response()->json(['message' => 'Eliminación anulada.']);
    }

    public function record(string $elimination, ArchiveEliminationCatalog $eliminations): PdfBuilder
    {
        return ArchivePdf::make('elimination', ['elimination' => $this->printable($elimination, $eliminations)], "acta_eliminacion_{$elimination}.pdf");
    }

    /** The inventory to publish, without the excluded files. */
    public function inventory(string $elimination, ArchiveEliminationCatalog $eliminations): PdfBuilder
    {
        $found = $this->printable($elimination, $eliminations);

        return ArchivePdf::make('inventory', [
            'files' => array_values(array_filter($found['files'], fn (array $file): bool => $file['excluded_reason'] === '')),
            'purpose' => 'Eliminación documental',
            'panel' => ['Eliminación' => $found['number'], 'Fecha' => substr($found['proposed_at'], 0, 10)],
        ], "inventario_eliminacion_{$elimination}.pdf", isLandscape: true);
    }

    /**
     * An incomplete record is worse than none: who does not see every file
     * does not print it.
     *
     * @return array<string, mixed>
     */
    private function printable(string $number, ArchiveEliminationCatalog $eliminations): array
    {
        $found = $eliminations->detail($eliminations->find($number));
        abort_if($found['status'] === ArchiveEliminationStatus::Annulled->value || $found['hidden'] > 0, 404);

        return $found;
    }

    private static function purged(int $failed): JsonResponse
    {
        return response()->json(['message' => $failed === 0
            ? 'Expedientes eliminados. Sus archivos electrónicos se borraron.'
            : "Expedientes eliminados, pero {$failed} archivos electrónicos no se pudieron borrar. Use Reintentar borrado."]);
    }
}
