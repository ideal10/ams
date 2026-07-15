<?php

namespace App\Private\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Treasury\EcollectElectronicPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ElectronicPaymentWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $ticketId = $request->input('TicketId');
        $payment = $ticketId
            ? ElectronicPayment::where('service_transaction_id', $ticketId)->first()
            : null;

        $setting = tenant()
            ->electronicPaymentSettings()
            ->where('type', 'ecollect')
            ->where('is_active', true)
            ->latest()
            ->first();

        if (! $setting) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM']);
        }

        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);

        return $service->updateTransaction($payment, $request);
    }
}
