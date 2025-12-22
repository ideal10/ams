<?php

namespace App\Organization\Http\Controllers\GestionHumana;

use App\Helpers\FinancieroAuditoria;
use App\Http\Controllers\Controller;
use App\Organization\Enums\GestionHumana\OperadorPlanilla;
use App\Organization\Helpers\GestionHumana\ParsePlanilla;
use App\Organization\Http\Requests\GestionHumana\StoreRawPlanillaRequest;
use App\Organization\Models\GestionHumana\RawPlanilla;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Storage;

class RawPlanillaController extends Controller
{
    protected const INERTIA_PREFIX = 'GestionHumana/RawPlanillas';
    protected const ROUTE_PREFIX = 'raw_planillas';

    private FinancieroAuditoria $auditoria;

    public function __construct()
    {
        $this->auditoria = new FinancieroAuditoria('hum_auditoria', 'hum_funciones', 'hum_funciones_id');
    }

    public function index()
    {
        return inertia(static::INERTIA_PREFIX.'/Index', [
            'rawPlanillas' => RawPlanilla::withTrashed()->with(['user'])->get()->toArray()
        ]);
    }

    public function create()
    {
        $DB = tenant()->legacyDatabase();

        $vigencias = $DB->table('admbloqueoanio')
            ->where('bloqueado', 'N')
            ->pluck('anio')
            ->map(fn ($x) => ['value' => $x, 'name' => $x]);

        tenant()->legacyDatabaseClose();

        $operador = OperadorPlanilla::tryFrom(tenant('operador_planilla')) ?? OperadorPlanilla::SOI;

        return inertia(static::INERTIA_PREFIX.'/Create', [
            'vigencias' => $vigencias,
            'operador' => $operador,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'vigencia' => 'required|date_format:Y|after:1970|before:today',
            'mes' => 'required|integer|min:1|max:12',
            'file' => 'required|file|mimes:xls,xlsx',
        ]);

        $filename = $data['file']->getClientOriginalName();
        $path = $data['file']->store('planillas');
        $operador = OperadorPlanilla::tryFrom(tenant('operador_planilla')) ?? OperadorPlanilla::SOI;

        $rawPlanilla = RawPlanilla::create([
            'filename' => $filename,
            'path' => $path,
            'vigencia' => $data['vigencia'],
            'mes' => $data['mes'],
            'operador' => $operador,
            'user_id' => $request->user()?->id,
        ]);

        try {
            $parser = new ParsePlanilla($path, $rawPlanilla);
            $parser->resolveAndParse();

            $this->auditoria->insert($request, 'Crear', $rawPlanilla->id, 'Cargue Planillas Nomina');
        } catch (\Exception $e) {
            Storage::delete($path);
            $rawPlanilla->hum_operadores_planillas_dets()->delete();
            $rawPlanilla->forceDelete();

            return redirect()->back()->withErrors(['parse' => 'Error al procesar la planilla: ' . $e->getMessage()]);
        }

        return to_route(static::ROUTE_PREFIX.'.index')->with('success', 'Planilla cargada y procesada correctamente.');
    }

    public function show(RawPlanilla $rawPlanilla)
    {
        return inertia(static::INERTIA_PREFIX.'/Show', [
            'rawPlanilla' => $rawPlanilla->load(['user', 'hum_operadores_planillas_dets'])->toArray(),
        ]);
    }

    public function destroy(Request $request, RawPlanilla $rawPlanilla)
    {
        if ($rawPlanilla->is_aprobada ?? false) {
            return redirect()->back()->withErrors(['delete' => 'No se puede anular esta planilla porque ya fue aprobada.']);
        }

        $this->auditoria->insert($request, 'Anular', $rawPlanilla->id, 'Cargue Planillas Nomina');

        Storage::delete($rawPlanilla->path);
        $rawPlanilla->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('success', 'Planilla anulada correctamente.');
    }
}
