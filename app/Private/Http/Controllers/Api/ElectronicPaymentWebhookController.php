<?php

namespace App\Private\Http\Controllers\Api;

use App\Admin\Models\ElectronicPaymentSetting;
use App\Events\ElectronicPaymentStatusUpdated;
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
            ? ElectronicPayment::whereJsonContains('service_data->TicketId', $ticketId)->first()
            : null;

        $tenantId = tenant()->id;
        $setting = tenancy()->central(
            fn () => ElectronicPaymentSetting::where('tenant_id', $tenantId)->where('type', 'ecollect')->first()
        );

        if (! $setting) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM']);
        }

        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);
        $response = $service->updateTransaction($payment, $request);

        if ($payment && $response->getData()->ReturnCode === 'SUCCESS') {
            $payment->save();
            ElectronicPaymentStatusUpdated::dispatch($payment);
        }

        return $response;
    }
}
