<?php

namespace App\Office\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\ElectronicPaymentSetting;
use App\Office\Services\Treasury\EcollectElectronicPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EcollectWebhookController extends Controller
{
    public function __invoke(Request $request, ElectronicPayment $electronicPayment): JsonResponse
    {
        $setting = ElectronicPaymentSetting::where('type', 'ecollect')
            ->where('is_active', true)
            ->latest()
            ->first();

        if (! $setting) {
            return response()->json(['ReturnCode' => 'FAIL_SYSTEM']);
        }

        $service = app(EcollectElectronicPaymentService::class, ['settings' => $setting]);

        return $service->updateTransaction($electronicPayment, $request);
    }
}
