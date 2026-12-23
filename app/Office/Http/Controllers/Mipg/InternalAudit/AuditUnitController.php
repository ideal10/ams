<?php

namespace App\Office\Http\Controllers\Mipg\InternalAudit;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\InternalAudit\UnitKind;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\InternalAudit\AuditUnitCatalog;
use App\Office\Services\Mipg\InternalAudit\AuditUnitWriter;
use App\Office\Services\Mipg\OrganizationNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * MECI > Universo de Auditoría.
 */
class AuditUnitController extends Controller
{
    public function index(AuditUnitCatalog $units, OrganizationNames $names): Response
    {
        return Inertia::render('mipg/internal-audit/units/Index', [
            'units' => $units->all(),
            'missingProcesses' => $units->missingProcesses(),
            'kinds' => UnitKind::labels(),
            'dependencies' => $names->dependencyOptions(),
            'today' => ArchiveClock::today(),
        ]);
    }

    public function addProcesses(AuditUnitWriter $writer): JsonResponse
    {
        $added = $writer->addProcesses();

        return response()->json(['message' => $added === 0 ? 'Todos los procesos activos ya están en el universo.' : "Procesos agregados: {$added}."]);
    }

    public function store(Request $request, AuditUnitWriter $writer): JsonResponse
    {
        $unit = $writer->save(null, $this->data($request));

        return response()->json(['message' => "Guardado con el código {$unit->number}.", 'id' => $unit->number]);
    }

    public function update(Request $request, AuditUnit $unit, AuditUnitWriter $writer): JsonResponse
    {
        $writer->save($unit, $this->data($request));

        return response()->json(['message' => "Modificado el código {$unit->number}.", 'id' => $unit->number]);
    }

    /**
     * @return array{kind: string, name: string, dependency_code: int|null, owner_identification: string, legal_basis: string, last_audited_on: string|null, notes: string, is_active: bool}
     */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(UnitKind::class)],
            'name' => ['nullable', 'string', 'max:200'],
            'dependency_code' => ['nullable', 'integer'],
            'owner_identification' => ['nullable', 'string', 'max:30'],
            'legal_basis' => ['nullable', 'string', 'max:300'],
            'last_audited_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.ArchiveClock::today()],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ], attributes: [
            'kind' => 'tipo', 'name' => 'nombre', 'dependency_code' => 'dependencia', 'owner_identification' => 'responsable', 'legal_basis' => 'norma que obliga a auditarla',
            'last_audited_on' => 'última auditoría', 'notes' => 'observaciones', 'is_active' => 'estado',
        ]);

        return [
            'kind' => $data['kind'], 'name' => (string) ($data['name'] ?? ''), 'dependency_code' => isset($data['dependency_code']) ? (int) $data['dependency_code'] : null,
            'owner_identification' => (string) ($data['owner_identification'] ?? ''), 'legal_basis' => (string) ($data['legal_basis'] ?? ''), 'last_audited_on' => $data['last_audited_on'] ?? null,
            'notes' => (string) ($data['notes'] ?? ''), 'is_active' => (bool) $data['is_active'],
        ];
    }
}
