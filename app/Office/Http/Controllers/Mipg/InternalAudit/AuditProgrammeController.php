<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\Sampling;
use App\Office\Enums\Mipg\InternalAudit\TestKind;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Services\Mipg\InternalAudit\AuditRiskWriter;
use App\Office\Services\Mipg\InternalAudit\AuditTestWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * MECI > Auditorías: the risks, the controls and the work programme of one.
 */
class AuditProgrammeController extends Controller
{
    /** Creates the risk, or changes the one of the address. */
    public function saveRisk(Request $request, InternalAudit $audit, AuditRiskWriter $writer, ?string $risk = null): JsonResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:1000'],
            'probability' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'control' => ['nullable', 'string', 'max:1000'],
            'design' => ['nullable', 'array'],
            'design.*' => ['nullable', 'string', 'max:20'],
        ], attributes: ['description' => 'riesgo', 'probability' => 'probabilidad', 'impact' => 'impacto', 'control' => 'control']);
        $writer->save($audit, $risk, [
            'description' => $data['description'], 'probability' => (int) $data['probability'], 'impact' => (int) $data['impact'], 'control' => trim((string) ($data['control'] ?? '')), 'design' => array_filter($data['design'] ?? []),
        ]);

        return response()->json(['message' => 'Riesgo guardado.']);
    }

    public function deleteRisk(InternalAudit $audit, string $risk, AuditRiskWriter $writer): JsonResponse
    {
        $writer->delete($audit, $risk);

        return response()->json(['message' => 'Riesgo eliminado.']);
    }

    /** Creates the test, or changes the one of the address. */
    public function saveTest(Request $request, InternalAudit $audit, AuditTestWriter $writer, ?string $test = null): JsonResponse
    {
        $data = $request->validate([
            'risk' => ['nullable', 'string', 'size:26'],
            'kind' => ['required', Rule::enum(TestKind::class)],
            'name' => ['required', 'string', 'max:300'],
            'criterion' => ['required', 'string', 'max:1000'],
            'procedure' => ['required', 'string', 'max:5000'],
            'sampling' => ['required', Rule::enum(Sampling::class)],
            'population' => ['nullable', 'string', 'max:300'],
            'sample' => ['nullable', 'string', 'max:300'],
            'sampling_reason' => ['nullable', 'string', 'max:500'],
            'assigned_to' => ['required', 'string', 'size:26'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ], attributes: [
            'risk' => 'riesgo', 'kind' => 'tipo', 'name' => 'prueba', 'criterion' => 'criterio', 'procedure' => 'procedimiento', 'sampling' => 'muestreo', 'population' => 'población', 'sample' => 'muestra',
            'sampling_reason' => 'justificación de la muestra', 'assigned_to' => 'auditor', 'due_on' => 'fecha límite',
        ]);
        $writer->save($audit, $test, [
            'risk' => $data['risk'] ?? null, 'kind' => $data['kind'], 'name' => $data['name'], 'criterion' => $data['criterion'], 'procedure' => $data['procedure'], 'sampling' => $data['sampling'],
            'population' => (string) ($data['population'] ?? ''), 'sample' => (string) ($data['sample'] ?? ''), 'sampling_reason' => (string) ($data['sampling_reason'] ?? ''), 'assigned_to' => $data['assigned_to'], 'due_on' => $data['due_on'] ?? null,
        ]);

        return response()->json(['message' => 'Prueba guardada.']);
    }

    public function deleteTest(InternalAudit $audit, string $test, AuditTestWriter $writer): JsonResponse
    {
        $writer->delete($audit, $test);

        return response()->json(['message' => 'Prueba eliminada.']);
    }
}
