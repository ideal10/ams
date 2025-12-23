<?php

namespace App\Organization\Http\Controllers\Treasury;

use App\Http\Controllers\Controller;
use App\Organization\Models\Treasury\PazYSalvo;
use App\Organization\Models\Treasury\Predio;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class PazYSalvoController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()->cannot('viewAny', PazYSalvo::class)) {
            abort(403, 'El usuario no tiene permisos para listar paz y salvos');
        }

        return inertia('PazYSalvos/Index', [
            'pazYSalvos' => PazYSalvo::withTrashed()->orderByDesc('id')->get()->map(function ($pazYSalvo) {
                return [
                    'id' => $pazYSalvo->id,
                    'created_at' => $pazYSalvo->created_at,
                    'codigo_catastro' => $pazYSalvo->data['codigo_catastro'],
                    'contribuyente' => $pazYSalvo->data['documento'] . ' - ' . $pazYSalvo->data['nombre_propietario'],
                    'hasta' => $pazYSalvo->data['hasta'],
                    'tesorecibocaja_id' => $pazYSalvo->data['tesorecibocaja_id'],
                    'canDelete' => now() < $pazYSalvo->data['hasta'],
                    'state' => ! $pazYSalvo->trashed()
                ];
            })
        ]);
    }

    public function search(Request $request)
    {
        return inertia('PazYSalvos/Search', [
            'predios' => Predio::search($request->input('searchQuery'), false)
        ]);
    }

    public function create(Request $request)
    {
        if ($request->user()->cannot('create', PazYSalvo::class)) {
            abort(403, 'El usuario no tiene permisos para crear paz y salvos');
        }

        $predio = Predio::find($request->input('predio'));
        $predio_show = Predio::show($predio, false);

        return inertia('PazYSalvos/Create', [
            'predio' => $predio_show,
            'propietarios' => $predio->propietarios()
                ->select(['orden', 'documento', 'nombre_propietario'])
                ->distinct()
                ->whereNot('orden', $predio_show['orden'])
                ->orderByDesc('created_at')
                ->get()->map(function ($propietario) use ($predio) {
                    $propietario->id = $predio->propietarios()
                        ->select('id')
                        ->where([
                            ['orden', '=', $propietario->orden],
                            ['documento', '=', $propietario->documento],
                            ['nombre_propietario', '=', $propietario->nombre_propietario]
                        ])
                        ->first()->id;

                    return [
                        'id' => $propietario->id,
                        'orden' => $propietario->orden,
                        'documento' => $propietario->documento,
                        'nombre_propietario' => $propietario->nombre_propietario
                    ];
                })
        ]);
    }

    public function store(Request $request)
    {
        if ($request->data['tesorecibocaja_id'] != 0) {
            $DB = tenant()->legacyDatabase();
            $exists = $DB->table('tesoreciboscaja')->whereNot('estado', 'N')->where('id_recibos', $request->data['tesorecibocaja_id'])->exists();
            tenant()->legacyDatabaseClose();

            if (! $exists) {
                return response()->json(['error' => 'El recibo de caja no existe o se encuentra anulado.']);
            } else if (PazYSalvo::where('data->tesorecibocaja_id', $request->data['tesorecibocaja_id'])->exists()) {
                return response()->json(['error' => 'El recibo de caja ya está asociado a un paz y salvo.']);
            }
        }

        $pazYSalvo = PazYSalvo::create([
            'ip' => $request->ip(),
            'data' => array_merge($request->input('data'), ['hasta' => now()->endOfYear()->toISOString(true)]),
            'user_id' => Auth::user()->id
        ]);

        return response()->json(['id' => $pazYSalvo->id]);
    }

    public function show(PazYSalvo $pazYSalvo)
    {
        if ($pazYSalvo->data['private'] ?? false) {
            if ((! Auth::check()) || (! Gate::authorize('view', $pazYSalvo))) {
                abort(403, 'El usuario no tiene permisos para ver este paz y salvo');
            }
        }

        $DB = tenant()->legacyDatabase();

        $firma = $DB->table('firmaspdf_det')
            ->where('estado', 'S')
            ->where('idfirmas', 8)
            ->orderBy('orden')
            ->first(['funcionario', 'titulo']);

        tenant()->legacyDatabaseClose();

        return Pdf::loadView('pdf.paz_y_salvo', [
            'pazYSalvo' => (object) [
                'id' => $pazYSalvo->id,
                'ip' => $pazYSalvo->ip,
                'data' => array_merge($pazYSalvo->data, ['firma' => $firma]),
                'user' => $pazYSalvo->user,
                'created_at' => $pazYSalvo->created_at
            ]
        ])->stream($pazYSalvo->id . '_' . now()->format('YmdHis') . '_paz-y-salvo.pdf');
    }

    public function destroy(PazYSalvo $pazYSalvo, Request $request)
    {
        if ($request->user()->cannot('delete', $pazYSalvo)) {
            abort(403, 'El usuario no tiene permisos para eliminar este paz y salvo');
        }

        if (! $pazYSalvo->trashed()) {
            $pazYSalvo->delete();
        }

        return back();
    }
}
