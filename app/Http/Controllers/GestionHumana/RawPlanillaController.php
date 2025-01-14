<?php

namespace App\Http\Controllers\GestionHumana;

use App\Enums\GestionHumana\OperadorPlanilla;
use App\Helpers\GestionHumana\ParsePlanilla;
use App\Http\Controllers\Controller;
use App\Http\Requests\GestionHumana\StoreRawPlanillaRequest;
use App\Models\GestionHumana\RawPlanilla;
use Illuminate\Support\Facades\Storage;

class RawPlanillaController extends Controller
{
    public function index()
    {
        return inertia('GestionHumana/RawPlanillas/Index', [
            'rawPlanillas' => RawPlanilla::withTrashed()->with(['user'])->get()->toArray()
        ]);
    }

    public function create()
    {
        return inertia('GestionHumana/RawPlanillas/Create');
    }

    public function store(StoreRawPlanillaRequest $request)
    {
        $data = $request->validated();

        $filename = $data['file']->getClientOriginalName();
        $path = $data['file']->store('planillas');
        $operador = OperadorPlanilla::SOI;

        $rawPlanilla = RawPlanilla::create([
            'filename' => $filename,
            'path' => $path,
            'vigencia' => $data['vigencia'],
            'mes' => $data['mes'],
            'operador' => $operador,
            'user_id' => $request->user()?->id,
        ]);

        try {
            new ParsePlanilla($path, $rawPlanilla);
        } catch (\Exception $e) {
            Storage::delete($path);
            $rawPlanilla->forceDelete();

            return redirect()->back()->withErrors(['parse' => 'Error al procesar la planilla: ' . $e->getMessage()]);
        }

        return to_route('raw_planillas.index')->with('success', 'Planilla cargada y procesada correctamente.');
    }

    public function show(RawPlanilla $rawPlanilla)
    {
        return inertia('GestionHumana/RawPlanillas/Show', [
            'rawPlanilla' => $rawPlanilla->load(['user', 'hum_operadores_planillas_dets'])->toArray(),
        ]);
    }

    public function destroy(RawPlanilla $rawPlanilla)
    {
        if ($rawPlanilla->is_aprobada ?? false) {
            return redirect()->back()->withErrors(['delete' => 'No se puede anular esta planilla porque ya fue aprobada.']);
        }

        Storage::delete($rawPlanilla->path);
        $rawPlanilla->delete();

        return to_route('raw_planillas.index')->with('success', 'Planilla anulada correctamente.');
    }
}
