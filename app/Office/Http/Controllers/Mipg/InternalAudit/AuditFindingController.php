<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\InternalAudit\FindingWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MECI > Auditorías: the findings of one.
 */
class AuditFindingController extends Controller
{
    /** Creates the finding, or changes the one of the address. */
    public function save(Request $request, InternalAudit $audit, FindingWriter $writer, ?string $finding = null): JsonResponse
    {
        $text = ['required', 'string', 'max:10000'];
        $data = $request->validate([
            'test' => ['nullable', 'string', 'size:26'],
            'title' => ['required', 'string', 'max:300'],
            'criterion' => $text, 'condition' => $text, 'cause' => $text, 'effect' => $text, 'recommendation' => $text,
            'probability' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'is_materialized' => ['required', 'boolean'],
        ], attributes: [
            'test' => 'prueba', 'title' => 'título', 'criterion' => 'criterio', 'condition' => 'condición', 'cause' => 'causa', 'effect' => 'efecto', 'recommendation' => 'recomendación',
            'probability' => 'probabilidad', 'impact' => 'impacto', 'is_materialized' => 'riesgo materializado',
        ]);
        $writer->save($audit, $finding, [...$data, 'test' => $data['test'] ?? null, 'probability' => (int) $data['probability'], 'impact' => (int) $data['impact'], 'is_materialized' => (bool) $data['is_materialized']]);

        return response()->json(['message' => 'Hallazgo guardado.']);
    }

    public function delete(InternalAudit $audit, string $finding, FindingWriter $writer): JsonResponse
    {
        $writer->delete($audit, $finding);

        return response()->json(['message' => 'Hallazgo eliminado.']);
    }

    public function communicate(Request $request, InternalAudit $audit, FindingWriter $writer): JsonResponse
    {
        $data = $request->validate(['meeting_on' => ['required', 'date_format:Y-m-d'], 'answers_until' => ['required', 'date_format:Y-m-d']], attributes: ['meeting_on' => 'reunión preliminar', 'answers_until' => 'plazo para responder']);
        $writer->communicate($audit, $data['meeting_on'], $data['answers_until']);

        return response()->json(['message' => 'Resultados comunicados. El auditado los ve en Mis Auditorías.']);
    }

    public function decide(Request $request, InternalAudit $audit, string $finding, FindingWriter $writer): JsonResponse
    {
        $data = $request->validate(['is_confirmed' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:2000']], attributes: ['is_confirmed' => 'decisión', 'reason' => 'motivo']);
        $writer->decide($audit, $finding, (bool) $data['is_confirmed'], trim((string) ($data['reason'] ?? '')));

        return response()->json(['message' => $data['is_confirmed'] ? 'Hallazgo confirmado.' : 'Hallazgo retirado.']);
    }
}
