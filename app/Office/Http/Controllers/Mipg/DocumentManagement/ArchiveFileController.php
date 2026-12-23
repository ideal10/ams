<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\AccessLevel;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Http\Requests\Mipg\DocumentManagement\ArchiveDocumentsRequest;
use App\Office\Http\Requests\Mipg\DocumentManagement\ArchiveFileRequest;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Services\Mipg\DocumentManagement\ArchiveAccess;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileSearch;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationTree;
use App\Office\Services\Mipg\DocumentManagement\ArchiveParties;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSetup;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Financiero\FinancieroOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as TextResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestión documental > Expedientes: opens the files of the archive, receives
 * their paper and electronic documents, closes them and prints their control
 * sheet, index and label.
 *
 * A file the user may not see answers 404, as one that does not exist.
 */
class ArchiveFileController extends Controller
{
    private const array NEEDS = [ArchiveSetup::SCHEDULE, ArchiveSetup::OFFICE_PLACES];

    public function index(Request $request, ArchiveAccess $access, ArchiveFileCatalog $catalog, ArchiveSetup $setup): Response
    {
        $search = ArchiveFileSearch::fromInput($request->query());

        return Inertia::render('mipg/document-management/files/Index', [
            'files' => $catalog->search($search, $request->integer('page', 1)),
            'filters' => $search->toArray(),
            'options' => ['dependencies' => $catalog->dependencies(), 'statuses' => ArchiveFileStatus::labels(), 'stages' => ArchiveStage::labels()],
            'notices' => $setup->missing(self::NEEDS, $request->user()),
            'accessNotice' => $access->notice(),
        ]);
    }

    public function create(Request $request, ArchiveAccess $access, ArchiveFileCatalog $catalog, ArchiveLocationTree $locations, ArchiveSetup $setup): Response
    {
        return Inertia::render('mipg/document-management/files/Create', [
            'options' => $this->options($catalog, $locations),
            'notices' => $setup->missing(self::NEEDS, $request->user()),
            'accessNotice' => $access->notice(),
        ]);
    }

    /**
     * The file: its data are a form while it is open and the user manages it.
     */
    public function show(string $file, ArchiveFileCatalog $catalog, ArchiveLocationTree $locations): Response
    {
        $detail = $catalog->detail($catalog->find($file));

        return Inertia::render('mipg/document-management/files/Show', [
            'file' => $detail,
            'options' => $detail['can_manage'] ? $this->options($catalog, $locations) : null,
        ]);
    }

    public function store(ArchiveFileRequest $request, ArchiveFileWriter $writer): JsonResponse
    {
        $file = $writer->create($request->form());

        return response()->json(['message' => "Guardado el expediente {$file->number}.", 'id' => $file->number]);
    }

    public function update(ArchiveFileRequest $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $writer->update($catalog->find($file), (int) $request->validated('revision'), $request->form());

        return response()->json(['message' => 'Expediente guardado.', 'id' => $file]);
    }

    public function addDocuments(ArchiveDocumentsRequest $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $documents = $request->documents();
        $writer->addDocuments($catalog->find($file), $documents);

        return response()->json(['message' => count($documents) === 1 ? 'Documento agregado.' : count($documents).' documentos agregados.']);
    }

    public function withdraw(Request $request, string $file, ArchiveDocument $document, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $writer->withdraw($catalog->find($file), $document, $this->reason($request));

        return response()->json(['message' => 'Documento retirado.']);
    }

    /**
     * The series of the table in force on a day, for the window that closes.
     */
    public function closingOptions(Request $request, string $file, ArchiveFileCatalog $catalog): JsonResponse
    {
        $options = $catalog->closingSeries($catalog->find($file), $this->closingDay($request));

        return response()->json([...$options, 'series' => $catalog::seriesOptions($options['series'])]);
    }

    public function close(Request $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $series = $request->validate(['series_id' => ['required', 'string']], attributes: ['series_id' => 'serie'])['series_id'];
        $writer->close($catalog->find($file), $series, $this->closingDay($request));

        return response()->json(['message' => 'Expediente cerrado.']);
    }

