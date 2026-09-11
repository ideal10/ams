<?php

namespace App\Http\Controllers\Tesoreria;

use App\Models\Tesoreria\EstadoCuenta;
use App\Models\Tesoreria\Predio;
use App\Exports\Tesoreria\EstadoCuentasExport;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\UnauthorizedException;
use Maatwebsite\Excel\Facades\Excel;

class EstadoCuentaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->input('searchQuery') ?? $request->input('search');
        $perPage = (int) $request->input('per_page', 10);
        if ($perPage <= 0 || $perPage > 100) {
            $perPage = 10;
        }

        $query = EstadoCuenta::orderByDesc('id');

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('data->codigo_catastro', 'like', "%{$search}%")
                    ->orWhere('data->documento', 'like', "%{$search}%")
                    ->orWhere('data->nombre_propietario', 'like', "%{$search}%")
                    ->orWhere('data->direccion', 'like', "%{$search}%");
            });
        }

        $estadoCuentas = $query->paginate($perPage)
            ->withQueryString()
            ->through(function ($estadoCuenta) {
                return [
                    'id' => $estadoCuenta->id,
                    'created_at' => $estadoCuenta->created_at,
                    'codigo_catastro' => $estadoCuenta->data['codigo_catastro'] ?? '',
                    'contribuyente' => ($estadoCuenta->data['documento'] ?? '') . ' - ' . ($estadoCuenta->data['nombre_propietario'] ?? ''),
                    'direccion' => $estadoCuenta->data['direccion'] ?? '',
                    'total' => $estadoCuenta->data['totales']['liquidacion'] ?? 0,
                    'state' => true
                ];
            });

        return inertia('EstadoCuentas/Index', [
            'estadoCuentas' => $estadoCuentas,
            'filters' => [
                'searchQuery' => $search,
                'per_page' => $perPage
            ]
        ]);
    }

    /**
     * Display a search listing of predios.
     */
    public function search(Request $request)
    {
        return inertia('EstadoCuentas/Search', [
            'predios' => Predio::search($request->input('searchQuery'), false)
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $predio = Predio::find($request->input('predio'));
        $predio_show = Predio::show($predio, false);

        return inertia('EstadoCuentas/Create', [
            'predio' => $predio_show,
            'propietarios' => $predio->propietarios()
                ->select(['id', 'orden', 'documento', 'nombre_propietario'])
                ->orderByDesc('created_at')
                ->get()
                ->unique('orden')
                ->values()
                ->map(function ($propietario) {
                    return [
                        'id' => $propietario->id,
                        'orden' => $propietario->orden,
                        'documento' => $propietario->documento,
                        'nombre_propietario' => $propietario->nombre_propietario
                    ];
                })
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $estadoCuenta = EstadoCuenta::create([
            'ip' => $request->ip(),
            'data' => $request->input('data'),
            'user_id' => $request->user()?->id
        ]);

        return response()->json(['id' => $estadoCuenta->id]);
    }

    /**
     * Display the specified resource.
     */
    public function show(EstadoCuenta $estadoCuenta)
    {
        if (($estadoCuenta->data['private'] ?? false) && !Auth::check()) {
            return tenant() ? to_route('login') : throw new UnauthorizedException();
        }

        return Pdf::loadView('pdf.estado_cuenta', [
            'estadoCuenta' => $estadoCuenta
        ])->stream($estadoCuenta->id . '_' . now()->format('YmdHis') . '_estado-cuenta.pdf');
    }

    /**
     * Generate an Excel file with the exported EstadoCuentas.
     */
    public function export()
    {
        return Excel::download(new EstadoCuentasExport, 'estado_cuentas.xlsx');
    }
}
