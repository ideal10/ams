<?php


namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EcollectService;
use Illuminate\Http\Request;

use Carbon\Carbon;
use App\Models\Transaccion;

use GuzzleHttp\Client;

use Illuminate\Support\Facades\Http;


class NuveiController extends Controller
{
    protected $ecollectService;

    /* public function __construct(EcollectService $ecollectService)
    {
        $this->ecollectService = $ecollectService;
    }
 */
    private $baseUrl;

    protected $api_login;
    protected $api_key;

    public function __construct()
    {
        $this->api_login = config('services.nuvei.API_LOGIN_DEV');
        $this->api_key = config('services.nuvei.API_KEY_DEV');

        /* $this->client = new Client(); */
        $this->baseUrl = env('NUVEI_ENV') === 'production'
            ? 'https://noccapi.paymentez.com'
            : 'https://noccapi-stg.paymentez.com';
    }
    public function showForm(Request $request)
    {
        // Obtener los datos iniciales desde los parámetros de la URL
        $total = $request->query('total');
        $idFactura = $request->query('idFactura');

        // Verificar que los parámetros existan
        if (!$total || !$idFactura) {
            return redirect()->back()->withErrors('Faltan datos necesarios para continuar con la transacción.');
        }
        // Renderizar el formulario
        $banksSearch = $this->getBanks();
        dd($banksSearch);
        return inertia('Public/Nuvei', [
            'total' => $total,
            'idFactura' => $idFactura,
        ]);

    }

    // Obtener la lista de bancos
    public function getBanks()
    {
        $url = "{$this->baseUrl}/banks";

       /*  $response = $this->client->get($url, [
            'headers' => $this->getHeaders(),
        ]); */

        $response = Http::withoutVerifying()
                    ->withHeaders([
                        $this->getHeaders()
                    ])
                    ->get($url);
        dd($url, $this->getHeaders());
        return response()->json(json_decode($response->getBody(), true));
    }

    // Crear referencia de transferencia
    public function createBankTransfer(Request $request)
    {
        $validated = $request->validate([
            'bank_id' => 'required|string',
            'amount' => 'required|numeric',
            'currency' => 'required|string',
            'customer_name' => 'required|string',
            'customer_email' => 'required|email',
        ]);

        $url = "{$this->baseUrl}/bank-transfers";

        /* $response = $this->client->post($url, [
            'headers' => $this->getHeaders(),
            'json' => $validated,
        ]); */

        $response = Http::withoutVerifying()
                    ->withHeaders([
                        $this->getHeaders()
                    ])
                    ->post($url, $validated);

        return response()->json(json_decode($response->getBody(), true));
    }

    private function getHeaders()
    {
        $appCode = $this->api_login ?? 'ejemplologin';
        $secretKey = $this->api_key ?? 'ejemploapikey';
        // Obtener timestamp Unix actual
        $unix_timestamp = Carbon::now()->timestamp;

        // Crear el string único para el token
        $uniq_token_string = $secretKey . $unix_timestamp;

        // Generar el hash SHA256 del string único
        $uniq_token_hash = hash('sha256', $uniq_token_string);

        // Crear el auth_token en formato base64
        $auth_token = base64_encode($appCode . ";" . $unix_timestamp . ";" . $uniq_token_hash);


        return [
            'Content-Type' => 'application/json',
            'Authorization' => base64_encode($auth_token),
        ];
    }


    public function processTransaction(Request $request)
    {
        // Validar los datos enviados desde el formulario
        $validated = $request->validate([
            'total' => 'required|numeric',
            'idFactura' => 'required|string',
            'bank_code' => 'required|string',
            'tipo_persona' => 'required|string|in:N,J',
            'documento' => 'required|string',
            'razon_social' => 'required|string',
            'email' => 'required|email',
            'telefono' => 'required|string',
        ]);

        // Procesar la transacción y generar URL del banco
        $bankUrl = "https://example-bank.com/payment?transaction_id=12345"; // Simulación

        return response()->json([
            'success' => true,
            'bank_url' => $bankUrl,
        ]);
    }
}
