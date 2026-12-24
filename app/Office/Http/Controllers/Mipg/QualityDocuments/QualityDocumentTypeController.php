<?php

namespace App\Office\Http\Controllers\Mipg\QualityDocuments;

use App\Http\Controllers\Controller;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentType;
use App\Office\Models\Mipg\QualityDocuments\QualityPolicy;
use App\Office\Services\Mipg\QualityDocuments\QualityDocumentCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parametrización > MIPG > Tipos de Documento de Calidad, and the policies
 * the type Política is divided into.
 */
class QualityDocumentTypeController extends Controller
{
    public function index(QualityDocumentCatalog $documents): Response
    {
        return Inertia::render('mipg/quality-document-types/Index', $documents->options());
    }

    public function store(Request $request): JsonResponse
    {
        return self::created(QualityDocumentType::class, $this->type($request));
    }

    public function update(Request $request, QualityDocumentType $type): JsonResponse
    {
        $type->update($this->type($request, $type));

        return response()->json(['message' => 'Guardado. Los códigos de los documentos que ya existen no cambian.']);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        return self::created(QualityPolicy::class, $this->policy($request));
    }

    public function updatePolicy(Request $request, QualityPolicy $policy): JsonResponse
    {
        $policy->update($this->policy($request));

        return response()->json(['message' => 'Guardado.']);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $data
     */
    private static function created(string $model, array $data): JsonResponse
    {
        $number = DB::transaction(function () use ($model, $data): int {
            $number = (int) $model::query()->lockForUpdate()->max('number') + 1;
            $model::query()->create(['number' => $number, ...$data]);

            return $number;
        });

        return response()->json(['message' => "Guardado con el código {$number}."]);
    }

    /**
     * The prefix of the policies is fixed: the application knows them by it.
     *
     * @return array{name: string, prefix: string, is_active: bool}
     */
    private function type(Request $request, ?QualityDocumentType $type = null): array
    {
        $request->merge(['prefix' => mb_strtoupper(trim((string) $request->string('prefix')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'is_active' => ['required', 'boolean'],
            'prefix' => ['required', 'regex:/^[A-Z0-9]{1,5}$/', Rule::unique(QualityDocumentType::class)->ignore($type), ...($type?->isPolicy() ? [Rule::in([$type->prefix])] : [])],
        ], ['prefix.regex' => 'El prefijo lleva hasta 5 letras o números.', 'prefix.in' => 'El prefijo de las políticas no se puede cambiar.'], ['name' => 'nombre', 'prefix' => 'prefijo', 'is_active' => 'estado']);

        return ['name' => trim($data['name']), 'prefix' => $data['prefix'], 'is_active' => (bool) $data['is_active']];
    }

    /**
     * @return array{name: string, is_active: bool}
     */
    private function policy(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'is_active' => ['required', 'boolean']], attributes: ['name' => 'nombre', 'is_active' => 'estado']);

        return ['name' => trim($data['name']), 'is_active' => (bool) $data['is_active']];
    }
}
