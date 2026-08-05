<?php

namespace App\Private\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Treasury\WompiElectronicPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WompiWebhookController extends Controller
{
    public function __invoke(Request $request, ElectronicPayment $electronicPayment): JsonResponse
    {
        $setting = tenant()
            ->electronicPaymentSettings()
            ->where('type', 'wompi')
            ->where('is_active', true)
            ->latest()
            ->first();

        if (! $setting) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM']);
        }

        $service = app(WompiElectronicPaymentService::class, ['settings' => $setting]);
        $service->updateElectronicPayment($electronicPayment);

        return response()->json(['ReturnCode' => 'SUCCESS']);
    }
}
