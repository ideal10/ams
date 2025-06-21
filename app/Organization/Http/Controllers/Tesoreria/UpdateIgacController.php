<?php

namespace App\Organization\Http\Controllers\Tesoreria;

use App\Organization\Http\Requests\Tesoreria\UpdateIgacRequest;
use App\Organization\Jobs\Tesoreria\ProcessResIgac;
use Illuminate\Support\LazyCollection;
use App\Organization\Models\Tesoreria\Predio;
use App\Organization\Models\Tesoreria\PredioInformacion;
use App\Organization\Models\Tesoreria\PredioPropietario;
use App\Organization\Models\Tesoreria\PredioTipo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use App\Organization\Models\Tesoreria\CodigoDestinoEconomico;
use App\Organization\Models\Tesoreria\PredioAvaluo;
use App\Organization\Helpers\Tasificar;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

use App\Organization\Models\Tesoreria\ResolucionesIgac;

class UpdateIgacController extends Controller
{
    public $predioCancelado = '';
    private $predio_tipos;
    public string $path_r1;

    public $dataResol;

    public function __construct() {
        $this->dataResol = [];
    }

    public function index() {

        return inertia('UpdateIgac/Index', [
            'resoluciones' => ResolucionesIgac::orderByDesc('created_at')->get()->map(fn ($resolucion) => [
                'id' => $resolucion->id,
                'filename' => $resolucion->data['originalName'] ?? null, // ' => $resolucion->processing,
                'created_at' => $resolucion->created_at
            ])
        ]);
    }

    public function create() {
        return inertia('UpdateIgac/Create');
    }

    public function show(ResolucionesIgac $updateIgac) {
        $data = $updateIgac->data;
        return inertia('UpdateIgac/Show', [
            'resolucion' => $updateIgac->id,
            'data' => $data
        ]);
    }

    public function validaConsecutivo($consecutivoOriginalName) {
        $busca = ResolucionesIgac::where('data', 'LIKE', "%{$consecutivoOriginalName}%")->first();
        return $busca ? false : true;

    }

    public function store(UpdateIgacRequest $request) {

        $validated = $request->validated();

        $originalName = $validated['igac_r1']->getClientOriginalName();

        $consecutivoOriginalName = explode(".", explode("_", $originalName)[2])[0];

        $this->dataResol['originalName'] = $originalName;
        $this->dataResol['consecutivoOriginalName'] = $consecutivoOriginalName;

        $validarResolucion = $this->validaConsecutivo($consecutivoOriginalName);

        if (!$validarResolucion) {
            return response()->json(['error' => 'Ya existe una resolución con ese consecutivo.']);
        }
        // Store the files while we process them.
        $this -> path_r1 = $validated['igac_r1']->store('igac');
        /* dd($path_r1); */
        // Dispatch the jobs.
        /* ProcessResIgac::dispatch($this -> path_r1); */

        $this->predio_tipos = PredioTipo::all();

        // Do IGAC_RES File

        LazyCollection::make(function () {
            yield from $this->generate_lines($this -> path_r1);
        })->each(function ($res_line) {
            $res_data = $this->parse_line($res_line);
            $this->dataResol['resData'][] = $res_data;

            if ($res_data->cancela) {
                $this->cancel_predio($res_data);
            } else if ($res_data->inscribe) {
                $this->inscribe_predio($res_data);
            } else {
                Log::warning("Invalid IGAC_RES line, does not cancel nor inscribe: " . $res_line);
                return;
            }
        });

        Tasificar::tasificar();

        $resolUpdateIgac = ResolucionesIgac::create([
            'ip' => $request->ip(),
            'data' => $this->dataResol,
            'user_id' => Auth::id()
        ]);

        //return back()->with('stepRes', 'Predios actualizados correctamente');

        //return response()->json(['stepRes' => 'Predios actualizados correctamente']);
        //return redirect()->back()->with('stepRes', 'Predios actualizados correctamente');

        return Inertia('UpdateIgac/Create', [
            'stepRes' => '2',
            'resoluciones' => $resolUpdateIgac
        ]);
    }

    private function generate_lines(string $file)
    {
        $path = Storage::path($file);

        $handle = fopen($path, 'r');

        while (($line = fgets($handle)) !== false) {
            $line = mb_convert_encoding($line, 'UTF-8', 'Windows-1252'); // IGAC_RES files arrive encoded in CP1252
            $line = rtrim($line, "\n\r");
            //dd(mb_strlen($line));
            if (mb_strlen($line) !== 410) {
                Log::warning('Invalid IGAC_RES line, not 428 characters long: (' . mb_strlen($line) . ') ' . $line);
                continue;
            }

            yield $line;
        }
    }

