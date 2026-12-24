<?php

namespace App\Office\Http\Controllers\Mipg\QualityDocuments;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\QualityDocuments\QualityDocumentStatus;
use App\Office\Exceptions\Mipg\QualityDocuments\QualityDocumentException;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentType;
use App\Office\Models\Mipg\QualityDocuments\QualityPolicy;
use App\Office\Services\Financiero\FinancieroOrganization;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use App\Office\Services\Mipg\QualityDocuments\QualityDocumentCatalog;
use App\Office\Services\Mipg\QualityDocuments\QualityDocumentImporter;
use App\Office\Services\Mipg\QualityDocuments\QualityDocumentWriter;
use App\Office\Services\Mipg\QualityDocuments\VersionNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Herramientas MIPG > Documentos de Calidad.
 */
class QualityDocumentController extends Controller
{
    public function index(QualityDocumentCatalog $documents): Response
    {
        return Inertia::render('mipg/quality-documents/Index', [
            'documents' => $documents->all(), 'statuses' => QualityDocumentStatus::labels(), ...$documents->options(), 'pendingFiles' => QualityDocumentImporter::pendingFiles(), 'today' => ArchiveClock::today(),
        ]);
    }

    public function excel(Request $request, QualityDocumentCatalog $documents): StreamedResponse
    {
        $filters = array_map(fn (string $filter): string => (string) $request->string($filter), ['search' => 'search', 'process' => 'process', 'type' => 'type', 'status' => 'status']);

        return ArchiveSpreadsheet::download($documents->spreadsheet($filters), 'documentos_de_calidad.xlsx');
    }

    public function changes(Request $request, QualityDocumentCatalog $documents): Response
    {
        $year = self::year($request);

        return Inertia::render('mipg/quality-documents/Changes', ['year' => $year, 'years' => $documents->years(), 'versions' => $documents->changes($year)]);
    }

    public function changesExcel(Request $request, QualityDocumentCatalog $documents): StreamedResponse
    {
        $year = self::year($request);

        return ArchiveSpreadsheet::download($documents->changesSpreadsheet($year), "cambios_documentos_de_calidad_{$year}.xlsx");
    }

    /**
     * The employees the responsible is picked from, one row per position.
     */
    public function employees(FinancieroOrganization $organization): JsonResponse
    {
        return response()->json(['people' => $organization->employees()]);
    }

    public function bring(QualityDocumentImporter $importer): JsonResponse
    {
        $brought = $importer->bring();

        return response()->json(['pending_files' => $brought['pending_files'], 'message' => implode("\n", array_filter([
            $brought['added'] > 0 ? "Documentos traídos: {$brought['added']}." : 'No había documentos nuevos.',
            $brought['without_process'] > 0 ? "Sin proceso: {$brought['without_process']}. Abra cada uno y asígnele el suyo." : '',
            $brought['without_file'] > 0 ? "Sin archivo en Ideal 10: {$brought['without_file']}." : '',
        ]))]);
    }

    public function bringFiles(QualityDocumentImporter $importer): JsonResponse
    {
        return response()->json(['pending_files' => $importer->files()]);
    }

    public function show(QualityDocument $document, QualityDocumentCatalog $documents): Response
    {
        return Inertia::render('mipg/quality-documents/Show', [
            'document' => $documents->detail($document), 'neighbors' => $documents->neighbors($document), ...$documents->options(), 'today' => ArchiveClock::today(),
        ]);
    }

