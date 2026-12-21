<?php

namespace App\Office\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Services\Treasury\WompiElectronicPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WompiWebhookController extends Controller
{
    public function __invoke(Request $request, ElectronicPayment $electronicPayment): JsonResponse
    {
        $setting = app(ElectronicPaymentService::class)->latestSettingForType('wompi');

        if (! $setting) {
            return response()->json(['status' => 'error'], 422);
        }

        $service = app(WompiElectronicPaymentService::class, ['settings' => $setting]);

        return $service->updateTransaction($electronicPayment, $request);
    }
}