    private function cancel_predio($res_data)
    {

        // Find or create Predio
        $predio = Predio::where('codigo_catastro', $res_data->codigo_catastro)->first();

        /* if ($predio !== null) {
            try{
                $predio->update([
                    'cancelado' => true
                ]);
            }catch(\Exception $e){
                Log::error($e->getMessage());
            }

        } */

        if ($predio === null) {
            return;
        }

        $predio_informacion = PredioInformacion::where('predio_id', $predio->id)
                                                    ->where('created_at', 'LIKE', '%'.$res_data->vigencia->year.'%')
                                                    ->whereNotNull('deleted_at')->first();

        if($predio_informacion !== null && $this->predioCancelado !== $res_data->codigo_catastro){
            try{
            $predio_informacion->update([
                'cancelado' => true
            ]);
            $this->predioCancelado = $res_data->codigo_catastro;
            } catch (\Exception $e) {
                Log::error($e->getMessage());
            }
        }

        $predio_propietario = PredioPropietario::where('predio_id', $predio->id)
                                                    ->whereNotNull('deleted_at')
                                                    ->where('documento', $res_data->documento)
                                                    ->first();
        if($predio_propietario !== null){
            try{
                $predio_propietario->update([
                    'cancelado' => true
                ]);
            } catch (\Exception $e) {
                Log::error($e->getMessage());
            }

        }

        /* $predio_avaluo = PredioAvaluo::where('predio_id', $predio->id)->where('cancelado', '=', false)->where('vigencia', $res_data->vigencia)->first();
        if($predio_avaluo !== null){
            try {
                $predio_avaluo->update([
                    'cancelado' => true
                ]);
            } catch (\Exception $e) {
                Log::error($e->getMessage());
            }

        } */
        $predio_avaluo = PredioAvaluo::where('predio_id', $predio->id)
            ->where('vigencia', $res_data->vigencia)
            ->first();

        if ($predio_avaluo) {
            try {
                $predio_avaluo->delete(); // ← Ahora se usa soft delete
            } catch (\Exception $e) {
                Log::error("Error al eliminar (soft delete) PredioAvaluo: " . $e->getMessage());
            }
        }
    }

    private function inscribe_predio($res_data)
    {
        /* if(!isset($res_data->nombre_propietario)){
            dd(count((array) $res_data));
        } */

        if(count((array) $res_data) > 13){

            // Update or create Predio
            $predio = Predio::updateOrCreate([
                'codigo_catastro' => $res_data->codigo_catastro
            ], [
                'total' => $res_data->total,
                'cancelado' => false
            ]);

            if ($predio === false) {
                return;
            }

            $predio->propietarios()->updateOrCreate([
                'orden' => $res_data->orden,
                'created_at' => $res_data->vigencia,
                'cancelado' => false
            ], [
                'nombre_propietario' => isset($res_data->nombre_propietario) ? $res_data->nombre_propietario : '',
                /* 'tipo_documento' => isset($res_data->tipo_standard) ? $res_data->tipo_documento : '', */
                'tipo_documento' => $res_data->tipo_documento,
                'documento' => isset($res_data->documento) ? $res_data->documento : ''
            ]);

            if ($predio->informacions()->whereNotNull('deleted_at')->firstWhere('created_at', $res_data->vigencia) === null) {
                // Find or create CodigoDestinoEconomico
                $codigo_destino_economico = CodigoDestinoEconomico::firstOrCreate([
                    'codigo' => $res_data->codigo_destino_economico
                ]);

                $predio_tipo = $this->predio_tipos->firstWhere('codigo', $res_data->tipo_predio);
                $predio_tipo ??= $this->predio_tipos->find(2); // Default to Urbano (2)

                // Create Predio Informacion
                $predio->informacions()->create([
                    'created_at' => $res_data->vigencia,
                    'direccion' => $res_data->direccion,
                    'hectareas' => $res_data->hectareas,
                    'metros_cuadrados' => $res_data->metros_cuadrados,
                    'area_construida' => $res_data->area_construida,
                    'codigo_destino_economico_id' => $codigo_destino_economico->id,
                    'predio_tipo_id' => $predio_tipo->id,
                    'cancelado' => false
                ]);
            }

            if ($predio->avaluos()->whereNotNull('deleted_at')->firstWhere('vigencia', $res_data->vigencia->year) === null) {
                // Create Predio Avaluo
                $pago = $predio->avaluos()->whereNull('deleted_at')->firstWhere('vigencia', $res_data->vigencia->year);

                $pagado = $pago !== null ? $pago->pagado : 0;
                $predio->avaluos()->create([
                    'vigencia' => $res_data->vigencia->year,
                    'valor_avaluo' => $res_data->valor_avaluo,
                    'pagado' => $pagado,
                    'cancelado' => false
                ]);
            }
        }
    }