    public function store(Request $request, QualityDocumentWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'process' => ['required', 'integer', Rule::exists(QualityProcess::class, 'number')], 'type' => ['required', 'integer', Rule::exists(QualityDocumentType::class, 'number')],
            ...self::documentRules(), ...self::versionRules(), 'file' => ['required', 'file'],
        ], self::MESSAGES, self::NAMES);
        $document = $writer->create([...self::document($data), 'process' => (int) $data['process'], 'type' => (int) $data['type']], self::version($data), $request->file('file'), $request->user('office')->id);

        return response()->json(['message' => "Guardado con el código {$document->code}.", 'id' => $document->code]);
    }

    public function update(Request $request, QualityDocument $document, QualityDocumentWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'process' => ['nullable', 'integer', Rule::exists(QualityProcess::class, 'number')], ...self::documentRules(), ...self::versionRules(), 'file' => ['nullable', 'file'],
        ], self::MESSAGES, self::NAMES);
        $writer->correct($document, [...self::document($data), 'process' => isset($data['process']) ? (int) $data['process'] : null], self::version($data), $request->file('file'));

        return response()->json(['message' => 'Documento guardado.', 'id' => $document->code]);
    }

    public function addVersion(Request $request, QualityDocument $document, QualityDocumentWriter $writer): JsonResponse
    {
        $data = $request->validate([...self::versionRules(), 'file' => ['required', 'file']], self::MESSAGES, self::NAMES);
        $writer->addVersion($document, self::version($data), $request->file('file'), $request->user('office')->id);

        return response()->json(['message' => "Versión {$data['version']} guardada.", 'id' => $document->code]);
    }

    public function improve(QualityDocument $document, QualityDocumentWriter $writer): JsonResponse
    {
        $writer->changeStatus($document, QualityDocumentStatus::InImprovement);

        return response()->json(['message' => 'El documento quedó en mejora. Vuelve a estar vigente al agregar la nueva versión.']);
    }

    public function repeal(Request $request, QualityDocument $document, QualityDocumentWriter $writer): JsonResponse
    {
        $reason = trim($request->validate(['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => 'motivo'])['reason']);
        $writer->changeStatus($document, QualityDocumentStatus::Repealed, $reason);

        return response()->json(['message' => 'Documento derogado.']);
    }

    public function restore(QualityDocument $document, QualityDocumentWriter $writer): JsonResponse
    {
        $writer->changeStatus($document, QualityDocumentStatus::Current);

        return response()->json(['message' => 'El documento está vigente otra vez.']);
    }

    public function file(Request $request, QualityDocument $document, int $number, ArchiveStorage $storage): StreamedResponse
    {
        $file = $document->versions()->where('number', $number)->firstOrFail()->stored();

        return $file === null ? throw new QualityDocumentException('without_file') : $storage->serve($file, $request->boolean('download'));
    }

    private const array MESSAGES = ['version.regex' => 'Escriba la versión como 1.0.'];

    private const array NAMES = [
        'process' => 'proceso', 'type' => 'tipo de documento', 'policy' => 'política', 'title' => 'título', 'alternate_code' => 'código alterno', 'version' => 'versión', 'approved_on' => 'fecha de aprobación',
        'responsible' => 'responsable', 'is_change' => 'mejora o cambio', 'changes' => 'descripción', 'file' => 'archivo',
    ];

    /**
     * @return array<string, list<mixed>>
     */
    private static function documentRules(): array
    {
        return ['policy' => ['nullable', 'integer', Rule::exists(QualityPolicy::class, 'number')], 'title' => ['required', 'string', 'max:200'], 'alternate_code' => ['nullable', 'string', 'max:50']];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function versionRules(): array
    {
        return [
            'version' => ['required', 'string', 'regex:'.VersionNumber::FORMAT], 'approved_on' => ['required', 'date_format:Y-m-d'], 'responsible' => ['required', 'string', 'max:30'], 'is_change' => ['required', 'boolean'],
            'changes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{policy: int|null, title: string, alternate_code: string}
     */
    private static function document(array $data): array
    {
        return ['policy' => isset($data['policy']) ? (int) $data['policy'] : null, 'title' => trim($data['title']), 'alternate_code' => trim((string) ($data['alternate_code'] ?? ''))];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{version: string, approved_on: string, responsible: string, is_change: bool, changes: string}
     */
    private static function version(array $data): array
    {
        return ['version' => $data['version'], 'approved_on' => $data['approved_on'], 'responsible' => $data['responsible'], 'is_change' => (bool) $data['is_change'], 'changes' => trim((string) ($data['changes'] ?? ''))];
    }

    private static function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 1980 && $year <= 2100 ? $year : ArchiveClock::now()->year;
    }
}
