<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\TestResult;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\InternalAudit\AuditDocumentWriter;
use App\Office\Services\Mipg\InternalAudit\InformationRequestWriter;
use App\Office\Services\Mipg\InternalAudit\InternalAuditFiles;
use App\Office\Services\Mipg\InternalAudit\WorkingPaperWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MECI > Auditorías: the information asked for, the working papers and the
 * documents of one.
 */
class AuditExecutionController extends Controller
{
    /** Creates the request, or changes the one of the address. */
    public function saveRequest(Request $request, InternalAudit $audit, InformationRequestWriter $writer, ?string $information = null): JsonResponse
    {
        $data = $request->validate(['description' => ['required', 'string', 'max:5000'], 'due_on' => ['required', 'date_format:Y-m-d']], attributes: ['description' => 'información que se pide', 'due_on' => 'fecha límite']);
        $writer->save($audit, $information, $data['description'], $data['due_on']);

        return response()->json(['message' => 'Solicitud guardada.']);
    }

    public function deleteRequest(InternalAudit $audit, string $information, InformationRequestWriter $writer): JsonResponse
    {
        $writer->delete($audit, $information);

        return response()->json(['message' => 'Solicitud eliminada.']);
    }

    /** Takes the answer, or returns it when it has a reason. */
    public function reviewRequest(Request $request, InternalAudit $audit, string $information, InformationRequestWriter $writer): JsonResponse
    {
        $reason = trim((string) ($request->validate(['reason' => ['nullable', 'string', 'max:1000']], attributes: ['reason' => 'motivo'])['reason'] ?? ''));
        $writer->review($audit, $information, $reason);

        return response()->json(['message' => $reason === '' ? 'Información recibida.' : 'Solicitud devuelta al auditado.']);
    }

    public function savePaper(Request $request, InternalAudit $audit, string $test, WorkingPaperWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::enum(TestResult::class)],
            'sources' => ['nullable', 'string', 'max:1000'],
            'details' => ['nullable', 'string', 'max:20000'],
            'conclusion' => ['nullable', 'string', 'max:5000'],
            ...InternalAuditFiles::rules(),
        ], attributes: ['result' => 'resultado', 'sources' => 'fuentes', 'details' => 'detalle', 'conclusion' => 'conclusión', 'files' => 'archivos']);
        $writer->save($audit, $test, [
            'result' => $data['result'], 'sources' => (string) ($data['sources'] ?? ''), 'details' => (string) ($data['details'] ?? ''), 'conclusion' => (string) ($data['conclusion'] ?? ''),
        ], $data['files'] ?? []);

        return response()->json(['message' => 'Papel de trabajo guardado.']);
    }

    public function finishPaper(InternalAudit $audit, string $test, WorkingPaperWriter $writer): JsonResponse
    {
        $writer->finish($audit, $test);

        return response()->json(['message' => 'Papel de trabajo terminado. Falta que otra persona lo revise.']);
    }

    /** Approves it, or sends it back when it has a note. */
    public function reviewPaper(Request $request, InternalAudit $audit, string $test, WorkingPaperWriter $writer): JsonResponse
    {
        $note = trim((string) ($request->validate(['note' => ['nullable', 'string', 'max:1000']], attributes: ['note' => 'observación'])['note'] ?? ''));
        $writer->review($audit, $test, $note);

        return response()->json(['message' => $note === '' ? 'Papel de trabajo revisado.' : 'Papel de trabajo devuelto.']);
    }

    public function attach(Request $request, InternalAudit $audit, AuditDocumentWriter $writer): JsonResponse
    {
        $rules = InternalAuditFiles::rules();
        $rules['files'][0] = 'required';
        $writer->attach($audit, $request->validate($rules, attributes: ['files' => 'archivos'])['files']);

        return response()->json(['message' => 'Documentos agregados.']);
    }

    public function document(Request $request, InternalAudit $audit, string $document, InternalAuditFiles $files): StreamedResponse
    {
        return $files->serve(InternalAuditFiles::of($audit, $document), $request->boolean('download'));
    }

    public function deleteDocument(InternalAudit $audit, string $document, AuditDocumentWriter $writer): JsonResponse
    {
        $writer->delete($audit, $document);

        return response()->json(['message' => 'Documento eliminado.']);
    }
}