    private function parse_line_header(string $line): object
    {
        // resolucion
        $resolucion = mb_substr($line, 5, 13);
        // radicacion
        $radicacion = mb_substr($line, 18, 15);
        // tipo tramite
        $tipo_tramite = mb_substr($line, 33, 2);
        // clase mutacion
        $clase_mutacion = mb_substr($line, 35, 1);
        // codigo_catastro
        $codigo_catastro = mb_substr($line, 36, 25);
        // tipo predio
        $tipo_predio = mb_substr($codigo_catastro, 0, 2);
        // cancela_inscribe
        $cancela_inscribe = mb_substr($line, 61, 1);
        // convert to booleans
        $cancela = $cancela_inscribe === 'C';
        $inscribe = $cancela_inscribe === 'I';
        // tipo registro
        $tipo_registro = (int) mb_substr($line, 62, 1);
        // orden
        $orden = (int) mb_substr($line, 63, 3);
        // total
        $total = (int) mb_substr($line, 66, 3);

        //vigencia
        $vigencia = (int) mb_substr($line, 321, 8);

        return (object) [
            'resoluccion' => $resolucion,
            'radicacion' => $radicacion,
            'tipo_tramite' => $tipo_tramite,
            'clase_mutacion' => $clase_mutacion,
            'codigo_catastro' => $codigo_catastro,
            'tipo_predio' => $tipo_predio,
            'cancela_inscribe' => $cancela_inscribe,
            'cancela' => $cancela,
            'inscribe' => $inscribe,
            'tipo_registro' => $tipo_registro,
            'orden' => $orden,
            'total' => $total,
            'vigencia' => $vigencia
        ];
    }

    /**
     * Parse a line of an 428-wide Registro Tipo 1 IGAC_RES file.
     */
    private function parse_line_r1(string $line, $header): object
    {
        // nombre propietario
        $nombre_propietario = rtrim(mb_substr($line, 69, 100));
        // tipo documento
        $tipo_documento = mb_substr($line, 170, 1);
        // documento
        $documento = (int) rtrim(mb_substr($line, 171, 12));
        // direccion
        $direccion = rtrim(mb_substr($line, 183, 100));
        // destino economico
        $codigo_destino_economico = mb_substr($line, 284, 1);
        // area terreno (11=hectareas, 4=metros cuadrados)
        $hectareas = (float) mb_substr($line, 285, 11);
        $metros_cuadrados = (float) mb_substr($line, 296, 4);
        // area construida
        $area_construida = (float) mb_substr($line, 300, 6);
        // valor avaluo
        $valor_avaluo = (float) mb_substr($line, 306, 15);
        // vigencia
        /* $vigencia = $header->cancela
            ? Carbon::createFromFormat('dmY', mb_substr($line, 321, 8))
            : Carbon::create((int) mb_substr($line, 325, 4), null, null); */
        $vigencia = $header->cancela
            ? Carbon::createFromFormat('dmY', mb_substr($line, 321, 8))
            : Carbon::createFromFormat('dmY', now()->toDate()->format('dmY'));

        return (object) [
            'nombre_propietario' => $nombre_propietario,
            'tipo_documento' => $tipo_documento,
            'documento' => $documento,
            'direccion' => $direccion,
            'codigo_destino_economico' => $codigo_destino_economico,
            'hectareas' => $hectareas,
            'metros_cuadrados' => $metros_cuadrados,
            'area_construida' => $area_construida,
            'valor_avaluo' => $valor_avaluo,
            'vigencia' => $vigencia
        ];
    }

    /**
     * Parse a line of an 428-wide Registro Tipo 2 IGAC_RES file.
     */
    private function parse_line_r2(string $line): object
    {
        // codigo catastro anterior
        $codigo_catastro_ant = mb_substr($line, 413, 15);

        return (object) [
            'codigo_catastro_ant' => $codigo_catastro_ant
        ];
    }

    /**
     * Parse a line of an 428-wide Registro Tipo 3 IGAC_RES file.
     */
    private function parse_line_r3(string $line): object
    {
        // decretos
        $decretos = rtrim(mb_substr($line, 69, 70));
        // motivacion
        $motivacion = rtrim(mb_substr($line, 139, 256));
        // codigo catastro anterior
        $codigo_catastro_ant = mb_substr($line, 395, 15);

        return (object) [
            'decretos' => $decretos,
            'motivacion' => $motivacion,
            'codigo_catastro_ant' => $codigo_catastro_ant
        ];
    }

    private function parse_line(string $line): object
    {

        $header = $this->parse_line_header($line);
        //dd($header);
        $parsed = [];

        switch ($header->tipo_registro) {
            case 1:
                $parsed = $this->parse_line_r1($line, $header);
            case 2:
            case 3:
            default:
                break;
        }

        return (object) array_merge(
            (array) $header,
            (array) $parsed
        );
    }


}
