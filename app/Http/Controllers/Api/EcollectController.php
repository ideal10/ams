<?php


namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EcollectService;
use Illuminate\Http\Request;

use App\Models\Transaccion;

class EcollectController extends Controller
{
    protected $ecollectService;

    public function __construct(EcollectService $ecollectService)
    {
        $this->ecollectService = $ecollectService;
    }

    public function getSessionToken()
    {
        try {
            $response = $this->ecollectService->getSessionToken();
            return response()->json($response);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function createTransaction1()
    {
        $sessionToken = $this->ecollectService->getSessionToken()['SessionToken'];
        $data = [
            "EntityCode"=>  "1076131",
            "SessionToken"=>  "$sessionToken",
            "SrvCode"=>  1001,
            "TransValue"=>  1.00,
            "SrvCurrency"=> "COP",
            "URLRedirect"=>  "https://www.google.com.co/",
            "URLResponse"=>  null,
            "LangCode"=> "ES",
            "ReferenceArray"=> [
                "CC",
                ]
            ];
        $response = $this->ecollectService->createTransaction($data, $sessionToken);
        dd($response);
    }

    public function createTransaction(Request $request)
    {
        $data = $request->validate([
            'EntityCode' => 'required',
            'SrvCode' => 'required|integer',
            'TransValue' => 'required|numeric',
            'SrvCurrency' => 'required|string',
            'URLRedirect' => 'required',
            'LangCode' => 'required',
            'ReferenceArray' => 'required',
        ]);

        //return response()->json($request->all()['UUID']);
        try {
            $sessionToken = $this->ecollectService->getSessionToken()['SessionToken'];
            $data['SessionToken']= $sessionToken;
            $response = $this->ecollectService->createTransaction($data, $sessionToken);

            Transaccion::create([
                'UUID' => $request->all()['UUID'],
                'returnCode' => $response['ReturnCode'],
                'tokenId' => $response['TicketId'],
                'returnURL' => $response['eCollectUrl'],
                'status' => 'PENDING'
            ]);

            return response()->json($response);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Obtiene la informaci n de una transacci n especifica
     *
     * @param \Illuminate\Http\Request $request
     * @param string $transactionId
     * @return \Illuminate\Http\Response
     */
    public function getTransactionInformation(Request $request, string $transactionId)
    {
        try {
            $sessionToken = $this->ecollectService->getSessionToken()['SessionToken'];
            $response = $this->ecollectService->getTransactionInformation($transactionId, $sessionToken);
            return response()->json($response);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
}