    public function reopen(Request $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $writer->reopen($catalog->find($file), $this->reason($request));

        return response()->json(['message' => 'Expediente reabierto.']);
    }

    public function locate(Request $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $data = $request->validate(['location_id' => ['nullable', 'string'], 'folder' => ['nullable', 'string', 'max:20']], attributes: ['location_id' => 'ubicación', 'folder' => 'carpeta']);
        $writer->locate($catalog->find($file), $data['location_id'] ?? null, $data['folder'] ?? '');

        return response()->json(['message' => 'Ubicación guardada.']);
    }

    public function grant(Request $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $writer->grant($catalog->find($file), $this->employee($request));

        return response()->json(['message' => 'Acceso otorgado.']);
    }

    public function revoke(Request $request, string $file, ArchiveFileCatalog $catalog, ArchiveFileWriter $writer): JsonResponse
    {
        $writer->revoke($catalog->find($file), $this->employee($request));

        return response()->json(['message' => 'Acceso retirado.']);
    }

    public function parties(Request $request, ArchiveParties $parties): JsonResponse
    {
        return response()->json(['people' => $parties->search($request->string('search')->trim()->limit(100, '')->toString())]);
    }

    /**
     * The employees a file may be shared with, one row per position.
     */
    public function employees(FinancieroOrganization $organization): JsonResponse
    {
        return response()->json(['people' => $organization->employees()]);
    }

    /**
     * An electronic document, after checking who asks and that it did not
     * change since it was stored. `download=1` saves it instead of showing it.
     */
    public function document(Request $request, string $file, ArchiveDocument $document, ArchiveAccess $access, ArchiveFileCatalog $catalog, ArchiveStorage $storage): StreamedResponse|TextResponse
    {
        $found = $catalog->find($file);
        abort_if($document->archive_file_id !== $found->id || $document->path === '' || $found->status === ArchiveFileStatus::Eliminated || ! $access->reads($found), 404);

        return $storage->isIntact($document)
            ? $storage->download($document, $request->boolean('download'))
            : response('El archivo no está en el servidor o cambió desde que se cargó. Avise al encargado del archivo.', 409, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function controlSheet(string $file, ArchiveFileCatalog $catalog): PdfBuilder
    {
        return $this->print($catalog->detail($catalog->find($file)), isIndex: false);
    }

    /** The index of the electronic documents. */
    public function documentIndex(string $file, ArchiveFileCatalog $catalog): PdfBuilder
    {
        return $this->print($catalog->detail($catalog->find($file)), isIndex: true);
    }

    public function label(string $file, ArchiveFileCatalog $catalog): PdfBuilder
    {
        return ArchivePdf::make('label', ['files' => [$catalog->row($catalog->find($file))], 'box' => ''], "rotulo_{$file}.pdf");
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private function print(array $file, bool $isIndex): PdfBuilder
    {
        return ArchivePdf::make('archive-file', ['file' => $file, 'isIndex' => $isIndex], ($isIndex ? 'indice' : 'hoja_control')."_{$file['number']}.pdf", isLandscape: true);
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:300']], attributes: ['reason' => 'motivo'])['reason'];
    }

    private function employee(Request $request): string
    {
        return $request->validate(['identification_number' => ['required', 'string', 'max:50']], attributes: ['identification_number' => 'funcionario'])['identification_number'];
    }

    private function closingDay(Request $request): string
    {
        return $request->validate(['date' => ['required', 'date_format:Y-m-d']], attributes: ['date' => 'fecha de cierre'])['date'];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(ArchiveFileCatalog $catalog, ArchiveLocationTree $locations): array
    {
        return [
            'series' => $catalog::seriesOptions($catalog->openingSeries()),
            'supports' => ArchiveSupport::labels(),
            'access_levels' => AccessLevel::labels(),
            'locations' => $locations->active(),
            'today' => ArchiveClock::today(),
            'max_uploads' => ArchiveStorage::maxUploads(),
        ];
    }
}
