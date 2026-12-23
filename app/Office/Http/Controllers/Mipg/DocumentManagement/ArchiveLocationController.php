<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationTree;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestión documental > Ubicaciones de archivo.
 */
class ArchiveLocationController extends Controller
{
    public function __construct(private ArchiveLocationTree $tree, private ArchiveLocationWriter $writer) {}

    public function index(Request $request): Response
    {
        return Inertia::render('mipg/document-management/locations/Index', [
            'locations' => $this->tree->all(),
            'archives' => ArchiveStage::withLocations(),
            'marked' => $request->integer('marked') ?: null,
        ]);
    }

    /**
     * "Agregar aquí" of a place opens it with the archive, the kind and the
     * place that holds the new one.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('mipg/document-management/locations/Form', [
            'location' => null,
            'neighbors' => null,
            'initial' => [
                'archive' => (ArchiveStage::tryFrom($request->string('archive')->toString()) ?? ArchiveStage::Management)->value,
                'kind' => (LocationKind::tryFrom($request->string('kind')->toString()) ?? LocationKind::Deposit)->value,
                'holder' => $request->integer('holder') ?: null,
            ],
            'options' => $this->options(),
        ]);
    }

    public function show(ArchiveLocation $location): Response
    {
        return Inertia::render('mipg/document-management/locations/Form', [
            'location' => $this->tree->detail($location),
            'neighbors' => Neighbors::of($location),
            'initial' => null,
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'archive' => ['required', Rule::in(array_keys(ArchiveStage::withLocations()))],
            'kind' => ['required', Rule::enum(LocationKind::class)],
            'holder' => ['nullable', 'integer'],
            ...$this->rules(),
        ], attributes: $this->names());
        $location = $this->writer->create(ArchiveStage::from($data['archive']), LocationKind::from($data['kind']), isset($data['holder']) ? (int) $data['holder'] : null, $data['code'], $data['name'] ?? '');

        return response()->json(['message' => "Guardado con el código {$location->number}.", 'id' => $location->number]);
    }

    public function update(Request $request, ArchiveLocation $location): JsonResponse
    {
        $data = $request->validate($this->rules(), attributes: $this->names());
        $this->writer->update($location, $data['code'], $data['name'] ?? '');

        return response()->json(['message' => "Modificado el código {$location->number}.", 'id' => $location->number]);
    }

    public function activeToggle(Request $request, ArchiveLocation $location): JsonResponse
    {
        $this->writer->changeStatus($location, $request->validate(['is_active' => ['required', 'boolean']])['is_active']);

        return response()->json(['message' => 'Estado actualizado.']);
    }

    /**
     * @return array<string, list<string>>
     */
    private function rules(): array
    {
        return ['code' => ['required', 'string', 'max:20'], 'name' => ['nullable', 'string', 'max:100']];
    }

    /**
     * @return array<string, string>
     */
    private function names(): array
    {
        return ['archive' => 'archivo', 'kind' => 'tipo', 'holder' => 'ubicación que la contiene', 'code' => 'número o letra', 'name' => 'nombre'];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return ['archives' => ArchiveStage::withLocations(), 'kinds' => LocationKind::labels(), 'locations' => $this->tree->active()];
    }
}
