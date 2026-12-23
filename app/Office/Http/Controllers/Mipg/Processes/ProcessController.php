<?php

namespace App\Office\Http\Controllers\Mipg\Processes;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\Processes\ProcessClassification;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Services\Financiero\FinancieroOrganization;
use App\Office\Services\Mipg\OrganizationNames;
use App\Office\Services\Mipg\Processes\ProcessWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parametrización > MIPG > Procesos.
 */
class ProcessController extends Controller
{
    /** What Financiero let people type; a longer one stays only if it was there. */
    private const int PREFIX_LENGTH = 3;

    public function index(OrganizationNames $names): Response
    {
        return Inertia::render('mipg/processes/Index', [
            'processes' => QualityProcess::query()->orderBy('number')->get()->map(fn (QualityProcess $process): array => [
                ...$process->only(['id', 'number', 'name', 'prefix', 'is_active', 'dependency_code', 'dependency_name', 'owner_identification', 'owner_name']),
                'classification' => $process->classification->value,
                'classification_label' => $process->classification->label(),
            ])->all(),
            'classifications' => ProcessClassification::labels(),
            'dependencies' => $names->dependencyOptions(),
        ]);
    }

    /**
     * The employees somebody in charge is picked from, one row per position.
     */
    public function employees(FinancieroOrganization $organization): JsonResponse
    {
        return response()->json(['people' => $organization->employees()]);
    }

    public function bring(Request $request, ProcessWriter $writer): JsonResponse
    {
        $brought = $writer->bring((string) $request->user('office')->identification_number);
        $documents = array_sum(array_column($brought['orphan_documents'], 'documents'));

        return response()->json(['message' => "Procesos traídos: {$brought['processes']}. Desde ahora se crean y editan aquí."
            .($documents > 0 ? "\nEn Ideal 10 hay {$documents} documentos de calidad de procesos que ya no existen (códigos ".implode(', ', array_column($brought['orphan_documents'], 'process')).'). No se cambiaron.' : '')]);
    }

    public function store(Request $request, ProcessWriter $writer): JsonResponse
    {
        $process = $writer->save(null, $this->data($request), (string) $request->user('office')->identification_number);

        return response()->json(['message' => "Guardado con el código {$process->number}.", 'id' => $process->number]);
    }

    public function update(Request $request, QualityProcess $process, ProcessWriter $writer): JsonResponse
    {
        $writer->save($process, $this->data($request, $process), (string) $request->user('office')->identification_number);

        return response()->json(['message' => "Modificado el código {$process->number}.", 'id' => $process->number]);
    }

    /**
     * @return array{name: string, classification: string, prefix: string, is_active: bool, dependency_code: int|null, owner_identification: string}
     */
    private function data(Request $request, ?QualityProcess $process = null): array
    {
        $keepsPrefix = $process !== null && $request->input('prefix') === $process->prefix;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'classification' => ['required', Rule::enum(ProcessClassification::class)],
            'prefix' => ['required', 'string', ...($keepsPrefix ? [] : ['regex:/^[A-Za-z0-9]+$/', 'max:'.self::PREFIX_LENGTH]), Rule::unique(QualityProcess::class)->ignore($process)],
            'is_active' => ['required', 'boolean'],
            'dependency_code' => ['nullable', 'integer'],
            'owner_identification' => ['nullable', 'string', 'max:30'],
        ], ['prefix.regex' => 'El prefijo solo lleva letras y números.'], ['name' => 'nombre', 'classification' => 'clase', 'prefix' => 'prefijo', 'is_active' => 'estado', 'dependency_code' => 'dependencia', 'owner_identification' => 'responsable']);

        return [
            'name' => $data['name'], 'classification' => $data['classification'], 'prefix' => $data['prefix'], 'is_active' => (bool) $data['is_active'],
            'dependency_code' => isset($data['dependency_code']) ? (int) $data['dependency_code'] : null, 'owner_identification' => (string) ($data['owner_identification'] ?? ''),
        ];
    }
}
